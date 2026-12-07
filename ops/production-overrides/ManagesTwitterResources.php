<?php

namespace Inovector\Mixpost\SocialProviders\Twitter\Concerns;

use Exception;
use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Inovector\Mixpost\Enums\SocialProviderResponseStatus;
use Inovector\Mixpost\Mixpost;
use Inovector\Mixpost\Models\Media;
use Inovector\Mixpost\Support\MediaFilesystem;
use Inovector\Mixpost\Support\SocialProviderResponse;
use Inovector\Mixpost\Support\TemporaryDirectory;
use Inovector\XOAuth\Exception\ApiException;
use Inovector\XOAuth\Exception\TransportException;
use Inovector\XOAuth\Exception\UnexpectedResponseException;
use Inovector\XOAuth\Media\MediaCategory;
use Inovector\XOAuth\Media\MediaSource;
use Inovector\XOAuth\XOAuth;

trait ManagesResources
{
    private const TWITTER_CHUNK_SIZE_BYTES = 4 * 1024 * 1024;

    private const TWITTER_CHUNKED_UPLOAD_MAX_ATTEMPTS = 3;

    private const TWITTER_IMAGE_STORAGE_RETRY_DELAYS = [15, 30];

    public function getAccount(): SocialProviderResponse
    {
        if ($response = $this->prepareRequest()) {
            return $response;
        }

        $response = $this->api()->get('users/me', ['user.fields' => 'profile_image_url,created_at,verified,verified_type']);

        return $this->buildResponse($response, function ($body) {
            return [
                'id' => $body->data->id,
                'name' => $body->data->name,
                'username' => $body->data->username,
                'image' => str_replace('normal', '400x400', $body->data->profile_image_url),
                'data' => [
                    'verified' => $body->data->verified,
                ],
            ];
        });
    }

    public function publishPost(string $text, Collection $media, array $params = []): SocialProviderResponse
    {
        if ($response = $this->prepareRequest()) {
            return $response;
        }

        try {
            $mediaResult = $this->uploadMedia($media, $params['resume']['state'] ?? []);
        } catch (Exception $exception) {
            return $this->response(SocialProviderResponseStatus::ERROR, [$exception->getMessage()]);
        }

        if (isset($mediaResult['pending'])) {
            return $mediaResult['pending'];
        }

        if (! empty($mediaResult['errors'])) {
            return $this->response(SocialProviderResponseStatus::ERROR, $mediaResult['errors']);
        }

        return $this->storePostWithApiV2($text, $mediaResult, $params);
    }

    public function uploadMedia(Collection $media, array $resume = []): array
    {
        $ids = [];
        $errors = [];
        $mediaState = ($resume['kind'] ?? null) === 'twitter_media' ? $resume : [];
        $uploads = $mediaState['uploads'] ?? [];
        $imageReadFailures = $mediaState['image_read_failures'] ?? [];

        foreach ($media as $item) {
            $chunkUpload = $item->isVideo() || $item->isImageGif();
            $saved = $uploads[$item->id] ?? null;

            if ($saved && $saved['done']) {
                $ids[] = $saved['id'];

                continue;
            }

            if ($saved) {
                // Poll only the accepted upload. The publishing pipeline persists this
                // checkpoint before releasing the job, including across worker restarts.
                $result = (object) ['media_id_string' => $saved['id']];
                $uploadCode = 200;
            }

            if (! $saved && ! $chunkUpload) {
                $imageUpload = $this->uploadTwitterImage($item);

                if ($imageUpload['read_failed'] ?? false) {
                    $failures = $imageReadFailures[$item->id] ?? 0;
                    $delay = self::TWITTER_IMAGE_STORAGE_RETRY_DELAYS[$failures] ?? null;

                    if ($delay === null || $errors) {
                        $errors[] = 'Mixpost could not read the complete image from storage.';

                        break;
                    }

                    Log::warning('mixpost.twitter_image_storage_retry', [
                        'account_id' => $this->values['account_id'] ?? null,
                        'media_id' => $item->id,
                        'retry' => $failures + 1,
                    ]);

                    return ['pending' => new SocialProviderResponse(SocialProviderResponseStatus::PENDING, [
                        'resume' => ['stage' => 'transfer', 'state' => [
                            'kind' => 'twitter_media',
                            'uploads' => $uploads,
                            'image_read_failures' => [$item->id => $failures + 1],
                        ]],
                    ], retryAfter: $delay)];
                }

                [$uploadCode, $result] = $imageUpload['response'];
            }

            if (! $saved && $chunkUpload) {
                $uploadItem = $this->twitterMediaItemForUpload($item);

                /** @var string|array $mediaFilePath * */
                $downloadStartedAt = microtime(true);
                $mediaFilePath = $uploadItem->isLocalAdapter() ?
                    $uploadItem->getFullPath() :
                    $uploadItem->downloadToTemp();
                $this->logPublishTiming('media_download', $uploadItem, $downloadStartedAt);

                try {
                    [$uploadCode, $result] = $this->uploadTwitterChunkedMedia(
                        $uploadItem,
                        $mediaFilePath['fullPath'] ?? $mediaFilePath,
                    );
                } finally {
                    if (isset($mediaFilePath['temporaryDirectory'])) {
                        $mediaFilePath['temporaryDirectory']->delete();
                    }
                }
            }

            $mediaId = $result->media_id_string
                ?? (isset($result->media_id) ? (string) $result->media_id : null);

            if (! $mediaId) {
                $uploadErrors = $this->twitterMediaUploadErrors($result);

                Log::warning('mixpost.twitter_media_upload_failed', [
                    'account_id' => $this->values['account_id'] ?? null,
                    'media_id' => $item->id ?? null,
                    'http_code' => $uploadCode,
                    'errors' => $uploadErrors,
                ]);

                array_push($errors, ...$uploadErrors);

                continue;
            }

            $uploads[$item->id] = $saved ?? ['id' => $mediaId, 'done' => false, 'failures' => 0];
            if ($saved) {
                $checked = $this->twitterProcessingStatus($mediaId, $uploads[$item->id]);
                if (isset($checked['error'])) {
                    $errors[] = $checked['error'];
                    break;
                }
                if (isset($checked['delay'])) {
                    return ['pending' => $this->twitterProcessingPending($uploads, $checked['delay'])];
                }
            } elseif (! $saved && isset($result->processing_info)) {
                $state = data_get($result, 'processing_info.state');
                if ($state === 'failed') {
                    $errors[] = $this->twitterProcessingError($result);
                    break;
                }
                if ($state !== 'succeeded') {
                    return ['pending' => $this->twitterProcessingPending($uploads,
                        (int) data_get($result, 'processing_info.check_after_secs', 1))];
                }
            }
            $uploads[$item->id]['done'] = true;

            if ($item->alt_text) {
                $this->api()->media()->setAltText($mediaId, $item->alt_text);
            }

            $ids[] = $mediaId;
        }

        return [
            'ids' => $ids,
            'errors' => $errors,
        ];
    }

    protected function twitterProcessingPending(array $uploads, int $delay): SocialProviderResponse
    {
        return new SocialProviderResponse(SocialProviderResponseStatus::PENDING, [
            'resume' => ['stage' => 'processing', 'state' => ['kind' => 'twitter_media', 'uploads' => $uploads]],
        ], retryAfter: max(1, min(300, $delay)));
    }

    protected function twitterProcessingStatus(string $mediaId, array &$saved): array
    {
        [$code, $result] = $this->readTwitterMediaStatus($mediaId);
        $state = data_get($result, 'processing_info.state');
        if ($code === 200 && in_array($state, ['pending', 'in_progress', 'succeeded'], true)) {
            $saved['failures'] = 0;
            return $state === 'succeeded' ? [] : ['delay' => (int) data_get($result, 'processing_info.check_after_secs', 5)];
        }
        if ($code === 200 && $state === 'failed') {
            return ['error' => $this->twitterProcessingError($result)];
        }

        $saved['failures']++;
        $errors = $this->twitterMediaUploadErrors($result);
        if ($errors === ['media_upload_missing_id']) {
            $errors = ['X returned an incomplete video processing status'];
        }
        $retryable = $code === 0 || $code === 200 || in_array($code, [408, 429], true) || $code >= 500;
        Log::warning('mixpost.twitter_media_status_recovery', [
            'account_id' => $this->values['account_id'] ?? null,
            'http_code' => $code, 'failures' => $saved['failures'],
            'retrying' => $retryable && $saved['failures'] < 8, 'errors' => $errors,
        ]);
        if (! $retryable || $saved['failures'] >= 8) {
            return ['error' => 'X video processing could not recover: '.implode('; ', $errors)];
        }
        return ['delay' => min(300, 15 * (2 ** ($saved['failures'] - 1)))];
    }

    protected function readTwitterMediaStatus(string $mediaId): array
    {
        try {
            $response = $this->api()->get('media/upload', ['command' => 'STATUS', 'media_id' => $mediaId]);
        } catch (TransportException) {
            return [0, ['message' => 'X media status connection interrupted']];
        }

        $body = $response->tryJson() ?? [];

        return [$response->status(), $response->isSuccessful() ? ($body['data'] ?? $body) : $body];
    }

    private function twitterProcessingError(mixed $result): string
    {
        $message = data_get($result, 'processing_info.error.message');
        return $message ? 'X video processing failed: '.$message : 'upload_failed';
    }

    /** @return array{response: array}|array{read_failed: true} */
    private function uploadTwitterImage(Media $item): array
    {
        $directory = null;

        try {
            if ($item->disk === 'external_media') {
                $path = $item->getUrl();
            } elseif ($item->isLocalAdapter()) {
                $path = $item->getFullPath();
            } else {
                // Read managed media through its configured storage disk.
                $directory = TemporaryDirectory::make();
                $path = $directory->path(basename($item->path));
                try {
                    $bytes = MediaFilesystem::copyFromDisk($item->disk, $item->path, $path);
                } catch (Exception) {
                    return ['read_failed' => true];
                }

                if ($bytes <= 0 || ($item->size > 0 && $bytes !== (int) $item->size)) {
                    return ['read_failed' => true];
                }
            }

            return ['response' => $this->sendTwitterMedia($path, $item->mime_type, MediaCategory::TweetImage, $item->disk === 'external_media')];
        } finally {
            $directory?->delete();
        }
    }

    protected function uploadTwitterChunkedMedia(Media $uploadItem, string $mediaPath): array
    {
        $category = $uploadItem->isImageGif() ? MediaCategory::TweetGif : MediaCategory::TweetVideo;

        for ($attempt = 1; $attempt <= self::TWITTER_CHUNKED_UPLOAD_MAX_ATTEMPTS; $attempt++) {
            $uploadStartedAt = microtime(true);
            [$httpCode, $result] = $this->sendTwitterMedia($mediaPath, $uploadItem->mime_type, $category);

            $this->logPublishTiming('media_upload', $uploadItem, $uploadStartedAt, [
                'attempt' => $attempt,
                'http_code' => $httpCode,
            ]);

            if (! $this->twitterChunkedUploadShouldRetry($result, $httpCode)
                || $attempt === self::TWITTER_CHUNKED_UPLOAD_MAX_ATTEMPTS) {
                return [$httpCode, $result];
            }

            Log::warning('mixpost.twitter_media_upload_retry', [
                'account_id' => $this->values['account_id'] ?? null,
                'media_id' => $uploadItem->id ?? null,
                'attempt' => $attempt,
                'next_attempt' => $attempt + 1,
                'http_code' => $httpCode,
                'errors' => $this->twitterMediaUploadErrors($result),
            ]);

            sleep($attempt);
        }

        throw new \LogicException('X upload attempts exhausted without a response.');
    }

    protected function sendTwitterMedia(string $path, string $mimeType, MediaCategory $category, bool $external = false): array
    {
        $remote = null;
        try {
            if ($external) {
                $remote = Http::withOptions(['stream' => true])->timeout(60)->get($path)->throw()->toPsrResponse()->getBody();
                $source = MediaSource::spool($remote, $mimeType);
            } else {
                $source = MediaSource::fromPath($path, $mimeType);
            }

            // The normal provider client returns non-2xx responses. Uploads must
            // instead stop immediately when any append fails.
            $factory = new HttpFactory;
            $client = new XOAuth(
                httpClient: new Client(['handler' => Http::buildHandlerStack(), 'connect_timeout' => 10, 'timeout' => 60]),
                requestFactory: $factory,
                streamFactory: $factory,
            );
            $uploader = $client->withToken($this->getAccessToken()['access_token'])->media();
            $uploaded = $category === MediaCategory::TweetImage
                ? $uploader->upload($source, $category)
                : $uploader->uploadChunked($source, $category, chunkSize: self::TWITTER_CHUNK_SIZE_BYTES);

            $payload = (object) ['media_id_string' => $uploaded->id];
            if ($uploaded->processing) {
                $payload->processing_info = [
                    'state' => $uploaded->processing->state->value,
                    'check_after_secs' => $uploaded->processing->checkAfterSecs,
                    'error' => $uploaded->processing->error,
                ];
            }

            return [200, $payload];
        } catch (ApiException|UnexpectedResponseException $error) {
            $response = $error->response();
            $body = $response->tryJson() ?? [];
            $data = $body['data'] ?? null;

            // FINALIZE may acknowledge the upload with a media ID and an unknown
            // processing state. Preserve the checkpoint and let the status poll
            // enforce the explicit-success contract.
            if ($response->isSuccessful() && is_array($data) && is_string($data['id'] ?? null)
                && str_ends_with($response->request()->getUri()->getPath(), '/finalize')) {
                return [$response->status(), (object) [
                    'media_id_string' => $data['id'],
                    'processing_info' => $data['processing_info'] ?? ['state' => 'unknown'],
                ]];
            }

            return [$response->status(), $body];
        } catch (TransportException) {
            return [0, ['message' => 'X media upload connection interrupted']];
        } finally {
            $remote?->close();
        }
    }

    protected function twitterChunkedUploadShouldRetry(mixed $result, int $httpCode): bool
    {
        $message = strtolower(implode(' ', $this->twitterMediaUploadErrors($result)));

        return str_contains($message, 'segments do not add up to provided total file size')
            || $httpCode === 0
            || $httpCode >= 500;
    }

    protected function twitterMediaItemForUpload(Media $mediaItem): Media
    {
        $conversion = $mediaItem->getConversion('social_video')
            ?: $mediaItem->getConversion('instagram_reel');

        if (! $conversion || ! $mediaItem->isVideo()) {
            return $mediaItem;
        }

        $uploadItem = $mediaItem->replicate();
        $uploadItem->forceFill([
            'id' => $mediaItem->id,
            'disk' => $conversion['disk'],
            'path' => $conversion['path'],
            'size' => $conversion['size'] ?? $mediaItem->size,
            'size_total' => $conversion['size'] ?? $mediaItem->size,
            'mime_type' => 'video/mp4',
        ]);

        return $uploadItem;
    }

    private function twitterMediaUploadErrors(mixed $result): array
    {
        $errors = [];

        foreach ((array) data_get($result, 'errors', []) as $error) {
            $message = trim((string) (data_get($error, 'message') ?? data_get($error, 'detail') ?? ''));

            if ($message === '') {
                continue;
            }

            $code = data_get($error, 'code');
            $errors[] = $code === null
                ? "X media upload error: $message"
                : "X media upload error $code: $message";
        }

        if ($errors) {
            return $errors;
        }

        $title = trim((string) data_get($result, 'title', ''));
        $detail = trim((string) data_get($result, 'detail', ''));

        if ($title !== '' || $detail !== '') {
            return ['X media upload error: '.trim("$title: $detail", ': ')];
        }

        $message = trim((string) (data_get($result, 'message') ?? data_get($result, 'error') ?? ''));

        return [$message === '' ? 'media_upload_missing_id' : "X media upload error: $message"];
    }

    protected function storePostWithApiV2(string $text, array $mediaResult, array $params): SocialProviderResponse
    {
        $postParameters = ['text' => $text];

        if ($lastId = $params['last_id'] ?? null) {
            $postParameters['reply']['in_reply_to_tweet_id'] = $lastId;
        }

        if (! empty($mediaResult['ids'])) {
            $postParameters['media']['media_ids'] = $mediaResult['ids'];
        }

        $postStartedAt = microtime(true);
        $response = $this->api()->post('tweets', $postParameters);
        $this->logPublishTiming('tweet_create_v2', null, $postStartedAt, [
            'http_code' => $response->status(),
        ]);

        if ($response->status() !== 201) {
            Mixpost::reportException(new Exception($response->body() ?: 'An error occurred while creating the post.'));

            $problem = $response->problem();
            $title = $problem->title ?? '';
            $detail = $problem->detail ?? '';

            $error = $title === 'CreditsDepleted'
                ? $title
                : (trim("$title: $detail", ': ') ?: 'An error occurred while creating the post.');

            return $this->response(SocialProviderResponseStatus::ERROR, [$error]);
        }

        return $this->buildResponse($response, function ($body) {
            return [
                'id' => $body->data->id,
            ];
        });
    }

    public function getAccountMetrics(): SocialProviderResponse
    {
        if ($response = $this->prepareRequest()) {
            return $response;
        }

        $response = $this->api()->get('users/me', ['user.fields' => 'public_metrics']);

        return $this->buildResponse($response, function ($body) {
            return [
                'followers_count' => $body->data->public_metrics->followers_count,
                'following_count' => $body->data->public_metrics->following_count,
                'tweet_count' => $body->data->public_metrics->tweet_count,
                'listed_count' => $body->data->public_metrics->listed_count,
            ];
        });
    }

    public function getUserTweetTimeline(
        string $userId,
        string $paginationToken = '',
        bool $withNonPublicMetrics = true,
        ?string $startTime = null,
        ?string $endTime = null
    ): SocialProviderResponse
    {
        if ($response = $this->prepareRequest()) {
            return $response;
        }

        $params = $this->twitterTimelineParams($paginationToken, $startTime, $endTime, $withNonPublicMetrics);
        $response = $this->api()->get("users/$userId/tweets", $params);

        return $this->buildResponse($response, function ($body) use ($userId) {
            $this->removeUnavailableHistoricalMetricErrors($body, $userId);

            return [
                'data' => $body->data ?? [],
                'includes' => $body->includes ?? null,
                'meta' => $body->meta ?? null,
            ];
        });
    }

    protected function twitterTimelineParams(
        string $paginationToken = '',
        ?string $startTime = null,
        ?string $endTime = null,
        bool $withNonPublicMetrics = true
    ): array {
        $metricFields = $withNonPublicMetrics ? 'public_metrics,non_public_metrics' : 'public_metrics';

        // `note_tweet` carries the full body of a long-form post. The ordinary `text` field is
        // truncated at 280 characters and ends in a t.co link.
        $params = [
            'tweet.fields' => "article,note_tweet,$metricFields,created_at,in_reply_to_user_id,attachments",
            'exclude' => 'retweets,replies',
            'max_results' => 100,
        ];

        if ($paginationToken) {
            $params['pagination_token'] = $paginationToken;
        }

        if ($startTime) {
            $params['start_time'] = $startTime;
        }

        if ($endTime) {
            $params['end_time'] = $endTime;
        }

        return $params;
    }

    // Timeline refreshes never expand media. Only uncached media posts need
    // this second, bounded lookup; X deduplicates the post read within the UTC day.
    public function getTweetMedia(array $postIds): SocialProviderResponse
    {
        if (! $postIds || count($postIds) > 100) {
            throw new \InvalidArgumentException('X media lookups require 1–100 post IDs');
        }

        if ($response = $this->prepareRequest()) {
            return $response;
        }

        $response = $this->api()->get('tweets', [
            'ids' => implode(',', array_unique($postIds)),
            'tweet.fields' => 'article,attachments',
            'expansions' => 'article.cover_media,attachments.media_keys',
            'media.fields' => 'type,url,preview_image_url',
        ]);

        return $this->buildResponse($response, fn ($body) => [
            'data' => $body->data ?? [],
            'includes' => $body->includes ?? null,
        ]);
    }

    // Recent search for engagement directed at the account: replies to it (`to:`, caught regardless of
    // whether the reply @-mentions us — unlike the mentions timeline) plus standalone mentions (`@`),
    // excluding the account's own tweets and retweets.
    public function getReplies(string $username, array $params = []): SocialProviderResponse
    {
        if ($response = $this->prepareRequest()) {
            return $response;
        }

        $query = [
            'query' => "(to:$username OR @$username) -from:$username -is:retweet",
            'tweet.fields' => 'created_at,text,referenced_tweets,in_reply_to_user_id,conversation_id',
            'expansions' => 'author_id',
            'user.fields' => 'username,name,profile_image_url',
            'max_results' => 100,
        ];

        if ($sinceId = $params['since_id'] ?? null) {
            $query['since_id'] = $sinceId;
        }

        if ($nextToken = $params['next_token'] ?? null) {
            $query['next_token'] = $nextToken;
        }

        $response = $this->api()->get('tweets/search/recent', $query);

        return $this->buildResponse($response, function ($body) {
            return [
                'data' => $body->data ?? [],
                'includes' => $body->includes ?? null,
                'meta' => $body->meta ?? null,
            ];
        });
    }

    public function deletePost(string $id, array $params = []): SocialProviderResponse
    {
        if ($response = $this->prepareRequest()) {
            return $response;
        }

        return $this->buildResponse($this->api()->delete("tweets/$id"));
    }

    private function removeUnavailableHistoricalMetricErrors(object $response, string $userId): void
    {
        if (! isset($response->data, $response->errors) || ! is_array($response->errors)) {
            return;
        }

        $unexpectedErrors = array_values(array_filter(
            $response->errors,
            fn (mixed $error): bool => ! $this->isUnavailableHistoricalMetricError($error)
        ));

        $ignoredErrorCount = count($response->errors) - count($unexpectedErrors);

        if ($ignoredErrorCount === 0) {
            return;
        }

        if ($unexpectedErrors) {
            $response->errors = $unexpectedErrors;
        } else {
            unset($response->errors);
        }

        Log::info('mixpost.twitter_ignored_historical_metric_errors', [
            'provider_user_id' => $userId,
            'ignored_error_count' => $ignoredErrorCount,
            'result_count' => count($response->data),
        ]);
    }

    private function isUnavailableHistoricalMetricError(mixed $error): bool
    {
        if (! is_object($error)
            || ($error->title ?? null) !== 'Disallowed Resource'
            || ($error->resource_type ?? null) !== 'tweet') {
            return false;
        }

        return preg_match(
            "/^The 'non_public_metrics\\.(engagements|impression_count|url_link_clicks|user_profile_clicks)' field cannot be queried for Tweets older than 30 days\\.$/",
            (string) ($error->detail ?? '')
        ) === 1;
    }

    private function logPublishTiming(string $phase, mixed $media, float $startedAt, array $context = []): void
    {
        Log::info('mixpost.twitter_publish_timing', array_merge([
            'phase' => $phase,
            'elapsed_seconds' => round(microtime(true) - $startedAt, 3),
            'account_id' => $this->values['account_id'] ?? null,
            'media_id' => $media->id ?? null,
            'media_bytes' => $media->size ?? null,
            'media_mime_type' => $media->mime_type ?? null,
        ], $context));
    }
}

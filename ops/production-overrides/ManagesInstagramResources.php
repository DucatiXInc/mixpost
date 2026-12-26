<?php

namespace Inovector\Mixpost\SocialProviders\Meta\Concerns;

use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Inovector\Mixpost\Concerns\AwaitsPlatformProcessing;
use Illuminate\Support\Facades\Log;
use Inovector\Mixpost\Enums\SocialProviderResponseStatus;
use Inovector\Mixpost\Models\Media;
use Inovector\Mixpost\SocialProviders\Meta\InstagramInsights\InstagramFetchDemographics;
use Inovector\Mixpost\SocialProviders\Meta\InstagramInsights\InstagramFetchInsightsTimeSeries;
use Inovector\Mixpost\SocialProviders\Meta\InstagramInsights\InstagramFetchInsightsTotalValue;
use Inovector\Mixpost\SocialProviders\Meta\InstagramInsights\InstagramFetchMediaInsights;
use Inovector\Mixpost\SocialProviders\Meta\Support\InstagramPostOptions;
use Inovector\Mixpost\Support\PostVersionHelpers;
use Inovector\Mixpost\Support\SocialProviderResponse;

trait ManagesInstagramResources
{
    use AwaitsPlatformProcessing;
    use InstagramComments;

    public function getAccount(): SocialProviderResponse
    {
        return $this->getInstagramAccount($this->values['provider_id']);
    }

    public function getEntities(): SocialProviderResponse
    {
        $response = Http::withToken($this->getAccessToken()['access_token'])
            ->get("{$this->resolveApiDomain()}/me/accounts", [
                'fields' => 'id,name,username,picture{url},instagram_business_account',
                'limit' => 200,
            ]);

        return $this->buildResponse($response, function () use ($response) {
            return $response->collect('data')->filter(function ($item) {
                return isset($item['instagram_business_account']);
            })->map(function ($item) {
                return $this->getInstagramAccount($item['instagram_business_account']['id'])->context();
            })->toArray();
        });
    }

    public function getInstagramAccount($id): SocialProviderResponse
    {
        $response = Http::get("{$this->resolveApiDomain()}/$id", [
            'fields' => 'id,name,username,profile_picture_url',
            'access_token' => $this->getAccessToken()['access_token'],
        ]);

        return $this->buildResponse($response, function () use ($response) {
            $data = $response->json();

            return [
                'id' => $data['id'],
                'name' => $data['name'] ?? $data['username'] ?? '',
                'username' => $data['username'] ?? '',
                'image' => $data['profile_picture_url'] ?? '',
            ];
        });
    }

    public function publishPost(string $text, Collection $media, array $params = []): SocialProviderResponse
    {
        if (! $media->count()) {
            return $this->response(SocialProviderResponseStatus::ERROR, ['no_media_selected']);
        }

        $isStory = Arr::get($params, 'type') === 'story';
        $resume = Arr::get($params, 'resume');

        // A container already built and left processing is published once Instagram is done with
        // it, never built a second time.
        $state = $this->resumeState($resume);
        $response = ($containerId = Arr::get($state, 'container_id'))
            ? $this->publishContainer($containerId, $this->resumeAttempt($resume), $state)
            : $this->publishMedia($text, $media, $params);

        if ($response->isPending() || $response->hasError()) {
            return $response;
        }

        if ($isStory) {
            return $response->useContext([
                'id' => $response->id,
                'data' => [
                    'story' => true,
                ],
            ]);
        }

        $postResponse = $this->getPost($response->id, 'shortcode');

        $data = [];

        if ($postResponse->shortcode) {
            $data['shortcode'] = $postResponse->shortcode;
        }

        return $response->useContext([
            'id' => $response->id,
            'data' => $data,
        ]);
    }

    protected function publishMedia(string $text, Collection $media, array $params): SocialProviderResponse
    {
        $type = Arr::get($params, 'type');
        $resume = Arr::get($params, 'resume');
        $parameters = $this->containerParameters($params);

        if ($type === 'reel') {
            if ($media->count() > 1) {
                return $this->response(SocialProviderResponseStatus::ERROR, ['reel_supports_one_video']);
            }

            $thumb = is_array($params['video_thumbs'] ?? null)
                ? PostVersionHelpers::getThumbForMediaId($media->first()->id, $params['video_thumbs'])
                : null;

            return $this->publishInstagramReel(
                $text,
                $media->first(),
                $thumb,
                $this->audioConfiguration(Arr::get($params, 'audio')),
                $parameters
            );
        }

        if ($type === 'story') {
            if ($media->count() > 1) {
                return $this->response(SocialProviderResponseStatus::ERROR, ['story_single_media_limit']);
            }

            return $this->publishStory($media->first());
        }

        if ($media->count() === 1) {
            return $this->publishSingleMediaPost($text, $media->first(), $parameters);
        }

        return $this->publishCarouselPost($text, $media, $this->resumeState($resume), $this->resumeAttempt($resume), $parameters);
    }

    public function publishSingleMediaPost(string $text, Media $mediaItem, array $parameters = []): SocialProviderResponse
    {
        $data = [
            'access_token' => $this->getAccessToken()['access_token'],
            'caption' => $text,
            ...$parameters,
        ];

        if ($mediaItem->isVideo()) {
            $data['media_type'] = 'VIDEO';
            $data['video_url'] = $mediaItem->getUrl();
        }

        if ($mediaItem->isImage()) {
            $data['image_url'] = $mediaItem->getUrl();
            if ($mediaItem->alt_text) {
                $data['alt_text'] = $mediaItem->alt_text;
            }
        }

        $response = $this->createInstagramMediaContainer($data, $mediaItem->isImage() ? 30 : 100);

        if ($response->hasError()) {
            return $response;
        }

        return $this->publishContainer($response->id);
    }

    public function publishInstagramReel(string $text, Media $mediaItem, ?Media $thumb = null, array $audioConfiguration = [], array $parameters = []): SocialProviderResponse
    {
        if (! $mediaItem->isVideo()) {
            return $this->response(SocialProviderResponseStatus::ERROR, ['reel_only_video_allowed']);
        }

        $videoUrl = $this->instagramReelVideoUrl($mediaItem);

        if (! $videoUrl) {
            return $this->response(SocialProviderResponseStatus::ERROR, ['social_video_optimization_pending']);
        }

        $data = [
            'access_token' => $this->getAccessToken()['access_token'],
            'caption' => $text,
            'media_type' => 'REELS',
            'video_url' => $videoUrl,
            ...$parameters,
        ];

        if ($thumb) {
            $data['cover_url'] = $thumb->getUrl();
        }

        if ($audioConfiguration) {
            $data['audio_configuration'] = json_encode($audioConfiguration);
        }

        $response = $this->createInstagramMediaContainer($data, 60);

        if ($response->hasError()) {
            return $response;
        }

        return $this->publishContainer($response->id);
    }

    private function instagramReelVideoUrl(Media $mediaItem): ?string
    {
        if ($url = $mediaItem->getConversionUrl('social_video')) {
            return $url;
        }

        if ($url = $mediaItem->getConversionUrl('instagram_reel')) {
            return $url;
        }

        if ($mediaItem->size > 300 * 1024 * 1024) {
            return null;
        }

        return $mediaItem->getUrl();
    }

    public function publishCarouselPost(string $text, Collection $media, array $state = [], int $attempt = 0, array $parameters = []): SocialProviderResponse
    {
        $mediaContainerIds = Arr::get($state, 'container_ids', []);

        if ($state && empty($state['children_ready'])) {
            $settled = $this->settlePendingCarouselItem($state, $attempt);

            if (! $settled->isOk()) {
                return $settled;
            }

            $mediaContainerIds[] = $settled->id();
        }

        foreach ($media->slice(count($mediaContainerIds)) as $mediaItem) {
            $data = [
                'access_token' => $this->getAccessToken()['access_token'],
                'is_carousel_item' => true,
            ];

            if ($mediaItem->isImage()) {
                $data['image_url'] = $mediaItem->getUrl();
                if ($mediaItem->alt_text) {
                    $data['alt_text'] = $mediaItem->alt_text;
                }
            }

            if ($mediaItem->isVideo()) {
                $data['media_type'] = 'VIDEO';
                $data['video_url'] = $mediaItem->getUrl();
            }

            $mediaContainerResponse = $this->createInstagramMediaContainer($data, 30);

            if ($mediaContainerResponse->hasError()) {
                if (($mediaContainerResponse->context()['phase'] ?? '') === 'instagram_container_creation') {
                    $mediaContainerResponse->useContext($mediaContainerResponse->context() + ['accepted_child_ids' => $mediaContainerIds]);
                }
                return $mediaContainerResponse;
            }

            // Instagram encodes video children asynchronously. Hand the wait back to the queue and
            // resume from the containers already built, so nothing is uploaded twice.
            if ($mediaItem->isVideo()) {
                return $this->awaitingProcessing([
                    'container_ids' => $mediaContainerIds,
                    'pending_container_id' => $mediaContainerResponse->id,
                ]);
            }

            $mediaContainerIds[] = $mediaContainerResponse->id;
        }

        // Collaborators and labels belong to the carousel itself: Instagram refuses them on its items.
        $carouselResponse = Http::timeout(30)->post("{$this->resolveApiDomain()}/{$this->values['provider_id']}/media", [
            'access_token' => $this->getAccessToken()['access_token'],
            'media_type' => 'CAROUSEL',
            'children' => implode(',', $mediaContainerIds),
            'caption' => $text,
            ...$parameters,
        ]);
        $carouselContainer = $this->buildResponse($carouselResponse);

        if ($carouselContainer->hasError()) {
            if (! $carouselResponse->json('id')) {
                $carouselContainer->useContext($carouselContainer->context() + [
                    'phase' => 'instagram_container_creation', 'accepted_child_ids' => $mediaContainerIds,
                ]);
            }
            return $carouselContainer;
        }

        return $this->publishContainer($carouselContainer->id);
    }

    public function publishStory(Media $mediaItem): SocialProviderResponse
    {
        $data = [
            'access_token' => $this->getAccessToken()['access_token'],
            'media_type' => 'STORIES',
        ];

        if ($mediaItem->isVideo()) {
            $data['video_url'] = $mediaItem->getUrl();
        }

        if ($mediaItem->isImage()) {
            $data['image_url'] = $mediaItem->getUrl();
        }

        $response = $this->createInstagramMediaContainer($data, $mediaItem->isImage() ? 30 : 100);

        if ($response->hasError()) {
            return $response;
        }

        return $this->publishContainer($response->id);
    }

    /**
     * Retry only a definite media-download rejection before a container exists. Do not replay
     * connection exceptions, accepted containers, or the final media_publish request.
     */
    protected function createInstagramMediaContainer(array $data, int $timeout): SocialProviderResponse
    {
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $httpResponse = $this->http()::timeout($timeout)
                ->post("{$this->resolveApiDomain()}/{$this->values['provider_id']}/media", $data);
            $response = $this->buildResponse($httpResponse);

            if (! $response->hasError()
                || $httpResponse->json('id')
                || (int) $httpResponse->json('error.code') !== -2
                || (int) $httpResponse->json('error.error_subcode') !== 2207003
                || $attempt === 3) {
                if ($response->hasError() && ! $httpResponse->json('id')) {
                    $response->useContext($response->context() + [
                        'phase' => 'instagram_container_creation',
                        'rejected_media_url' => $data['image_url'] ?? $data['video_url'] ?? '',
                    ]);
                }
                return $response;
            }

            // Keep credentials, captions, and complete media URLs out of diagnostics.
            Log::warning('mixpost.instagram_media_download_retry', [
                'provider_account_id' => $this->values['provider_id'],
                'attempt' => $attempt,
                'media_host' => parse_url($data['image_url'] ?? $data['video_url'] ?? '', PHP_URL_HOST),
                'error_subcode' => 2207003,
                'provider_trace_id' => $httpResponse->json('error.fbtrace_id'),
            ]);

            $this->waitForInstagramMediaDownloadRetry($attempt);
        }
    }

    protected function waitForInstagramMediaDownloadRetry(int $attempt): void
    {
        sleep(2 * $attempt);
    }

    public function publishContainer(string|int $itemContainerId, int $attempt = 0, array $state = []): SocialProviderResponse
    {
        $state['container_id'] = (string) $itemContainerId;
        $responseContainer = $this->getContainer($itemContainerId);

        if (! $responseContainer->isOk()) {
            return $this->waitForMissingContainer($responseContainer, $state, $attempt);
        }

        if ($responseContainer->status_code === 'IN_PROGRESS') {
            return $this->awaitingProcessing($state, $attempt);
        }

        if ($responseContainer->status_code !== 'FINISHED') {
            return $this->containerFailure($responseContainer, $itemContainerId);
        }

        // A rejected publish may only be tried again after a fresh, matching FINISHED read.
        if (isset($state['container_misses']) && (string) $responseContainer->id() !== (string) $itemContainerId) {
            return $this->response(SocialProviderResponseStatus::ERROR, ['Instagram did not confirm the original container.']);
        }

        $response = $this->http()::timeout(60)->withToken($this->getAccessToken()['access_token'])
            ->post("{$this->resolveApiDomain()}/{$this->values['provider_id']}/media_publish", [
                'creation_id' => $itemContainerId,
            ]);

        $result = $this->buildResponse($response);

        return $response->status() === 400
            ? $this->waitForMissingContainer($result, $state, $attempt, publishing: true)
            : $result;
    }

    /** Let the existing job recheck the same upload. Never create a replacement. */
    private function waitForMissingContainer(
        SocialProviderResponse $result,
        array $state,
        int $attempt,
        bool $publishing = false
    ): SocialProviderResponse {
        $error = $result->context()['error'] ?? [];
        $misses = $state['container_misses'] ?? 0;
        if ($result->status() !== SocialProviderResponseStatus::ERROR
            || ($error['code'] ?? null) !== 24 || ($error['error_subcode'] ?? null) !== 2207006
            || $result->id() !== null || $result->status_code !== null || $misses >= 3) {
            return $result;
        }

        $message = $error['error_user_msg'] ?? '';
        if (! is_string($message)) {
            return $result;
        }
        $count = preg_match_all('/[0-9]+(?:,[0-9]{3})*/', $message, $ids);
        $expected = $state['container_id'] ?? $state['pending_container_id'];
        if ($count && ($count !== 1 || str_replace(',', '', $ids[0][0]) !== (string) $expected)) {
            return $result;
        }

        if ($publishing) {
            // Only the explicit rejection naming this exact ID, once. Never replay
            // an ambiguous response, a transport failure or a different rejection.
            if (isset($state['publish_rejected']) || $count !== 1) {
                return $result;
            }
            $state['publish_rejected'] = true;
        }

        $state['container_misses'] = $misses + 1;

        return $this->awaitingProcessing($state, $attempt);
    }

    public function getContainer($containerId): SocialProviderResponse
    {
        $response = Http::timeout(30)->get("{$this->resolveApiDomain()}/$containerId", [
            'access_token' => $this->getAccessToken()['access_token'],
            'fields' => 'status,status_code',
        ]);

        return $this->buildResponse($response);
    }

    public function getContentPublishLimit(): SocialProviderResponse
    {
        $response = Http::get("{$this->resolveApiDomain()}/{$this->values['provider_id']}/content_publishing_limit", [
            'access_token' => $this->getAccessToken()['access_token'],
        ]);

        return $this->buildResponse($response);
    }

    public function getAccountMetrics(): SocialProviderResponse
    {
        $response = Http::get("{$this->resolveApiDomain()}/{$this->values['provider_id']}", [
            'fields' => 'followers_count',
            'access_token' => $this->getAccessToken()['access_token'],
        ]);

        return $this->buildResponse($response);
    }

    public function getInsightsTimeSeries(Carbon $since, Carbon $until): SocialProviderResponse
    {
        $insights = new InstagramFetchInsightsTimeSeries(
            accessToken: $this->getAccessToken()['access_token'],
            apiDomain: $this->resolveApiDomain(),
            values: $this->values,
        );

        return $insights->handle($since, $until);
    }

    public function getInsightsTotalValue(Carbon $since, Carbon $until, ?string $breakdown = null): SocialProviderResponse
    {
        $insights = new InstagramFetchInsightsTotalValue(
            accessToken: $this->getAccessToken()['access_token'],
            apiDomain: $this->resolveApiDomain(),
            values: $this->values,
        );

        return $insights->handle($since, $until, $breakdown);
    }

    public function getDemographics(string $metric, string $timeframe, string $breakdown): SocialProviderResponse
    {
        $demographics = new InstagramFetchDemographics(
            accessToken: $this->getAccessToken()['access_token'],
            apiDomain: $this->resolveApiDomain(),
            values: $this->values,
        );

        return $demographics->handle($metric, $timeframe, $breakdown);
    }

    public function getMediaInsights(string $mediaId, array $metrics): SocialProviderResponse
    {
        $fetcher = new InstagramFetchMediaInsights(
            accessToken: $this->getAccessToken()['access_token'],
            apiDomain: $this->resolveApiDomain(),
        );

        return $fetcher->handle($mediaId, $metrics);
    }

    public function getStoryNavigationBreakdown(string $storyId): SocialProviderResponse
    {
        $response = Http::get("{$this->resolveApiDomain()}/{$storyId}/insights", [
            'access_token' => $this->getAccessToken()['access_token'],
            'metric' => 'navigation',
            'breakdown' => 'story_navigation_action_type',
        ]);

        return $this->buildResponse($response);
    }

    public function getPost(string $mediaId, string $fields = 'id,ig_id'): SocialProviderResponse
    {
        $response = $this->http()::withToken($this->getAccessToken()['access_token'])
            ->get("{$this->resolveApiDomain()}/$mediaId", [
                'fields' => $fields,
            ]);

        return $this->buildResponse($response);
    }

    public function getBusinessDiscovery(string $username): SocialProviderResponse
    {
        $response = Http::withToken($this->getAccessToken()['access_token'])
            ->get("{$this->resolveApiDomain()}/{$this->values['provider_id']}", [
                'fields' => "business_discovery.username({$username}){name,username,profile_picture_url,followers_count,media_count,media.limit(25){id,caption,like_count,comments_count,media_type,permalink,timestamp}}",
            ]);

        return $this->buildResponse($response);
    }

    public function getMedia(string $paginationAfter = '', bool $includeInsights = true): SocialProviderResponse
    {
        $fields = 'id,caption,comments_count,is_comment_enabled,is_shared_to_feed,like_count,media_product_type,media_type,media_url,permalink,shortcode,thumbnail_url,timestamp,username';

        if ($includeInsights) {
            $fields .= ',insights.metric(ig_reels_avg_watch_time,ig_reels_video_view_total_time,shares,comments,likes,saved,total_interactions,navigation,follows,profile_visits,profile_activity,reach,views,replies)';
        }

        $data = [
            'access_token' => $this->getAccessToken()['access_token'],
            'since' => Carbon::now('UTC')->subYear()->toDateString(),
            'until' => Carbon::tomorrow('UTC')->toDateString(),
            'limit' => 100,
            'fields' => $fields,
        ];

        if ($paginationAfter) {
            $data['after'] = $paginationAfter;
        }

        $response = Http::get("{$this->resolveApiDomain()}/{$this->values['provider_id']}/media", $data);

        return $this->buildResponse($response);
    }

    public function getStories(): SocialProviderResponse
    {
        $response = Http::get("{$this->resolveApiDomain()}/{$this->values['provider_id']}/stories", [
            'access_token' => $this->getAccessToken()['access_token'],
            'fields' => 'id,caption,media_type,media_url,permalink,thumbnail_url,timestamp,username',
        ]);

        return $this->buildResponse($response);
    }

    /**
     * What a feed post, a carousel or a Reel is published with beyond its media: the collaborators
     * invited to it, who see it on their profile too once they accept, and the labels it carries.
     * Never a Story. The Paid partnership label is served to Facebook Login only.
     */
    protected function containerParameters(array $params): array
    {
        $parameters = [];

        $collaborators = InstagramPostOptions::collaborators(Arr::get($params, 'collaborators'));

        if ($collaborators) {
            $parameters['collaborators'] = json_encode($collaborators);
        }

        if (static::supportsPaidPartnership() && Arr::get($params, 'paid_partnership')) {
            $parameters['is_paid_partnership'] = true;
        }

        if (Arr::get($params, 'ai_generated')) {
            $parameters['is_ai_generated'] = true;
        }

        return $parameters;
    }

    /**
     * Resolve the carousel child left encoding by the previous attempt. Returns it as an OK response
     * carrying the finished container id, so the caller can add it to the ones already built.
     */
    protected function settlePendingCarouselItem(array $state, int $attempt): SocialProviderResponse
    {
        if (! $containerId = Arr::get($state, 'pending_container_id')) {
            return $this->response(SocialProviderResponseStatus::ERROR, ['carousel_item_processing_timeout']);
        }

        $container = $this->getContainer($containerId);

        if (! $container->isOk()) {
            return $this->waitForMissingContainer($container, $state, $attempt);
        }

        if ($container->status_code === 'IN_PROGRESS') {
            return $this->awaitingProcessing($state, $attempt);
        }

        if ($container->status_code !== 'FINISHED'
            || (isset($state['container_misses']) && (string) $container->id() !== (string) $containerId)) {
            return $this->containerFailure($container, $containerId);
        }

        return $this->response(SocialProviderResponseStatus::OK, ['id' => $containerId]);
    }

    protected function containerFailure(SocialProviderResponse $container, string|int $containerId): SocialProviderResponse
    {
        $status = $container->status_code;

        return $this->response(SocialProviderResponseStatus::ERROR, match ($status) {
            'ERROR' => [
                'errors' => [(string) ($container->status ?: 'ERROR')],
                'phase' => 'instagram_container_processing',
                'container_id' => (string) $containerId,
                'container_status' => 'ERROR',
            ],
            'EXPIRED' => ['session_expired'],
            'PUBLISHED' => ['media_already_published'],
            null, '' => $container->context(),
            default => [
                'errors' => ['Instagram has not confirmed that the upload is ready. Review the container before retrying.'],
                'container_id' => (string) $containerId,
                'container_status' => $status,
            ],
        });
    }
}

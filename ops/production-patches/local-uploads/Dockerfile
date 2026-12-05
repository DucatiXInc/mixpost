ARG BASE
FROM ${BASE}
COPY BlueskyManagesPost.php /var/www/html/vendor/inovector/mixpost-pro-team/src/SocialProviders/Bluesky/Concerns/ManagesPost.php
COPY FacebookPageFetchPosts.php /var/www/html/vendor/inovector/mixpost-pro-team/src/SocialProviders/Meta/FacebookPageInsights/FacebookPageFetchPosts.php
COPY FacebookPageFetchPostInsights.php /var/www/html/vendor/inovector/mixpost-pro-team/src/SocialProviders/Meta/FacebookPageInsights/FacebookPageFetchPostInsights.php
COPY LocalMediaStaging.php /var/www/html/vendor/inovector/mixpost-pro-team/src/Support/LocalMediaStaging.php
COPY LocalChunkedUpload.php /var/www/html/vendor/inovector/mixpost-pro-team/src/Support/LocalChunkedUpload.php
COPY StagedFileTransfer.php /var/www/html/vendor/inovector/mixpost-pro-team/src/Support/StagedFileTransfer.php
COPY DeliverStagedMediaJob.php /var/www/html/vendor/inovector/mixpost-pro-team/src/Jobs/DeliverStagedMediaJob.php
COPY ChunkedUploadInitiate.php /var/www/html/vendor/inovector/mixpost-pro-team/src/Http/Base/Requests/Workspace/Media/ChunkedUploadInitiate.php
COPY ChunkedUploadChunk.php /var/www/html/vendor/inovector/mixpost-pro-team/src/Http/Base/Requests/Workspace/Media/ChunkedUploadChunk.php
COPY ChunkedUploadAbort.php /var/www/html/vendor/inovector/mixpost-pro-team/src/Http/Base/Requests/Workspace/Media/ChunkedUploadAbort.php
COPY ChunkedUploadComplete.php /var/www/html/vendor/inovector/mixpost-pro-team/src/Http/Base/Requests/Workspace/Media/ChunkedUploadComplete.php
COPY MediaUploadFile.php /var/www/html/vendor/inovector/mixpost-pro-team/src/Http/Base/Requests/Workspace/MediaUploadFile.php
COPY MediaResource.php /var/www/html/vendor/inovector/mixpost-pro-team/src/Http/Base/Resources/MediaResource.php
COPY CopyMedia.php /var/www/html/vendor/inovector/mixpost-pro-team/src/Actions/Media/CopyMedia.php
COPY VideoProbe.php /var/www/html/vendor/inovector/mixpost-pro-team/src/Support/VideoProbe.php
COPY MediaVideoThumbConversion.php /var/www/html/vendor/inovector/mixpost-pro-team/src/MediaConversions/MediaVideoThumbConversion.php
COPY AccountPublishPost.php /var/www/html/vendor/inovector/mixpost-pro-team/src/Actions/Post/AccountPublishPost.php
COPY AccountPublishPostJob.php /var/www/html/vendor/inovector/mixpost-pro-team/src/Jobs/AccountPublishPostJob.php
COPY Schedule.php /var/www/html/vendor/inovector/mixpost-pro-team/src/Schedule.php
COPY AppServiceProvider.php /var/www/html/app/Providers/AppServiceProvider.php
COPY CaptureInstagramStories.php /var/www/html/app/Console/Commands/CaptureInstagramStories.php
COPY InstagramStoryCapture.php /var/www/html/app/Support/InstagramStoryCapture.php
COPY peachy-stories.php /var/www/html/config/peachy-stories.php
COPY 2026_11_13_000000_create_peachy_ig_story_media.php /var/www/html/database/migrations/2026_11_13_000000_create_peachy_ig_story_media.php
LABEL com.ducatix.mixpost.local-uploads=true

COPY InstagramPublishingRecovery.php /var/www/html/vendor/inovector/mixpost-pro-team/src/Support/InstagramPublishingRecovery.php
COPY PublishingMediaFallback.php /var/www/html/vendor/inovector/mixpost-pro-team/src/Support/PublishingMediaFallback.php
COPY PostPublishingRecoveryNotification.php /var/www/html/vendor/inovector/mixpost-pro-team/src/Notifications/PostPublishingRecoveryNotification.php
COPY BlueskyOAuthClient.php /var/www/html/vendor/inovector/mixpost-pro-team/src/SocialProviders/Bluesky/OAuthClient.php
COPY peachy-bluesky.php /var/www/html/config/peachy-bluesky.php
COPY XSocialAppleSignIn.php /var/www/html/app/Http/Controllers/XSocialAppleSignIn.php
COPY peachy-xsocial-apple.php /var/www/html/config/peachy-xsocial-apple.php
RUN chmod 0644 /var/www/html/vendor/inovector/mixpost-pro-team/src/SocialProviders/Bluesky/OAuthClient.php /var/www/html/vendor/inovector/mixpost-pro-team/src/SocialProviders/Bluesky/Concerns/ManagesOAuth.php

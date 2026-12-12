ARG BASE_IMAGE
FROM ${BASE_IMAGE}

RUN rm -rf /var/www/html/vendor
COPY --chown=root:root vendor/ /var/www/html/vendor/
COPY --chown=root:root composer.json composer.lock peachy-release.json /var/www/html/
COPY --chown=root:root assets/ /var/www/html/public/vendor/mixpost/
COPY --chown=root:root start-frozen.sh /usr/local/bin/start.sh
RUN chmod 755 /usr/local/bin/start.sh && chmod 644 /var/www/html/peachy-release.json

ENV MIXPOST_META_INSTAGRAM_COMMENT_LIKES=false

ARG OVERRIDE_COMMIT
ARG BASE_IMAGE_ID
LABEL com.ducatix.mixpost.overrides=${OVERRIDE_COMMIT} \
      com.ducatix.mixpost.frozen=true \
      com.ducatix.mixpost.parent-image=${BASE_IMAGE_ID} \
      com.ducatix.mixpost.update=7.11.5

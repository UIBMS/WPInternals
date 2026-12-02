ARG BASE_IMAGE
FROM ${BASE_IMAGE}
ARG PHP_MINOR
ARG WP_CLI_VERSION
ARG WP_VERSION
ARG SOURCE_REVISION
ARG BASE_REFERENCE
LABEL org.opencontainers.image.source="https://github.com/UIBMS/WPInternals" \
      org.opencontainers.image.description="UIBMS disposable PHP and WordPress CI test environment" \
      org.opencontainers.image.revision="${SOURCE_REVISION}" \
      org.opencontainers.image.base.name="${BASE_REFERENCE}" \
      org.uibms.ci.php="${PHP_MINOR}" \
      org.uibms.ci.wp-cli="${WP_CLI_VERSION}" \
      org.uibms.ci.wordpress="${WP_VERSION}"
ENV WP_CLI_ALLOW_ROOT=1 \
    WP_CLI_CACHE_DIR=/tmp/uibms-wp-cli-cache
SHELL ["/bin/bash", "-o", "pipefail", "-c"]
RUN set -eux; \
    . /etc/os-release; \
    if [[ "$VERSION_CODENAME" == bullseye ]]; then \
        test -r /usr/share/keyrings/debian-archive-keyring.gpg; \
        printf '%s\n' \
            'deb [signed-by=/usr/share/keyrings/debian-archive-keyring.gpg] https://archive.debian.org/debian bullseye main' \
            'deb [signed-by=/usr/share/keyrings/debian-archive-keyring.gpg] https://archive.debian.org/debian-security bullseye-security main' \
            > /etc/apt/sources.list; \
        rm -f /etc/apt/sources.list.d/*.list /etc/apt/sources.list.d/*.sources; \
    fi; \
    rm -rf /var/lib/apt/lists/*; \
    apt-get -o Acquire::Retries=3 -o APT::Update::Error-Mode=any update; \
    DEBIAN_FRONTEND=noninteractive apt-get -o Acquire::Retries=3 install -y --no-install-recommends ca-certificates curl git zip unzip \
        default-mysql-client libzip-dev libonig-dev; \
    for ext in mysqli pdo_mysql mbstring zip; do \
        if ! php -r "exit(extension_loaded('$ext') ? 0 : 1);"; then \
            docker-php-ext-install -j"$(nproc)" "$ext"; \
        fi; \
    done; \
    rm -rf /var/lib/apt/lists/*
RUN set -eux; \
    [[ "$WP_CLI_VERSION" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]]; \
    url="https://github.com/wp-cli/wp-cli/releases/download/v${WP_CLI_VERSION}/wp-cli-${WP_CLI_VERSION}.phar"; \
    curl --proto '=https' --tlsv1.2 --retry 3 -fsSL "$url" -o /tmp/wp-cli.phar; \
    curl --proto '=https' --tlsv1.2 --retry 3 -fsSL "$url.sha512" -o /tmp/wp-cli.sha512; \
    hash="$(awk 'NR==1 {print $1}' /tmp/wp-cli.sha512)"; \
    [[ "$hash" =~ ^[A-Fa-f0-9]{128}$ ]]; \
    printf '%s  %s\n' "$hash" /tmp/wp-cli.phar | sha512sum -c -; \
    mkdir -p /opt/uibms; \
    printf '%s  wp-cli.phar\n' "$hash" > /opt/uibms/wp-cli.sha512; \
    install -m 0755 /tmp/wp-cli.phar /usr/local/bin/wp; \
    rm /tmp/wp-cli.phar /tmp/wp-cli.sha512; \
    wp cli version
RUN set -eux; \
    if [[ -n "$WP_VERSION" ]]; then \
        [[ "$WP_VERSION" =~ ^[0-9]+\.[0-9]+(\.[0-9]+)?$ ]]; \
        mkdir -p /opt/uibms/wordpress; \
        wp core download --path=/opt/uibms/wordpress --version="$WP_VERSION" --locale=en_US; \
        wp core verify-checksums --path=/opt/uibms/wordpress --version="$WP_VERSION" --locale=en_US; \
        test ! -e /opt/uibms/wordpress/wp-config.php; \
        (cd /opt/uibms/wordpress && find . -type f -print0 | sort -z | xargs -0 sha256sum) > /opt/uibms/wordpress.SHA256SUMS; \
    fi; \
    rm -rf "$WP_CLI_CACHE_DIR" /root/.wp-cli
WORKDIR /workspace

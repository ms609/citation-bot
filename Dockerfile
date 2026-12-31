# If you make any changes to this file, don't forget to rebuild the Docker image using the --build flag:
# docker-compose up --build -d

FROM php:8.6-apache@sha256:17e914da4f48db2a395f3a9e69206cd311b2d8dfdebc802477a31a69a246ecff

# Install PHP XDebug, for step debugging and for PHPUnit code coverage report.
# You can leave port 9007 for all your Docker containers. It doesn't conflict across containers like the localhost port does.
# Add this .vscode/launch.json file to your repo, then go to Run and Debug -> press play:
# {
# 	// Use IntelliSense to learn about possible attributes.
# 	// Hover to view descriptions of existing attributes.
# 	// For more information, visit: https://go.microsoft.com/fwlink/?linkid=830387
# 	"version": "0.2.0",
# 	"configurations": [
# 		{
# 			"name": "Listen for Xdebug",
# 			"type": "php",
# 			"request": "launch",
# 			"port": 9007,
# 			"pathMappings": {
#				"/var/www/html/": "${workspaceRoot}"
# 			}
# 		}
# 	]
# }
# PHP 8.6 images no longer include PECL. Use PIE only at build time.
# Xdebug 3.5 does not support PHP 8.6; replace this preview pin with a
# compatible stable release once available and tested.
ARG XDEBUG_VERSION=3.6.0alpha1

# Apply OS security updates and compile only extensions missing from the base.
# Keep runtime dependencies, and remove only newly introduced build packages.
RUN --mount=type=bind,from=ghcr.io/php/pie:1.6.1-bin,source=/pie,target=/usr/local/bin/pie \
    set -eux; \
    apt-get update; \
    apt-get upgrade -y; \
    savedAptMark="$(apt-mark showmanual)"; \
    apt-get install --no-install-recommends -y \
        $PHPIZE_DEPS \
        libcurl4-openssl-dev libonig-dev libxml2-dev \
        git zip unzip; \
    set --; \
    for extension in curl mbstring dom simplexml xml pcntl; do \
        if ! php -r 'exit(extension_loaded($argv[1]) ? 0 : 1);' "$extension"; then \
            set -- "$@" "$extension"; \
        fi; \
    done; \
    if [ "$#" -gt 0 ]; then docker-php-ext-install -j"$(nproc)" "$@"; fi; \
    buildDir="$(mktemp -d)"; \
    mkdir "$buildDir/home"; \
    HOME="$buildDir/home" pie install --no-interaction --no-cache --skip-enable-extension "xdebug/xdebug:${XDEBUG_VERSION}@alpha"; \
    docker-php-ext-enable xdebug; \
    printf '%s\n' \
        'xdebug.mode=debug,coverage' \
        'xdebug.client_host=host.docker.internal' \
        'xdebug.client_port=9007' \
        'xdebug.idekey=VSCODE' \
        'xdebug.start_with_request=trigger' \
        >> "$PHP_INI_DIR/conf.d/docker-php-ext-xdebug.ini"; \
    cd "$buildDir"; \
    curl -fsSL https://getcomposer.org/installer -o composer-setup.php; \
    EXPECTED_SIGNATURE="$(curl -fsSL https://composer.github.io/installer.sig)"; \
    ACTUAL_SIGNATURE="$(php -r 'echo hash_file("sha384", "composer-setup.php");')"; \
    if [ "$EXPECTED_SIGNATURE" != "$ACTUAL_SIGNATURE" ]; then echo 'ERROR: Invalid installer signature' >&2; exit 1; fi; \
    php composer-setup.php --install-dir=/usr/local/bin --filename=composer; \
    cd /; \
    rm -rf "$buildDir"; \
    apt-mark auto '.*' >/dev/null; \
    apt-mark manual $savedAptMark git zip unzip libonig5 >/dev/null; \
    apt-get purge -y --auto-remove -o APT::AutoRemove::RecommendsImportant=false; \
    apt-get clean; \
    rm -rf /var/lib/apt/lists/*; \
    php -r 'if (PHP_MAJOR_VERSION !== 8 || PHP_MINOR_VERSION !== 6) { exit(1); } foreach (["curl", "dom", "filter", "iconv", "libxml", "mbstring", "session", "simplexml", "tokenizer", "xml", "pcntl", "xdebug"] as $ext) { if (!extension_loaded($ext)) { fwrite(STDERR, "Missing extension: $ext\n"); exit(1); } } if (!in_array("coverage", xdebug_info("mode"), true) || !in_array("debug", xdebug_info("mode"), true)) { exit(1); }'; \
    php --ri xdebug; \
    COMPOSER_ALLOW_SUPERUSER=1 composer --version

# Allow directory listings. Not a security issue since this is a test environment.
RUN a2enmod autoindex \
    && echo "<Directory /var/www/html>\n    Options +Indexes\n    AllowOverride All\n    <FilesMatch \"^(env\\.php|DebugLog\\.txt|cookie\\.txt|git_pull\\.lock)$\">\n        Require all denied\n    </FilesMatch>\n</Directory>" > /etc/apache2/conf-available/directory-listing.conf \
    && a2enconf directory-listing \
    && apache2ctl configtest

# If ever deployed into production instead of just for testing, then two things need done:
# 1.  Do not run the webserver as root - would need to change ownership of a bunch of files, create user, run apache as user, etc.
# 2.  Add a HEALTHCHECK to the container
# These are both set to be ignored in trivy-analysis.yml

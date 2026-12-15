# Nexora Tutor: one image for Coolify (public Git repo -> Docker Compose).
# Same base as the old Nexora system: PHP + Apache.

# ---------------------------------------------------------------------------
# 1. CSS / JS (Vite) - public/build is not in Git, so it is built here
# ---------------------------------------------------------------------------
FROM node:22-bookworm-slim AS assets
WORKDIR /app
COPY package*.json ./
RUN if [ -f package-lock.json ]; then npm ci --no-audit --no-fund; else npm install --no-audit --no-fund; fi
COPY vite.config.* ./
COPY resources ./resources
COPY public ./public
RUN npm run build

# ---------------------------------------------------------------------------
# 2. The app
# ---------------------------------------------------------------------------
# Exact PHP version, so a build never reuses an old cached image.
# When PHP releases a new 8.3 security fix, raise this tag. Laravel 13 needs 8.3+.
FROM php:8.3.36-apache

# PHP2Shell (CVE-2026-109618/109619): fixed in 8.3.36. Stop if the base is older.
RUN php -r 'exit(version_compare(PHP_VERSION, "8.3.36", ">=") ? 0 : 1);' \
    || { echo "PHP $(php -r 'echo PHP_VERSION;') is too old (need 8.3.36+). Rebuild with --pull --no-cache."; exit 1; }

# System packages:
#   chromium + fonts  -> report PDFs for the phone app (Sinhala too)
#   gd, zip, intl     -> photos, Excel files, dates
RUN apt-get update && apt-get install -y --no-install-recommends \
        git unzip curl ca-certificates libzip-dev libonig-dev libpng-dev libjpeg-dev \
        libfreetype6-dev libicu-dev libxml2-dev \
        default-mysql-client chromium fonts-noto-core fonts-noto-ui-core fonts-liberation \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install pdo_mysql mbstring gd zip intl exif opcache \
    && rm -rf /var/lib/apt/lists/*

COPY docker/php.ini /usr/local/etc/php/conf.d/zz-nexora.ini

# Apache: Laravel's public/ folder, .htaccess, HTTPS behind Coolify's proxy
RUN a2enmod rewrite remoteip headers \
    && echo "RemoteIPHeader X-Forwarded-For" >> /etc/apache2/apache2.conf \
    && echo "SetEnvIf X-Forwarded-Proto https HTTPS=on" >> /etc/apache2/apache2.conf \
    && echo "ServerTokens Prod" >> /etc/apache2/apache2.conf \
    && echo "ServerSignature Off" >> /etc/apache2/apache2.conf
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf /etc/apache2/apache2.conf

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /var/www/html

# Dependencies first (cached while only the code changes)
COPY composer.json composer.lock* ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist

COPY . .
COPY --from=assets /app/public/build ./public/build
RUN composer dump-autoload --optimize --no-dev \
    && rm -f public/hot \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R ug+rwX storage bootstrap/cache

# Report PDFs: the Chromium of this image
ENV CHROME_PATH=/usr/bin/chromium

COPY docker/entrypoint.sh /usr/local/bin/nexora-entrypoint
RUN chmod +x /usr/local/bin/nexora-entrypoint

EXPOSE 80
HEALTHCHECK --interval=30s --timeout=5s --start-period=60s --retries=3 CMD curl -fs http://localhost/up || exit 1

ENTRYPOINT ["nexora-entrypoint"]
CMD ["apache2-foreground"]

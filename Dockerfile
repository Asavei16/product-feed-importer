FROM php:8.4-cli-bookworm

# Install system dependencies
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        libonig-dev \
        libzip-dev \
        unzip \
    && docker-php-ext-install \
        pdo_mysql \
        mbstring \
        zip \
    && rm -rf /var/lib/apt/lists/*

# Verify required PHP extensions
RUN php -m | grep -qi '^pdo_mysql$' \
    && php -m | grep -qi '^simplexml$' \
    && php -m | grep -qi '^mbstring$' \
    && php -m | grep -qi '^zip$'

# Install Composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Install dependencies
COPY composer.json composer.lock ./

RUN composer install \
    --no-interaction \
    --prefer-dist \
    --no-progress

# Copy application
COPY . .

EXPOSE 8000

CMD ["php", "-d", "upload_max_filesize=10M", "-d", "post_max_size=12M", "-d", "max_file_uploads=5", "-S", "0.0.0.0:8000", "-t", "public", "public/index.php"]

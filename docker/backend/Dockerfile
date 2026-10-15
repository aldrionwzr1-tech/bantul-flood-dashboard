# ==============================================================================
# BANTUL FLOOD INTELLIGENCE - BACKEND DOCKERFILE
# Diskominfo Kabupaten Bantul
# ==============================================================================

FROM php:8.3-cli-alpine

# Install system dependencies & PostgreSQL development libraries
RUN apk add --no-cache \
    postgresql-dev \
    libzip-dev \
    zip \
    unzip \
    git \
    curl \
    linux-headers

# Install PHP extensions required by Laravel & PostgreSQL
RUN docker-php-ext-install pdo pdo_pgsql pgsql zip

# Install Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# Set working directory
WORKDIR /var/www/html

# Copy application files
COPY 05_ANALYSIS/Dashboard/bantul-flood-dashboard /var/www/html

# Install dependencies if vendor not already present
RUN if [ ! -d "vendor" ]; then composer install --no-interaction --prefer-dist --optimize-autoloader; fi

# Expose port
EXPOSE 8000

# Start Laravel built-in development server
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]

FROM composer:2 AS composer
FROM php:8.4-cli
COPY --from=composer /usr/bin/composer /usr/bin/composer
RUN apt-get update && apt-get install -y git unzip libicu-dev && docker-php-ext-install intl pdo_mysql && rm -rf /var/lib/apt/lists/*
WORKDIR /app
COPY . .
RUN composer install --no-interaction --no-dev
EXPOSE 8080
CMD ["php","-S","0.0.0.0:8080","-t","public","public/router.php"]

FROM php:8.4-apache

# 1. Instala dependências do sistema e bibliotecas para compilar extensões
RUN apt-get update && apt-get install -y --no-install-recommends \
    libpng-dev \
    libjpeg-dev \
    libwebp-dev \
    libfreetype6-dev \
    libzip-dev \
    zip \
    unzip \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j$(nproc) \
        pdo_mysql \
        mysqli \
        gd \
        zip \
        opcache \
    && apt-get clean && rm -rf /var/lib/apt/lists/*

# 2. Hardening PHP: oculta versão nos headers, desabilita exibição de erros em produção e ajusta limite de upload
RUN { \
    echo "expose_php = Off"; \
    echo "display_errors = Off"; \
    echo "log_errors = On"; \
    echo "upload_max_filesize = 256M"; \
    echo "post_max_size = 260M"; \
} > /usr/local/etc/php/conf.d/security.ini

# 2. Habilita módulos do Apache e permite uso de .htaccess
RUN a2enmod rewrite headers \
    && sed -i '/<Directory \/var\/www\/>/,/<\/Directory>/ s/AllowOverride None/AllowOverride All/' /etc/apache2/apache2.conf

# 3. Diretório de trabalho e cópia do projeto
WORKDIR /var/www/html
COPY . /var/www/html/

# 4. Garante permissões adequadas para o Apache (www-data)
RUN mkdir -p /var/www/html/assets/modpacks/capas /var/www/html/assets/modpacks/banners /var/www/html/assets/modpacks/arquivos \
    && chown -R www-data:www-data /var/www/html

EXPOSE 80

CMD ["sh", "-c", "mkdir -p /var/www/html/assets/modpacks/capas /var/www/html/assets/modpacks/banners /var/www/html/assets/modpacks/arquivos && chown -R www-data:www-data /var/www/html/assets && exec apache2-foreground"]

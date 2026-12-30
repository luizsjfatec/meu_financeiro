# meu_financeiro — Apache + PHP 8.4 (mod_php), só para esta aplicação.
# Decisões: app/doc/ARQUITETURA.md ("Implicações para o container") e
# container/README.md. Nenhum segredo aqui: as variáveis vêm do .env da raiz,
# injetadas pelo docker-compose.yml no processo (getenv()).
FROM php:8.4-apache

# pdo_pgsql (obrigatória) e curl (OAuth Google / API Resend de e-mail).
# openssl já vem na imagem php:8.4-apache. Compila as extensões no build;
# os pacotes -dev só servem para compilar e são removidos depois. libpq5 é
# runtime (libpq.so.5) da extensão — instalado explicitamente para não ser
# removido junto com libpq-dev.
RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq-dev libpq5 libcurl4-openssl-dev libzip-dev unzip \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql curl zip \
    && apt-get purge -y libpq-dev libcurl4-openssl-dev libzip-dev \
    && rm -rf /var/lib/apt/lists/*

RUN a2enmod rewrite

# Composer (só para dev: PHPUnit em app/vendor/, fora do git). O código é
# volume, então `composer install` roda no container sobre o volume — não
# aqui. Ver app/tests/README.md.
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# DocumentRoot em app/public; o código é montado por volume (docker-compose.yml),
# então nada de app/ é copiado para a imagem.
COPY apache/000-default.conf /etc/apache2/sites-available/000-default.conf

# Sessão gravável por www-data (ver php/99-session.ini).
COPY php/99-session.ini /usr/local/etc/php/conf.d/99-session.ini
RUN mkdir -p /var/lib/php/sessions \
    && chown www-data:www-data /var/lib/php/sessions \
    && chmod 755 /var/lib/php/sessions

EXPOSE 80

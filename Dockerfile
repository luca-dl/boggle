FROM debian:bookworm-slim AS builder

RUN apt-get update && apt-get install -y --no-install-recommends \
    gcc make libc6-dev \
 && rm -rf /var/lib/apt/lists/*

WORKDIR /build/module_l1
COPY module_l1/ ./

RUN if [ -f Makefile ]; then make; else \
      gcc -O2 -Wall utils.c dictionnary.c dictionnary_build.c -o dictionnary_build && \
      gcc -O2 -Wall utils.c dictionnary.c dictionnary_lookup.c -o dictionnary_lookup && \
      gcc -O2 -Wall utils.c grid.c grid_build.c -o grid_build && \
      gcc -O2 -Wall utils.c grid.c grid_path.c -o grid_path && \
      gcc -O2 -Wall utils.c boggle.c score.c -o score && \
      gcc -O2 -Wall utils.c grid.c dictionnary.c solver.c solve.c -o solve; \
    fi

FROM php:8.3-apache

RUN apt-get update \
 && apt-get install -y --no-install-recommends libpq-dev \
 && docker-php-ext-install pdo_pgsql \
 && a2enmod rewrite headers \
 && rm -rf /var/lib/apt/lists/*

RUN echo "expose_php = Off" > /usr/local/etc/php/conf.d/securite.ini \
 && printf "ServerTokens Prod\nServerSignature Off\n<Directory /var/www/html>\n  Options -Indexes\n  AllowOverride All\n</Directory>\n" \
    > /etc/apache2/conf-enabled/zz-securite.conf

ENV PORT=10000
RUN sed -i 's/Listen 80/Listen ${PORT}/' /etc/apache2/ports.conf \
 && sed -i 's/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/' /etc/apache2/sites-available/000-default.conf

RUN mkdir -p /var/www/data /var/www/html/uploads \
 && chown -R www-data:www-data /var/www/data /var/www/html/uploads

WORKDIR /var/www
COPY --from=builder /build/module_l1/ /var/www/module_l1/
COPY module_l3/ /var/www/html/

EXPOSE 10000
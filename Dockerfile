FROM debian:bookworm-slim AS builder

ENV DEBIAN_FRONTEND=noninteractive

RUN apt-get update && apt-get install -y --no-install-recommends \
    gcc \
    make \
    libc6-dev \
    ca-certificates \
    curl \
    openjdk-17-jdk-headless \
    && rm -rf /var/lib/apt/lists/*

# 1. Compilation du module C
WORKDIR /build/module_l1
COPY module_l1/ ./
RUN mkdir -p /build/module_l1/bin && \
    if [ -f Makefile ]; then \
      make && \
      find . -maxdepth 2 -type f -executable \( -name "grid_build" -o -name "grid_path" -o -name "dictionnary_lookup" -o -name "score" -o -name "solve" -o -name "dictionnary_build" \) -exec cp {} /build/module_l1/bin/ \;; \
    else \
      gcc -O2 -Wall utils.c dictionnary.c dictionnary_build.c -o /build/module_l1/bin/dictionnary_build && \
      gcc -O2 -Wall utils.c dictionnary.c dictionnary_lookup.c -o /build/module_l1/bin/dictionnary_lookup && \
      gcc -O2 -Wall utils.c grid.c grid_build.c -o /build/module_l1/bin/grid_build && \
      gcc -O2 -Wall utils.c grid.c grid_path.c -o /build/module_l1/bin/grid_path && \
      gcc -O2 -Wall utils.c boggle.c score.c -o /build/module_l1/bin/score && \
      gcc -O2 -Wall utils.c grid.c dictionnary.c solver.c solve.c -o /build/module_l1/bin/solve; \
    fi

# 2. Compilation du module Java + dépendances embarquées dans jdict-all.jar
WORKDIR /build/module_l1bis
COPY module_l1bis/ ./
RUN set -eux; \
    mkdir -p /build/module_l1bis/target /tmp/jdict-classes /tmp/libs; \
    find src/main/java -name "*.java" > /tmp/sources.txt; \
    curl -fsSL "https://repo1.maven.org/maven2/org/json/json/20240303/json-20240303.jar" -o /tmp/libs/json.jar; \
    curl -fsSL "https://repo1.maven.org/maven2/org/apache/commons/commons-compress/1.26.1/commons-compress-1.26.1.jar" -o /tmp/libs/commons-compress.jar; \
    javac -encoding UTF-8 -cp "/tmp/libs/*" -d /tmp/jdict-classes @/tmp/sources.txt; \
    cd /tmp/jdict-classes && jar xf /tmp/libs/json.jar && jar xf /tmp/libs/commons-compress.jar; \
    rm -rf /tmp/jdict-classes/META-INF/*.SF /tmp/jdict-classes/META-INF/*.DSA /tmp/jdict-classes/META-INF/*.RSA; \
    jar --create --file=/build/module_l1bis/target/jdict-all.jar -C /tmp/jdict-classes .; \
    ls -lh /build/module_l1bis/target/jdict-all.jar


ENV LANG=C.UTF-8
ENV LC_ALL=C.UTF-8

FROM php:8.3-apache

ENV DEBIAN_FRONTEND=noninteractive
ENV APACHE_DOCUMENT_ROOT=/var/www/html/module_l3

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
       libpq-dev \
       default-jre-headless \
       curl \
    && docker-php-ext-install pdo_pgsql \
    && sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
    && sed -ri -e 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf \
    && a2enmod rewrite headers \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /var/www/html

COPY . /var/www/html/
COPY --from=builder /build/module_l1/bin/ /var/www/html/module_l1/bin/
COPY --from=builder /build/module_l1bis/target/jdict-all.jar /var/www/html/module_l1bis/target/jdict-all.jar

RUN if ls /var/www/html/module_l1bis/definitions.dict.part_* >/dev/null 2>&1; then \
      cat /var/www/html/module_l1bis/definitions.dict.part_* > /var/www/html/module_l1bis/definitions.dict && \
      rm -f /var/www/html/module_l1bis/definitions.dict.part_*; \
    fi && \
    ls -lh /var/www/html/module_l1bis/definitions.dict /var/www/html/module_l1bis/definitions.index

RUN chmod +x /var/www/html/module_l1/bin/* \
    && chown -R www-data:www-data /var/www/html

EXPOSE 80
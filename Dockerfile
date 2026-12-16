FROM debian:bookworm-slim AS builder

RUN apt-get update && apt-get install -y --no-install-recommends \
    gcc make libc6-dev ca-certificates openjdk-17-jdk-headless maven \
 && rm -rf /var/lib/apt/lists/*

# 1. Compilation du module C (module_l1 -> bin/)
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

# 2. Compilation du module Java (module_l1bis -> target/jdict-all.jar)
WORKDIR /build/module_l1bis
COPY module_l1bis/ ./

RUN mkdir -p /build/module_l1bis/target /tmp/jdict-classes && \
    find src/main/java -name "*.java" > /tmp/sources.txt && \
    if [ -f pom.xml ]; then \
      echo "=== Tentative Maven ===" && \
      mvn -B -DskipTests package || echo "=== Echec Maven (voir ci-dessus) ==="; \
    fi && \
    if [ ! -f target/jdict-all.jar ]; then \
      BUILT_JAR=$(find target -maxdepth 2 -name "*.jar" ! -name "original-*" 2>/dev/null | head -n 1 || true); \
      if [ -n "$BUILT_JAR" ]; then \
        cp "$BUILT_JAR" target/jdict-all.jar; \
      else \
        CP=$(find /root/.m2 /usr/share/java -name "*.jar" 2>/dev/null | tr '\n' ':' || true); \
        echo "=== Compilation javac (classpath: ${CP:-vide}) ===" && \
        if [ -n "$CP" ]; then \
          javac -encoding UTF-8 -cp "$CP" -d /tmp/jdict-classes @/tmp/sources.txt; \
        else \
          javac -encoding UTF-8 -d /tmp/jdict-classes @/tmp/sources.txt; \
        fi && \
        jar --create --file=target/jdict-all.jar -C /tmp/jdict-classes .; \
      fi; \
    fi && \
    ls -lh /build/module_l1bis/target/jdict-all.jar

FROM php:8.3-apache

RUN apt-get update \
 && apt-get install -y --no-install-recommends libpq-dev default-jre-headless \
 && docker-php-ext-install pdo_pgsql \
 && a2enmod rewrite headers \
 && rm -rf /var/lib/apt/lists/*

RUN echo "ServerName localhost" > /etc/apache2/conf-available/servername.conf \
 && a2enconf servername \
 && echo "expose_php = Off" > /usr/local/etc/php/conf.d/securite.ini \
 && printf "ServerTokens Prod\nServerSignature Off\n<Directory /var/www/html>\n  Options -Indexes\n  AllowOverride All\n</Directory>\n" \
    > /etc/apache2/conf-enabled/zz-securite.conf

ENV PORT=10000
RUN sed -i 's/Listen 80/Listen ${PORT}/' /etc/apache2/ports.conf \
 && sed -i 's/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/' /etc/apache2/sites-available/000-default.conf

RUN mkdir -p /var/www/data /var/www/html/uploads \
 && chown -R www-data:www-data /var/www/data /var/www/html/uploads

WORKDIR /var/www
COPY --from=builder /build/module_l1/bin/ /var/www/module_l1/bin/
COPY --from=builder /build/module_l1bis/target/jdict-all.jar /var/www/module_l1bis/target/jdict-all.jar
COPY module_l1bis/ /var/www/module_l1bis/
COPY module_l3/ /var/www/html/

RUN chmod -R a+rX /var/www/module_l1 /var/www/module_l1bis /var/www/html \
 && chmod +x /var/www/module_l1/bin/* 2>/dev/null || true

EXPOSE 10000
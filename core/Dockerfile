ARG PHP_IMAGE
FROM ${PHP_IMAGE}
RUN apt-get update && apt-get install -y --no-install-recommends ca-certificates curl gnupg libpq-dev \
 && curl -fsS https://www.postgresql.org/media/keys/ACCC4CF8.asc -o /tmp/pgdg.asc \
 && gpg --batch --show-keys --with-colons /tmp/pgdg.asc | grep -F 'B97B0AFCAA1A47F044F244A07FCC7D46ACCC4CF8' \
 && install -m 0644 /tmp/pgdg.asc /usr/share/keyrings/pgdg.asc \
 && . /etc/os-release && echo "deb [signed-by=/usr/share/keyrings/pgdg.asc] https://apt.postgresql.org/pub/repos/apt $VERSION_CODENAME-pgdg main" > /etc/apt/sources.list.d/pgdg.list \
 && apt-get update && apt-get install -y --no-install-recommends postgresql-client-18 \
 && docker-php-ext-install pdo_pgsql && rm -rf /var/lib/apt/lists/* /tmp/pgdg.asc
WORKDIR /app
COPY migrations ./migrations
COPY src ./src
COPY public ./public
COPY bin ./bin
COPY tests ./tests
COPY --from=estimate_config config.json /app/estimator-config.json
COPY --from=estimate_vectors estimator-vectors.json /app/tests/estimator-vectors.json
RUN mkdir -m 0700 /lab-backups && chown 10001:10001 /lab-backups
USER 10001:10001
CMD ["php","-S","0.0.0.0:8080","-t","public","public/index.php"]

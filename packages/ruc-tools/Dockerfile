FROM php:8.3-cli-alpine

LABEL version="2.2.0" \
      description="RUC Tool CLI - importa el padron SUNAT a Postgres con esquema compatible con CodeRED-Platform" \
      maintainer="CodeRED Platform"

# Dependencias del sistema. libedit, lz4-libs y zstd-libs las necesitan los
# binarios de PostgreSQL 16 que se copian más abajo.
# postgresql-dev es necesaria para compilar pdo_pgsql.
RUN apk add --no-cache \
    bash \
    git \
    coreutils \
    libedit \
    lz4-libs \
    zstd-libs \
    postgresql-dev \
    oniguruma-dev

# psql/pg_dump/pg_restore 16, la versión EXACTA del servidor, tomados de la imagen
# oficial. Alpine retiró postgresql16-client, y el "postgresql-client" genérico
# resuelve a la última versión mayor (ej. 18), cuyos dumps --format=custom no se
# pueden restaurar con herramientas de la 16.
COPY --from=postgres:16-alpine \
    /usr/local/bin/psql \
    /usr/local/bin/pg_dump \
    /usr/local/bin/pg_restore \
    /usr/local/bin/
RUN psql --version | grep -F ' 16.' \
  && pg_dump --version | grep -F ' 16.' \
  && pg_restore --version | grep -F ' 16.'

# Extensiones PHP: solo pdo_pgsql (la herramienta es Postgres-only) + mbstring (ISO-8859-1 -> UTF-8)
RUN docker-php-ext-install -j$(nproc) \
    pdo \
    pdo_pgsql \
    mbstring

# Install Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

WORKDIR /app

# Copy application
COPY . .

# Install dependencies (baked into the image; overridden por bind mount en dev,
# pero el entrypoint las reinstala automáticamente si vendor/ falta)
RUN composer install --no-dev --optimize-autoloader --no-interaction

# Create necessary directories
RUN mkdir -p /root/.ruc-tool/backups /root/.ruc-tool/logs && \
    chmod -R 755 /root/.ruc-tool

# Set environment
ENV HOME=/root

RUN chmod +x /app/docker-entrypoint.sh

ENTRYPOINT ["/app/docker-entrypoint.sh"]
CMD ["tail", "-f", "/dev/null"]

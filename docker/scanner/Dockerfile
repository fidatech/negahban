# Negahban application + full scanner toolchain in one image.
# Used by the app, the queue worker, and the scheduler so any of them can
# shell out to the OSS scanners.
FROM php:8.3-cli-bookworm

ENV DEBIAN_FRONTEND=noninteractive \
    NODE_MAJOR=20 \
    GO_VERSION=1.22.5

# --- System deps ----------------------------------------------------------
RUN apt-get update && apt-get install -y --no-install-recommends \
        git curl unzip ca-certificates gnupg bsdmainutils dnsutils \
        libzip-dev libpng-dev libonig-dev \
        chromium \
    && docker-php-ext-install pdo_mysql zip mbstring bcmath gd \
    && rm -rf /var/lib/apt/lists/*

# --- Composer -------------------------------------------------------------
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# --- Node + Lighthouse ----------------------------------------------------
RUN curl -fsSL https://deb.nodesource.com/setup_${NODE_MAJOR}.x | bash - \
    && apt-get install -y --no-install-recommends nodejs \
    && npm install -g lighthouse \
    && rm -rf /var/lib/apt/lists/*
# Lighthouse drives the system Chromium.
ENV CHROME_PATH=/usr/bin/chromium

# --- Go (for nuclei & gitleaks) ------------------------------------------
RUN curl -fsSL https://go.dev/dl/go${GO_VERSION}.linux-amd64.tar.gz | tar -C /usr/local -xz
ENV PATH="/usr/local/go/bin:/root/go/bin:${PATH}"

# nuclei — templated CVE / misconfiguration scanner
RUN go install -v github.com/projectdiscovery/nuclei/v3/cmd/nuclei@latest \
    && nuclei -update-templates || true

# gitleaks — committed-secret scanner
RUN go install -v github.com/gitleaks/gitleaks/v8@latest

# --- testssl.sh -----------------------------------------------------------
RUN git clone --depth 1 https://github.com/drwetter/testssl.sh.git /opt/testssl \
    && ln -s /opt/testssl/testssl.sh /usr/local/bin/testssl.sh

# --- PHPStan (global, for the code-quality module) ------------------------
RUN composer global require phpstan/phpstan --no-interaction \
    && ln -s /root/.composer/vendor/bin/phpstan /usr/local/bin/phpstan 2>/dev/null \
    || ln -s /root/.config/composer/vendor/bin/phpstan /usr/local/bin/phpstan

WORKDIR /app

# App dependencies are installed at runtime via the mounted volume, so the
# image stays generic. Run `composer install` once the volume is mounted.
RUN mkdir -p /var/negahban/workspace

EXPOSE 8000
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]

FROM php:8.4-cli

RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip zsh libzip-dev libicu-dev \
    && docker-php-ext-install pdo_mysql pcntl bcmath zip intl \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && rm -rf /var/lib/apt/lists/* /tmp/pear

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

ARG UID=1000
ARG GID=1000
RUN groupadd -o -g ${GID} app && useradd -m -s /usr/bin/zsh -u ${UID} -g ${GID} app

WORKDIR /var/dev/fansapi-challenge/challenge
USER app

RUN git clone --depth 1 https://github.com/ohmyzsh/ohmyzsh.git /home/app/.oh-my-zsh \
    && cp /home/app/.oh-my-zsh/templates/zshrc.zsh-template /home/app/.zshrc
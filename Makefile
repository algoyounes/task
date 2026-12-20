DC = docker compose -f ops/compose.yaml
RUN = $(DC) run --rm app

.PHONY: up down setup test shell horizon

up:
	UID=$$(id -u) GID=$$(id -g) $(DC) up -d --build

down:
	$(DC) down

setup: up
	$(RUN) composer install
	$(RUN) sh -c "test -f .env || cp .env.example .env"
	$(RUN) php artisan key:generate
	$(RUN) php artisan migrate --force

test:
	$(RUN) php artisan test

shell:
	$(DC) exec app zsh

horizon:
	$(DC) logs -f horizon

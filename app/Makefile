export UID := $(shell id -u)
export GID := $(shell id -g)

PHP = docker compose run --rm --no-deps php
SEEDS ?= 0 1999
SEED ?= 46
SEASONS ?= 300

PHP_LIVE = docker compose run --rm -e APP_ENV=test -e DATABASE_URL=postgresql://poka:poka@postgres:5432/poka -e REDIS_URL=redis://redis:6379 php

.PHONY: up down install test test-integration stan cs cs-fix infection check poll sverka simulate balance

up: install
	docker compose up -d --build --wait
	$(PHP) bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration

down:
	docker compose down

install:
	docker compose build php
	$(PHP) composer install --no-interaction

test:
	$(PHP) vendor/bin/phpunit --coverage-text --only-summary-for-coverage-text

# Тесты с настоящей базой: схема тестовой базы — по миграциям.
test-integration:
	$(PHP_LIVE) sh -c 'bin/console doctrine:database:create --if-not-exists -q && bin/console doctrine:migrations:migrate -n -q && vendor/bin/phpunit --group integration'

stan:
	$(PHP) vendor/bin/phpstan analyse

cs:
	$(PHP) vendor/bin/php-cs-fixer fix --dry-run --diff

cs-fix:
	$(PHP) vendor/bin/php-cs-fixer fix

infection:
	$(PHP) vendor/bin/infection --threads=max

check: cs stan test

poll:
	docker compose exec php bin/console bot:poll

# PHP-движок и Python-прототип на одних сидах: make sverka SEEDS="0 1999"
sverka:
	PHP="docker compose run --rm --no-deps -e NAKAZY php php" packages/engine/tests/Prototype/sverka.sh $(SEEDS)

simulate:
	$(PHP) bin/console game:simulate --seed=$(SEED)

# Сезоны ботов с сидами от 0: таблица побед по стилям, скорость и профиль тика.
balance:
	$(PHP) bin/console game:simulate --seasons=$(SEASONS)

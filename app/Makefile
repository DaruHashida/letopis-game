export UID := $(shell id -u)
export GID := $(shell id -g)

PHP = docker compose run --rm --no-deps php
SEEDS ?= 0 1999

.PHONY: up down install test stan cs cs-fix infection check poll sverka

up: install
	docker compose up -d --build --wait

down:
	docker compose down

install:
	docker run --rm -u $(UID):$(GID) -v $(CURDIR):/app composer:2 install --no-interaction

test:
	$(PHP) vendor/bin/phpunit --coverage-text --only-summary-for-coverage-text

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
	PHP="$(PHP) php" packages/engine/tests/Prototype/sverka.sh $(SEEDS)

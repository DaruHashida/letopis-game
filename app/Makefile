export UID := $(shell id -u)
export GID := $(shell id -g)

PHP = docker compose run --rm --no-deps php
SEEDS ?= 0 1999
SEED ?= 46
SEASONS ?= 300

.PHONY: up down install test stan cs cs-fix infection check poll sverka simulate balance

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
	PHP="docker compose run --rm --no-deps -e NAKAZY php php" packages/engine/tests/Prototype/sverka.sh $(SEEDS)

simulate:
	$(PHP) bin/console game:simulate --seed=$(SEED)

# Сезоны ботов с сидами от 0: таблица побед по стилям, скорость и профиль тика.
balance:
	$(PHP) bin/console game:simulate --seasons=$(SEASONS)

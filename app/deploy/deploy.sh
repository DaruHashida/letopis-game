#!/usr/bin/env bash
# Выкатывает образ без простоя: ./deploy.sh poka-app:<версия>
# Откат — та же команда с прошлой версией.
set -euo pipefail
cd "$(dirname "$0")"

image=${1:?какой образ выкатить}
mkdir -p upstream acme

# Два запуска разом заняли бы один и тот же свободный цвет.
exec 9>.deploy.lock
flock -n 9 || { echo 'Выкладка уже идёт.' >&2; exit 1; }

active=$(cat active 2>/dev/null || true)
if [[ $active == blue ]]; then next=green; else next=blue; fi
if [[ $next == blue ]]; then export BLUE_IMAGE=$image; else export GREEN_IMAGE=$image; fi

compose() { docker compose --env-file .env.prod "$@"; }

compose up -d --wait postgres redis rabbitmq
if ! compose up -d --wait --no-deps "php-$next"; then
    compose logs --tail 50 "php-$next" >&2
    compose stop "php-$next"
    echo "Новая версия не ожила, работает прежняя: ${active:-никакая}." >&2
    exit 1
fi

compose exec -T "php-$next" php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration

# Пишем поверх, а не подменяем файл: nginx всегда видит его целиком через каталог.
echo "upstream php { server php-$next:9000; }" > upstream/active.conf
compose up -d --no-deps nginx
compose exec -T nginx nginx -t
old_workers=$(compose exec -T nginx pgrep -f 'nginx: worker' | paste -sd' ')
compose exec -T nginx nginx -s reload
# Прежние процессы nginx ещё шлют запросы в старый php: гасить его можно только после их выхода.
compose exec -T nginx timeout 30 sh -c "for pid in $old_workers; do while kill -0 \$pid 2>/dev/null; do sleep 0.2; done; done"
echo "$next" > active

if [[ -n $active ]]; then
    compose stop "php-$active"
fi

# Воркер доделывает текущее письмо и уходит, новый подхватывает очередь с того же места.
WORKER_IMAGE=$image compose --profile worker up -d --no-deps worker simulator
compose exec -T "php-$next" php bin/console bot:webhook
echo "Выкачено: $image ($next)."

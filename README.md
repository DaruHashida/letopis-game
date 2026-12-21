# Пока ты спал

Асинхронная стратегия-летопись в Telegram: раз в сутки князь отдаёт дружине наказ, а утром узнаёт, что случилось, пока он спал.

- `pravila/` — правила игры и прототип на Python. Правила — эталон.
- `app/` — приложение на Symfony; движок без фреймворка — в `app/packages/engine`.
- [План реализации](<Пока ты спал — план реализации на PHP.md>)

## Запуск

Нужны Docker с Compose и make. Все команды — из `app/`.

| Команда | Что делает |
| --- | --- |
| `make up` | ставит зависимости, поднимает nginx, php-fpm, PostgreSQL, Redis, RabbitMQ |
| `make check` | стиль, PHPStan, тесты с покрытием |
| `make infection` | мутационные тесты движка |
| `make sverka` | сверяет с прототипом карты, дружины, знание и пути на 2000 сидах и ходьбу на 40; нужен `python3` |
| `make poll` | бот отвечает с этой машины, без вебхука |

Живость — <http://localhost:8080/health>. Другой порт — `HTTP_PORT=8081 make up`.

Для `make poll` положите токен от BotFather в `app/.env.local`: `TELEGRAM_BOT_TOKEN=…`. Если у бота уже стоит вебхук, Telegram опрос не разрешит: для разработки заведите отдельного бота.

## Сервер

Нужны Docker с Compose, домен и доступ к `api.telegram.org`.

1. Каталог для выкладки, например `/opt/poka`; пользователь выкладки состоит в группе `docker` и владеет каталогом.
2. Сертификат: `certbot certonly --standalone -d домен`, затем скопируйте `fullchain.pem` и `privkey.pem` в каталог `TLS_DIR`. Ссылки из `/etc/letsencrypt/live` в контейнере не откроются. Продление — через `--webroot -w /opt/poka/acme`, после него скопировать файлы и перезагрузить nginx.
3. `app/deploy/.env.prod.example` → `/opt/poka/.env.prod`, заполнить, `chmod 600`.
4. В GitHub: переменные `DEPLOY_HOST`, `DEPLOY_USER`, `DEPLOY_PATH`; секреты `DEPLOY_SSH_KEY` и `DEPLOY_KNOWN_HOSTS` (вывод `ssh-keyscan домен`, сверенный с ключом сервера).

После этого каждый пуш в `main` проверяется и выкатывается. Новая версия поднимается рядом со старой; не ожила — продолжает работать старая. Откат: `/opt/poka/deploy.sh poka-app:<прошлый коммит>`.

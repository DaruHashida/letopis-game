#!/bin/sh
# Запрос идёт прямо в php-fpm: новый контейнер проверяют до того, как на него переключён nginx.
REQUEST_METHOD=GET REQUEST_URI=/health SCRIPT_NAME=/index.php SCRIPT_FILENAME=/app/public/index.php \
    cgi-fcgi -bind -connect 127.0.0.1:9000 | grep -q '"status":"ok"'

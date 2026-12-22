#!/usr/bin/env bash
# Сверяет дампы PHP-движка и Python-прототипа на сидах ОТ ДО: sverka.sh [ОТ ДО]. Запускать из app/.
# PHP — чем запускать php, если он не на этой машине.
set -euo pipefail

from=${1:-0}
to=${2:-1999}
here=packages/engine/tests/Prototype
out=var/sverka
chunk=50

# Сиды делятся на куски по числу ядер: в один поток прототип считает пути полчаса.
run() { # что, расширение, последний сид, команда
    seq "$from" "$chunk" "$3" | while read -r first; do
        last=$((first + chunk - 1))
        echo "$first $((last < $3 ? last : $3))"
    done | xargs -P "$(nproc)" -L 1 sh -c "$4 \"\$0\" \"\$1\" > $out/$1.$2.\$(printf %07d \"\$0\")"
    cat "$out/$1.$2."* > "$out/$1.$2"
}

# Наказы ботов для сезона пишет прототип, читает PHP.
export NAKAZY=$out/nakazy

for kind in world bands paths walk season boty letopis; do
    last=$to
    # Ходьба — десять суток игры на сид, прототипу это четыре секунды; сезон — четырнадцать суток с ботами:
    # season играет записанные наказы ботов прототипа, boty — наказы, что отдают боты движка; letopis — летопись сезона с ботами.
    case $kind in
        walk) many=40 ;;
        season | boty | letopis) many=200 ;;
        *) many=0 ;;
    esac
    if [ "$many" -gt 0 ]; then
        chunk=5
        if [ $((last - from)) -ge "$many" ]; then
            last=$((from + many - 1))
        fi
    fi
    rm -rf "$out/$kind".* "$NAKAZY"
    mkdir -p "$out" "$NAKAZY"
    start=$SECONDS
    run "$kind" python "$last" "python3 -B $here/dump_$kind.py"
    middle=$SECONDS
    if [ "$kind" = letopis ]; then
        # Летопись — в приложении, а не в движке.
        run "$kind" php "$last" "${PHP:-php} tests/Chronicle/dump.php"
    else
        run "$kind" php "$last" "${PHP:-php} $here/dump.php $kind"
    fi
    cmp "$out/$kind.python" "$out/$kind.php"
    echo "$kind: сиды $from–$last совпали; Python $((middle - start)) с, PHP $((SECONDS - middle)) с"
done

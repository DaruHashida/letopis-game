"""Сезон, где наказы отдают боты, а не файл: наказы и журнал. Боты PHP должны отдать те же наказы, что боты прототипа.

python3 -B dump_boty.py ОТ ДО      — sha256 дампа для каждого сида
python3 -B dump_boty.py СИД        — сам дамп
"""
from common import main
from dump_season import orders, play, report


def dump(seed):
    g = play(seed)
    return orders(g) + report(g)


if __name__ == '__main__':
    main(dump)

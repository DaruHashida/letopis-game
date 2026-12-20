"""Дружины сразу после создания сезона.

python3 -B dump_bands.py ОТ ДО      — sha256 дампа для каждого сида
python3 -B dump_bands.py СИД        — сам дамп
Формат — как у BandsDump.php.
"""
from common import main, season


def knowledge(b):
    """Карта — в порядке, в каком клетки узнали: он тоже должен совпасть."""
    return [
        'карта ' + ' '.join(f'{x},{y}{t}' for (x, y), t in b.seen.items()),
        'узнали ' + ' '.join(f'{x},{y}:{t}' for (x, y), t in sorted(b.seen_at.items())),
        'побывали ' + ' '.join(f'{x},{y}' for x, y in sorted(b.visited)),
        'приметы ' + ' '.join(f'{x},{y}:{int(s["wolves"])}{int(s["stones"])}{int(s["smoke"])}'
                              for (x, y), s in sorted(b.signs.items())),
        'цены ' + ' '.join(f'{x},{y}:{t}:{p:.6f}' for (x, y), (t, p) in sorted(b.price_seen.items())),
        f'столица {int(b.capital_known)}',
    ]


def dump(seed):
    g = season(seed)
    lines = []
    for b in g.bands:
        lines.append(f'дружина {b.id} {b.name} {b.pos[0]},{b.pos[1]} серебро {b.silver:.6f}')
        lines.append('люди ' + ' '.join(f'{n}({b.traits[n]}):{h:.6f}' for n, h in zip(b.names, b.people)))
        lines += knowledge(b)
    lines.append(f'random {g.rng.getrandbits(32)}')
    return '\n'.join(lines) + '\n'


if __name__ == '__main__':
    main(dump)

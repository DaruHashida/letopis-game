"""Дамп миров Python-прототипа — эталон для сверки с PHP-движком.

python3 -B dump_world.py ОТ ДО      — sha256 дампа для каждого сида
python3 -B dump_world.py СИД        — сам дамп
Формат — как у WorldDump.php.
"""
import hashlib
import random
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parents[5] / 'pravila' / 'prototip'))
from dvizhok import World  # noqa: E402


def cells(items):
    return ' '.join(f'{x},{y}' for x, y in items)


def dump(seed):
    w = World(random.Random(seed), 8)
    lines = [''.join(row) for row in w.t]
    lines.append('starts ' + cells(w.starts))
    lines.append('capital ' + cells([w.capital]))
    for v in w.villages:
        side, far = w.oldtimers(v)
        lines.append(f'village {v[0]},{v[1]} {"market" if v in w.markets else "plain"} {side}; {far}')
    for start, route in zip(w.road_from, w.road_routes):
        lines.append(f'route {start[0]},{start[1]}: {cells(route)}')
    for c, n in sorted(w.road_next.items()):
        lines.append(f'next {c[0]},{c[1]} {n[0]},{n[1]}')
    for c, kind in sorted(w.dkind.items()):
        lines.append(f'danger {c[0]},{c[1]} {kind}')
    lines.append(f'furs {sum(w.stock.values())}')
    lines.append(f'random {w.rng.getrandbits(32)}')     # случай израсходован одинаково
    return '\n'.join(lines) + '\n'


if __name__ == '__main__':
    if len(sys.argv) == 2:
        sys.stdout.write(dump(int(sys.argv[1])))
    else:
        for s in range(int(sys.argv[1]), int(sys.argv[2]) + 1):
            print(s, hashlib.sha256(dump(s).encode()).hexdigest())

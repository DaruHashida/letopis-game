"""Знание после блужданий, риск, пути и разведка.

python3 -B dump_paths.py ОТ ДО      — sha256 дампа для каждого сида
python3 -B dump_paths.py СИД        — сам дамп
Формат — как у PathsDump.php.
"""
import random

from common import main, season
from dump_bands import knowledge
from dvizhok import N4, SIDE8, nbrs

MODES = [(True, 0), (False, 0), (True, 0.2), (True, 0.5), (True, 0.6), (False, 1.0)]


def wander(g, b, r):
    for _ in range(40):
        ways = [v for v in nbrs(b.pos, N4) if b.seen.get(v) not in (None, 'M')]
        if not ways:
            continue
        b.pos = r.choice(ways)
        g.reveal(b, b.pos)
        if b.pos in g.world.danger:
            b.known_danger.add(b.pos)


def dump(seed):
    g = season(seed)
    r = random.Random(seed + 1_000_000)
    lines = []
    for b in g.bands:
        wander(g, b, r)
        lines.append(f'дружина {b.id} {b.pos[0]},{b.pos[1]}')
        lines += knowledge(b)
        for _ in range(6):
            x = r.randrange(26)
            goal = (x, r.randrange(26))
            for unknown, w in MODES:
                path, cost = g.path_to(b, lambda u: u == goal, allow_unknown=unknown, risk_w=w)
                lines.append(f'путь {goal[0]},{goal[1]} ' + (f'{path[0][0]},{path[0][1]} {cost:.6f}' if path else 'нет'))
        safe = g.safe_cells(b)
        for _ in range(10):
            x = r.randrange(26)
            c = (x, r.randrange(26))
            lines.append(f'риск {c[0]},{c[1]} {g.risk(b, c, safe):.6f}')
        for how in ('смело', 'осторожно'):
            for side in SIDE8:
                plan = g.act(b, f'разведать {how}:{side}')
                path = plan and plan['path']
                lines.append(f'разведка {how} ' + (f'{path[-1][0]},{path[-1][1]} {path[0][0]},{path[0][1]}' if path else 'нет'))
    lines.append(f'random {r.getrandbits(32)}')
    return '\n'.join(lines) + '\n'


if __name__ == '__main__':
    main(dump)

"""Десять суток ходьбы по заданному распорядку: видимость, гиблые места, жалованье, разгром, возрождение.

python3 -B dump_walk.py ОТ ДО      — sha256 дампа для каждого сида
python3 -B dump_walk.py СИД        — сам дамп
Распорядок и формат — как у WalkDump.php.
"""
import json

from common import main, season
from dump_bands import knowledge
from dvizhok import P, SIDE8


def choose(g, b):
    what = (g.tick // 150 + b.id) % 3
    if what == 0:
        return g.path_to(b, lambda u: b.seen.get(u) == 'V')[0]
    if what == 1 and b.capital_known:
        return g.path_to(b, lambda u: u == g.world.capital, allow_unknown=True, risk_w=0.5)[0]
    side = SIDE8[(g.tick // 60 + b.id) % 8]
    plan = g.act(b, f"разведать {'осторожно' if b.id % 2 else 'смело'}:{side}")
    return plan and plan['path']


def act(g, b):
    """Возвращает, сколько здоровья прибавится само."""
    if not b.n or b.transit_left:
        return 0.3
    if g.tick < getattr(b, 'stuck_until', 0):
        return 1.5
    if g.world.terr(b.pos) == 'V' and b.avg_hp() < 95 and b.spare() >= b.n:
        g.stay(b, {'label': 'лечится'})
        return 0
    path = choose(g, b)
    if path:
        b.path = path[:1]
        b.transit_left = max(1, round(P['COST'].get(g.world.terr(path[0]), 9) * (1.15 if b.id % 2 else 1)))
    return 0.3


def step(g, out):
    if g.tick % 144 == 0 and g.tick > 0:
        g.daily()
    if g.tick % 100 == 50:
        for b in g.bands:
            if b.n:
                b.furs += 7.3
                b.silver += 5 * b.id
    g.arrived = set()
    for b in g.bands:
        if b.transit_left > 0 and b.n:
            b.transit_left -= 1
            if b.transit_left == 0:
                g.enter(b, b.path.pop(0))
    g.compute_visibility()
    seen = {k: [o.id for o in v] for k, v in g.vis.items() if v}
    if seen:
        out.append(f'{g.tick} видят ' + ' '.join(f'{k}:{",".join(map(str, v))}' for k, v in sorted(seen.items())))
    for b in g.bands:
        heal = act(g, b)
        b.people = [min(100, h + heal) for h in b.people]
    g.tick += 1


def dump(seed):
    g = season(seed, trace=True)
    for b in g.bands:
        b.gait = 'скрытный' if b.id % 2 else 'обычный'
    out = []
    while g.tick < 1440:
        step(g, out)
        if g.tick % 120 == 0:
            for b in g.bands:
                out.append(f'{g.tick} дружина {b.id} {b.pos[0]},{b.pos[1]} ход {b.transit_left} меха {b.furs:.6f} '
                           f'серебро {b.silver:.6f} разгромов {b.wiped} выбыла {int(b.out)}')
                out.append('люди ' + ' '.join(f'{n}({b.traits[n]}):{h:.6f}' for n, h in zip(b.names, b.people)))
                out += knowledge(b)
    for t, typ, data in g.events:
        if typ != 'found':      # находка столицы — этап 4
            out.append(f'{t} {typ} ' + json.dumps(data, ensure_ascii=False, separators=(',', ':')))
    out.append(f'random {g.rng.getrandbits(32)}')
    return '\n'.join(out) + '\n'


if __name__ == '__main__':
    main(dump)

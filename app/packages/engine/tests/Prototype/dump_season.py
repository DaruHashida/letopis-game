"""Сезон с ботами прототипа: наказы, журнал событий и итог.

python3 -B dump_season.py ОТ ДО      — sha256 дампа для каждого сида
python3 -B dump_season.py СИД        — сам дамп
Наказы ботов пишутся в папку $NAKAZY, в файл СИД.jsonl, по строке JSON на наказ: их читает SeasonDump.php.

Сезон с номером s — как в progon.py: восемь стилей, места по жребию от s, мир от сида 5000 + s;
свой случай у ботов — от сида мира × 7 + 1 (правило 23).
Два места, где правила уточнили прототип, повторены здесь, а не в нём:
 - обход гиблого места на трассе (правило 06, п. 13 README);
 - торги для слов стариков при равной дали — по x, потом по y (правило 07, п. 15 README).
И два места, где прототип ошибался, а правило говорит ясно:
 - `hurt` в событии `danger` — здоровье самой жертвы, а не первого её тёзки в дружине (правило 12);
 - наём, когда в том же тике в селе уже наняли и человек подорожал: денег не хватает — не нанимают,
   а не уходят в минус (правило 10, условия найма — на цену в момент найма).
"""
import json
import os
import random

from common import main
import boty
from dvizhok import Game, P

ROSTER = ['хозяйственник', 'первопроходец', 'осадник', 'разбойник', 'мытарь', 'ловчий', 'терпеливый', 'случайный']
# Имена событий и ключей, как в правилах.
# Мир сезона — от своего сида, а не от сида жребия мест: иначе места связаны с картой.
WORLD_SEED = 5000
RENAME = {'sapped': 'walls_burned'}


class Season(Game):
    def __init__(self, seed, archetypes):
        self.orders = []
        self._rolls, self._culls = [], []
        super().__init__(seed, archetypes, trace=True)
        self.world.markets = sorted(self.world.markets)
        randrange = self.rng.randrange

        def roll(*args):
            value = randrange(*args)
            self._rolls.append(value)
            return value
        self.rng.randrange = roll

    def apply_policy(self, b):
        super().apply_policy(b)
        # «Сколько» есть только у найма; у прочих шагов прототип пишет что попало, движок держит 1.
        steps = [dict(куда=list(st['куда']), что=st['что'], до=st.get('до', 'пока'),
                      сколько=st['сколько'] if st['что'] == 'продать, нанять' else 1) for st in b.plan]
        self.orders.append(dict(тик=self.tick, дружина=b.id, нрав=b.nakaz.get('нрав', 'тихо'), шаги=steps))

    def enter(self, b, c):
        start = len(self.events)
        self._rolls, self._culls = [], []
        super().enter(b, c)
        for _, typ, d in self.events[start:]:
            if typ == 'danger':
                health = self._culls[0][self._rolls[0]]
                d['hurt'] = d['victim'] if 0 < health < 40 else None

    def cull(self, b):
        self._culls.append(list(b.people))
        return super().cull(b)

    def stay(self, b, p):
        w = self.world
        if p['label'] == 'нанимает' and w.terr(b.pos) == 'V' and b.spare() < self.hire_price(b.pos) + P['UPKEEP'] * 2:
            return
        super().stay(b, p)

    def follow_road(self, b):
        w = self.world
        nxt = w.road_next.get(b.pos)
        if nxt is None or nxt not in b.known_danger:
            return super().follow_road(b)
        while nxt in b.known_danger:
            nxt = w.road_next.get(nxt, w.capital)
        path, _ = self.path_to(b, lambda u: u == nxt)
        return self.plan_move(path, 'идёт по старой дороге')


def play(seed, season=Season):
    a = list(ROSTER)
    random.Random(seed).shuffle(a)
    boty.NRAV_OVERRIDE.clear()
    boty.R.seed((WORLD_SEED + seed) * 7 + 1)
    g = season(WORLD_SEED + seed, a)
    g.run()
    return g


def event(t, typ, data):
    data = dict(data)
    if 'from_' in data:
        data['from'] = data.pop('from_')
    # Союзов в игре нет: помощников в бою не бывает, в правиле 15 этого ключа нет.
    data.pop('helpers', None)
    return json.dumps([t, RENAME.get(typ, typ), data], ensure_ascii=False, sort_keys=True, separators=(',', ':'))


def orders(g):
    return ''.join(json.dumps(o, ensure_ascii=False, separators=(',', ':')) + '\n' for o in g.orders)


def dump(seed):
    g = play(seed)
    with open(f"{os.environ['NAKAZY']}/{seed}.jsonl", 'w') as f:
        f.write(orders(g))
    return report(g)


def report(g):
    """Журнал событий и итог сезона."""
    out = [event(t, typ, d) for t, typ, d in g.events]
    w = g.world
    out.append(f'столица {w.owner} стены {w.walls}')
    for b in g.bands:
        src = ' '.join(f'{k}:{v}' for k, v in sorted(b.glory_src.items()))
        out.append(f'дружина {b.id} {b.pos[0]},{b.pos[1]} ход {b.transit_left} меха {b.furs:.6f} серебро {b.silver:.6f} '
                   f'слава {b.points} ({src}) разгромов {b.wiped} выбыла {int(b.out)}')
        out.append('люди ' + ' '.join(f'{n}:{h:.6f}' for n, h in zip(b.names, b.people)))
    out.append(f'random {g.rng.getrandbits(32)}')
    return '\n'.join(out) + '\n'


if __name__ == '__main__':
    main(dump)

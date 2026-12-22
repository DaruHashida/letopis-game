"""Летопись прототипа по сезону с ботами: выпуски канала и донесения дружинам, по порядку выпусков.

python3 -B dump_letopis.py ОТ ДО      — sha256 дампа для каждого сида
python3 -B dump_letopis.py СИД        — сам дамп
Сезон — как в dump_season.py; у летописи свой случай — от сида мира × 7 + 2.

Летопись прототипа пишут после сезона, а в игре — в час выпуска. Поэтому здесь поправлено то,
что в прототипе зависит от конца сезона или от хешей Python:
 - множества клеток перебираются по порядку: деревни — как дружина их узнала, прочее — по x, потом по y
   (в прототипе при равной дали ближнюю деревню выбирал хеш);
 - цены на торгу в вечернем выпуске — на час выпуска, а не на конец сезона;
 - примета человека — его собственная: имена повторяются, когда список кончился, а прототип
   держал приметы по имени, и тёзке доставалась чужая;
 - что дружина знала, — к часу выпуска: без клеток, гиблых мест, лесов и столицы, узнанных в тике этого часа,
   и без слов стариков, сказанных в этот час; объявление о столице, назначенное на этот час, — в нём.
И то, в чём летопись прототипа расходится с правилами:
 - деревни зовутся, как в мире, — по списку правила 01; у летописи прототипа список свой;
 - имя гиблого места — по его виду; прототип при этом ещё и тянул жребий, который не нужен;
 - зимовий в игре нет — нет их и в легенде чертежа;
 - у пустого наказа прототип писал «Наказ за день: .».
"""
import builtins
import json
import random

from common import main
import letopis
from dump_season import WORLD_SEED, Season, play as play_season


class OrderedSet(dict):
    """Множество, что перебирается в порядке добавления."""

    def __init__(self, items=()):
        super().__init__((x, None) for x in items)

    def add(self, x):
        self[x] = None


def ordered_sorted(items, **kw):
    if isinstance(items, (set, frozenset)):
        items = builtins.sorted(items)
    return builtins.sorted(items, **kw)


letopis.set = OrderedSet
letopis.sorted = ordered_sorted


# Имена деревень правила 01 по кругу: [именительный, родительный, «в …»].
VILLAGES = [
    ('Ольховка', 'Ольховки', 'в Ольховке'), ('Заречье', 'Заречья', 'в Заречье'), ('Липня', 'Липни', 'в Липне'),
    ('Медведково', 'Медведкова', 'в Медведкове'), ('Воронье', 'Воронья', 'в Воронье'), ('Горелово', 'Горелова', 'в Горелове'),
    ('Студенец', 'Студенца', 'в Студенце'), ('Каменка', 'Каменки', 'в Каменке'), ('Глухово', 'Глухова', 'в Глухове'),
    ('Ржавец', 'Ржавца', 'в Ржавце'), ('Березник', 'Березника', 'в Березнике'), ('Овражье', 'Овражья', 'в Овражье'),
    ('Кривцы', 'Кривцов', 'в Кривцах'), ('Дубки', 'Дубков', 'в Дубках'), ('Мшага', 'Мшаги', 'в Мшаге'),
    ('Ясенец', 'Ясенца', 'в Ясенце'), ('Холмец', 'Холмца', 'в Холмце'), ('Сосновка', 'Сосновки', 'в Сосновке'),
    ('Боровичи', 'Боровичей', 'в Боровичах'), ('Перевоз', 'Перевоза', 'в Перевозе'), ('Лукино', 'Лукина', 'в Лукине'),
    ('Займище', 'Займища', 'в Займище'), ('Погорелец', 'Погорельца', 'в Погорельце'), ('Волочок', 'Волочка', 'в Волочке'),
]


class PersonName(str):
    """Имя человека, что помнит его примету."""

    def __new__(cls, name, trait):
        self = super().__new__(cls, name)
        self.trait = trait
        return self


class Traits(dict):
    """Приметы людей для летописи: у каждого — своя, по его имени-объекту."""

    def get(self, name, default=None):
        return getattr(name, 'trait', default)


class PricedSeason(Season):
    """Запоминает цены в часы выпусков; имя каждого человека помнит его примету."""

    def __init__(self, *args):
        self.prices = {}
        super().__init__(*args)

    def add_person(self, b, hp=100):
        name = PersonName(super().add_person(b, hp), b.traits[b.names[-1]])
        b.names[-1] = name
        return name

    def step(self):
        if (21 * 60 + self.tick * 10) % 1440 in (h * 60 for h in letopis.RELEASES):
            w = self.world
            self.prices[self.tick] = {v: w.price(v) for v in w.villages}
        super().step()


def play(seed):
    g = play_season(seed, PricedSeason)
    g.world.roads = OrderedSet(builtins.sorted(g.world.roads))
    return g


class KnownCapital(dict):
    """С какого тика дружина знает, где столица, — к часу выпуска."""

    def __init__(self, chronicle):
        super().__init__()
        self.chronicle = chronicle
        g = chronicle.g
        self.ticks = {b.id: [t for t, typ, d in chronicle.byband[b.id] if d.get('band') == b.id
                             and ((typ == 'enter' and d['new_c']) or typ == 'found')] for b in g.bands}

    def __getitem__(self, band):
        now = self.chronicle.now
        ann = self.chronicle.ann_t
        ts = [t for t in self.ticks[band] if t < now] + ([ann] if ann is not None and ann <= now else [])
        return min(ts) if ts else None


class Chronicle(letopis.Chronicle):
    def __init__(self, g, seed):
        super().__init__(g, seed)
        self.cap_known = KnownCapital(self)
        self.r = random.Random(seed)
        self.vill = {v: VILLAGES[i % len(VILLAGES)] for i, v in enumerate(self.w.villages)}
        self.dk = {c: letopis.DK_BY_KIND[self.w.dkind[c]] for c in self.w.danger}
        for b in g.bands:
            b.traits = Traits()
        self.now = 0

    def report(self, b, t0, t1):
        self.now = t1
        return super().report(b, t0, t1)

    def known_map(self, b, t):
        return {c: v for c, v in super().known_map(b, t).items() if b.seen_at[c] < self.now}

    def known_danger(self, b, t):
        return {c for c in super().known_danger(b, min(t, self.now - 1))}

    def depleted(self, b, t):
        return super().depleted(b, min(t, self.now - 1))

    def situation(self, b, t0, t1, ppl, evening=False):
        events = self.g.events
        self.g.events = events[:self._ev_lo(t1)]
        try:
            return super().situation(b, t0, t1, ppl, evening)
        finally:
            self.g.events = events

    def plan_summary(self, b, nk, t1):
        return super().plan_summary(b, nk, t1).replace('Наказ за день: .', 'Наказ за день: шагов не было.', 1)

    def sketch(self, b, t, pos, R=4):
        sk = super().sketch(b, t, pos, R)
        sk['legend'] = sk['legend'].replace('⛺ зимовье · ', '')
        return sk

    def edition(self, t0, t1, hour):
        self.now = t1
        prices = self.g.prices[t1]
        self.w.price = prices.__getitem__
        return super().edition(t0, t1, hour)


def dump(seed):
    g = play(seed)
    public, private = Chronicle(g, seed=(WORLD_SEED + seed) * 7 + 2).build()
    reports = {(r['t'], b): r for b, rs in private.items() for r in rs}
    out = []
    for edition in public:
        t = edition['t']
        out.append(json.dumps(['выпуск', t, edition], ensure_ascii=False, sort_keys=True, separators=(',', ':')))
        for b in range(len(g.bands)):
            if (t, b) in reports:
                out.append(json.dumps(['донесение', t, b, reports[(t, b)]], ensure_ascii=False, sort_keys=True, separators=(',', ':')))
    return '\n'.join(out) + '\n'


if __name__ == '__main__':
    main(dump)

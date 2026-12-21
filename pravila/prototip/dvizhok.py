"""
«Пока ты спал» — движок, версия 2: полный набор команд.

Наказ = до 7 правил «если (до 2 условий) → действие[:параметр]» + настройки:
  ход (обычный / скрытный / быстрый), свои (ватаги-союзники), запас серебра, метки А/Б/В.
Правила проверяются сверху вниз; срабатывает первое, чьё действие возможно сейчас.
"""
import heapq
import math
import random
from dataclasses import dataclass, field

P = dict(
    W=26, H=26, TICKS_PER_DAY=144, DAYS=14,
    COST={'F': 9, 'W': 15, 'S': 30, 'V': 9, 'R': 6, 'C': 9},
    DANGER_SHARE=0.10, N_VILLAGES=12, N_ROADS=3, ROAD_LEN=(3, 6),
    CAPITAL_MIN_EDGE=3, CAPITAL_MIN_START=10, START_MIN_DIST=8,
    START_PEOPLE=3, START_SILVER=45, MAX_PEOPLE=8, CAP_PER_PERSON=10,
    HUNT_RATE=0.5, FOREST_STOCK=30,
    BEAST_CHANCE=0.03, BEAST_FURS=2.0, BEAST_INJURY=0.5, BEAST_DMG=(20, 50),  # крупный зверь попадается на промысле
    FUR_PRICE=4, PRICE_FLOOR=0.4, PRICE_SAT=120,
    UPKEEP=5, HIRE_COST=50, HIRE_PER_VILLAGE_DAY=3, HIRE_ESCALATE=True, MYT_SHARE=0,  # 15% с чужих продаж убраны: давали ~3 серебра за сезон
    MYT_GLORY=10, MYT_R=2, MYT_NPC=0.65, MYT_NPC_GLORY=0.1, SIEGE_STORM=0.75, SORTIE_EDGE=1.2, SORTIE_ANY_HEALTH=True, SIEGE_COLD_NO_HEAL=True,
    SIEGE_DUG=1.25,   # осаждающие стоят за тыном: на вылазке их сила ×1,25
    SIEGE_DUG_TICKS=6,  # тын ставят не сразу: только простояв под стенами столько тиков
    HOLD_HIRE=True,   # держатель нанимает в столице: один человек в сутки, без осады
    CAP_HIRE_MAX=4,   # ...пока в дружине меньше 4 человек
    ROAD_K=1,         # засаде или заставе на дороге у столицы — одна доля славы (за перехваченные обозы)
    ROAD_TAX_K=2,     # ...и две доли дани: ей достаётся перехваченное
    BLOCKADE_NO_GLORY=True,   # в блокаде держатель не получает славы столицы: город в голоде
    BLOCKADE_ROADS=2, # блокада: заставы или засады хотя бы на двух дорогах к столице (если дорог меньше — на всех)
    SIEGE_K=2,        # осаждающему — такая же доля славы, как держателю
   
    HEAL_RATE=20, HEAL_COST=1, NATURAL_HEAL=0.3, LAGER_HEAL=1.5,
    DANGER_DMG=(40, 80), DANGER_SPLASH=(5, 15),
    BATTLE_POWER=4.0, WIN_DMG=(10, 25), LOSE_DMG=(40, 75), DMG_BY_STRENGTH=False,
    LOOT_FURS=0.5, LOOT_SILVER=0.3,
    CAPITAL_DEFENSE=1.1, CAPITAL_TAX=0.5,
    FLEE_CHANCE=(0.7, 0.4),
    MAX_RULES=7, WIPES_TO_OUT=2, RESPAWN_PEOPLE=2,
    # ход
    STEALTH_COST=1.15, STEALTH_NOTICE=0.5, STEALTH_FLEE=0.15,
    FAST_COST=0.75, FAST_FATIGUE=3.0,
    # встречи
    AMBUSH_BONUS=1.3, AMBUSH_LOOT_FURS=0.75, AMBUSH_LOOT_SILVER=0.5, TRACK_MEMORY=36,
    TOLL_FURS=0.4, TOLL_SILVER=0.2, TOLL_MIN=5,          # мзда
    DUTY_FURS=0.2, DUTY_SILVER=0.1,                       # пошлина
    BUYOFF_FURS=0.5, BUYOFF_SILVER=0.3, BUYOFF_ACCEPT=0.5,
    # зимовье
    CAMP_COST=60, CAMP_BUILD=18, CAMP_HEAL=8, CAMP_SAFE_CARRY=30, CAMP_DEFENSE=1.25, RAZE_TAKE=0.3,
    # столица
    WALL_COST=40, WALL_WORK=18, WALL_STEP=0.25, WALL_MAX=1, SIEGE_RATIO=0.5, SIEGE_HUNGER=0.5, SIEGE_POINTS=0.5,
    RESERVE_DAYS={'малый': 1, 'средний': 2, 'большой': 4},
    # наказ из частей
    MAX_CLAUSES=5, ASK_COST=10, TRICKS=3, HINT_TICKS=(66 + 144 * 3, 66 + 144 * 6), HINT_NOISE=3, ASK_NOISE=2,
    NRAV_FLEE={'осторожный': 1.1, 'хищный': 1.5}, NRAV_PREY=0.75, HUNGRY_LEAVE=50,
    ROAD_GAP=0.3, SELF_HEAL=40, PLAN_STEPS=3, CAP_SEE=2,
    CAP_HIRE=True, SIEGE_SAP=72, SIEGE_COLD=0.5, POINTS_RAMP=4, MEET_R=1, SIEGE_SHARE=True, MARKETS=4, VILLAGE_PRICE=0.5, DUTY_RATIO=1.2, AMBUSH_R=2, GLORY_TAKE=0.15, GLORY_TAKE_AMBUSH=0.25, FURY=1.15, INTERCEPT=0.25, STORM_MIN=0.9, VICTORY_GLORY=60, FIND_GLORY=600, ROAD_SHARE=True,
)

N4 = [(1, 0), (-1, 0), (0, 1), (0, -1)]
N8 = N4 + [(1, 1), (1, -1), (-1, 1), (-1, -1)]
DIRS = {'север': (0, -1), 'юг': (0, 1), 'запад': (-1, 0), 'восток': (1, 0),
        'северо-восток': (0.7, -0.7), 'северо-запад': (-0.7, -0.7), 'юго-восток': (0.7, 0.7), 'юго-запад': (-0.7, 0.7)}
SIDE8 = ['восток', 'юго-восток', 'юг', 'юго-запад', 'запад', 'северо-запад', 'север', 'северо-восток']


def side8(a, b):
    """Сторона света от a к b: одна из восьми (север сверху)."""
    ang = math.atan2(b[1] - a[1], b[0] - a[0])
    return SIDE8[int(round(ang / (math.pi / 4))) % 8]


def far_band(d):
    """Даль словами стариков — по клеткам напрямик."""
    return 'меньше дня' if d <= 5 else ('около дня' if d <= 9 else ('полтора дня' if d <= 13 else 'два дня и больше'))


def inb(x, y):
    return 0 <= x < P['W'] and 0 <= y < P['H']


def nbrs(c, dirs=N8):
    x, y = c
    for dx, dy in dirs:
        if inb(x + dx, y + dy):
            yield (x + dx, y + dy)


# Гиблые места: (удар по одному, по остальным, доля мехов, что пропала, сколько тиков выбираться)
DANGER_FX = {
    'медведь': ((60, 110), (0, 6), 0.0, 0),        # одного подмял — может и задрать
    'волки':   ((30, 60), (8, 18), 0.0, 0),         # порвали всех понемногу
    'засека':  ((20, 45), (5, 15), 0.0, 18),        # три часа продирались через бурелом
    'овраг':   ((40, 80), (5, 10), 0.0, 12),        # провалились, два часа вытаскивали
    'трясина': ((50, 100), (5, 10), 0.5, 6),        # утопили сани с половиной мехов, одного еле вытащили
    'полынья': ((50, 100), (5, 10), 0.5, 6),
}


def cheb(a, b):
    return max(abs(a[0] - b[0]), abs(a[1] - b[1]))


def manh(a, b):
    return abs(a[0] - b[0]) + abs(a[1] - b[1])


# ================================================================ мир
class World:
    def __init__(self, rng, n_bands):
        self.rng = rng
        for _ in range(300):
            if self._generate(n_bands):
                return
        raise RuntimeError('карта не сгенерировалась')

    def _blob(self, t, seeds, size):
        W, H, r = P['W'], P['H'], self.rng
        for _ in range(seeds):
            cells = [(r.randrange(W), r.randrange(H))]
            for _ in range(size):
                x, y = r.choice(cells)
                dx, dy = r.choice(N4)
                if inb(x + dx, y + dy):
                    cells.append((x + dx, y + dy))
            for (x, y) in cells:
                self.t[y][x] = t

    def _generate(self, n_bands):
        W, H, r = P['W'], P['H'], self.rng
        k = W * H / 324
        self.t = [['F'] * W for _ in range(H)]
        self._blob('W', int(12 * k), 14)
        self._blob('S', int(3 * k), 6)
        for _ in range(int(4 * k)):
            x, y = r.randrange(W), r.randrange(H)
            dx, dy = r.choice(N8)
            for _ in range(r.randint(3, 6)):
                if inb(x, y):
                    self.t[y][x] = 'M'
                x += dx + r.choice([-1, 0, 0, 1]) * (dx == 0)
                y += dy + r.choice([-1, 0, 0, 1]) * (dy == 0)
        self.starts = []
        for _ in range(5000):
            if len(self.starts) == n_bands:
                break
            c = (r.randrange(W), r.randrange(H))
            if all(manh(c, s) >= P['START_MIN_DIST'] for s in self.starts):
                self.starts.append(c)
        if len(self.starts) < n_bands:
            return False
        for (x, y) in self.starts:
            self.t[y][x] = 'F'
        m = P['CAPITAL_MIN_EDGE']
        for _ in range(5000):
            c = (r.randrange(m, W - m), r.randrange(m, H - m))
            if self.t[c[1]][c[0]] != 'M' and all(manh(c, s) >= P['CAPITAL_MIN_START'] for s in self.starts):
                break
        else:
            return False
        self.capital = c
        self.t[c[1]][c[0]] = 'C'
        self.villages = []
        tries = 0
        while len(self.villages) < P['N_VILLAGES'] and tries < 2000:
            tries += 1
            v = (r.randrange(W), r.randrange(H))
            if self.t[v[1]][v[0]] in 'MC' or v in self.starts:
                continue
            if any(cheb(v, u) < 4 for u in self.villages) or cheb(v, c) < 3:
                continue
            self.villages.append(v)
            self.t[v[1]][v[0]] = 'V'
        # торговые сёла: скупщики сидят не везде, а в нескольких сёлах, разнесённых по карте
        k = P.get('MARKETS') or len(self.villages)
        mk = []
        for v in sorted(self.villages, key=lambda _: r.random()):
            if len(mk) >= k:
                break
            if all(manh(v, u) >= 7 for u in mk):
                mk.append(v)
        for v in self.villages:
            if len(mk) >= k:
                break
            if v not in mk:
                mk.append(v)
        self.markets = set(mk)
        # старые мощёные дороги: от нескольких деревень к столице; местами заросли — там идут по верстовым столбам
        self.roads, self.road_routes, self.road_next, self.road_from = set(), [], {}, []
        far = [v for v in self.villages if manh(v, c) >= 6]
        r.shuffle(far)
        used_sides = set()
        for v in far:
            if len(self.road_routes) >= P['N_ROADS']:
                break
            sd = side8(c, v)
            if sd in used_sides:
                continue
            used_sides.add(sd)
            x, y = v
            route = []
            while (x, y) != c:
                dx, dy = c[0] - x, c[1] - y
                if dx and (not dy or r.random() < abs(dx) / (abs(dx) + abs(dy))):
                    x += 1 if dx > 0 else -1
                else:
                    y += 1 if dy > 0 else -1
                route.append((x, y))
            route = route[:-1]                      # последняя клетка — сама столица
            prev = v
            for cell in route:
                self.road_next[prev] = cell
                prev = cell
            if route:
                self.road_next[route[-1]] = c
            for cell in route:
                xx, yy = cell
                if self.t[yy][xx] in 'VCM':
                    continue
                if r.random() >= P['ROAD_GAP']:
                    self.t[yy][xx] = 'R'
                    self.roads.add(cell)
            self.road_routes.append(route)
            self.road_from.append(v)
        cand = [(x, y) for y in range(H) for x in range(W)
                if self.t[y][x] in 'FWS' and all(cheb((x, y), s) > 1 for s in self.starts)]
        r.shuffle(cand)
        self.danger = set(cand[:int(P['DANGER_SHARE'] * W * H)])
        kinds = {'W': ['волки', 'медведь', 'засека'], 'F': ['волки', 'овраг'], 'S': ['трясина', 'полынья']}
        self.dkind = {d: r.choice(kinds.get(self.t[d[1]][d[0]], ['волки'])) for d in sorted(self.danger)}
        for s in self.starts:
            if not self._reachable(s, c):
                return False
        self.stock = {(x, y): P['FOREST_STOCK'] for y in range(H) for x in range(W) if self.t[y][x] == 'W'}
        self.sold_today = {v: 0 for v in self.villages}
        self.hired_today = {v: 0 for v in self.villages}
        self.owner = None
        self.walls = 0
        self.cap_hired_today = 0
        self.found_tick = None
        self.found_by = None
        self.camps = {}          # клетка -> id ватаги-хозяина
        self.camp_hired = {}     # клетка -> нанято сегодня
        self.besieged = False
        return True

    def _reachable(self, a, b):
        seen, st = {a}, [a]
        while st:
            u = st.pop()
            if u == b:
                return True
            for v in nbrs(u, N4):
                if v not in seen and self.terr(v) != 'M':
                    seen.add(v); st.append(v)
        return False

    def terr(self, c):
        return self.t[c[1]][c[0]]

    def oldtimers(self, v):
        """Что говорят старики в деревне v о столице: сторона и даль. Всегда одно и то же — без случайности."""
        return side8(v, self.capital), far_band(manh(v, self.capital))

    def price(self, v):
        base = P['FUR_PRICE'] * (1 if v in getattr(self, 'markets', ()) else P.get('VILLAGE_PRICE', 1))
        return base * max(P['PRICE_FLOOR'], 1 - self.sold_today[v] / P['PRICE_SAT'])


# ================================================================ ватага
@dataclass
class Band:
    id: int
    name: str
    arch: str
    start: tuple
    pos: tuple
    people: list = field(default_factory=list)
    names: list = field(default_factory=list)
    seen_at: dict = field(default_factory=dict)
    rule_log: list = field(default_factory=list)
    rules_hist: list = field(default_factory=list)
    traits: dict = field(default_factory=dict)
    furs: float = 0
    silver: float = 0
    prev: tuple = None
    path: list = field(default_factory=list)
    transit_left: int = 0
    step_mult: float = 1.0
    visited: set = field(default_factory=set)
    seen: dict = field(default_factory=dict)
    signs: dict = field(default_factory=dict)
    known_danger: set = field(default_factory=set)
    depleted: set = field(default_factory=set)
    price_seen: dict = field(default_factory=dict)   # деревня -> (тик, цена)
    capital_known: bool = False
    points: int = 0
    rules: list = field(default_factory=list)
    # настройки наказа
    gait: str = 'обычный'            # обычный / скрытный / быстрый
    allies: set = field(default_factory=set)
    reserve: str = 'малый'
    marks: dict = field(default_factory=dict)       # 'А' -> клетка
    # состояние
    activity: str = 'стоит'
    busy: str = None
    work_left: int = 0
    hidden: bool = False            # в засаде
    camp: tuple = None
    cap_seen: tuple = None
    attacked_at: int = -999
    paid_to: dict = field(default_factory=dict)
    nrav: str = None                 # мирный / осторожный / гордый / хищный / лютый
    beaten_by: dict = field(default_factory=dict)   # кто нас побил -> когда
    glory_src: dict = field(default_factory=dict)   # откуда слава
    plan: list = None               # план на сутки: до трёх шагов
    step_i: int = 0
    plan_t0: int = 0
    anchor: tuple = None
    lore: set = field(default_factory=set)          # в каких деревнях знаем слова стариков
    step_hired: int = 0
    hint: tuple = None               # (клетка-догадка о столице, тик)
    asked: set = field(default_factory=set)
    tricks: int = 3
    sell_mode: str = None
    delo: str = None
    rule_src: list = field(default_factory=list)
    out: bool = False
    respawn: bool = False
    unpaid: int = 0
    grace: bool = False
    # статистика
    deaths: int = 0
    deserted: int = 0
    wiped: int = 0
    acts: dict = field(default_factory=dict)

    @property
    def n(self):
        return len(self.people)

    def strength(self):
        return sum(self.people) / 100.0

    def avg_hp(self):
        return sum(self.people) / max(1, self.n)

    def cap(self):
        return self.n * P['CAP_PER_PERSON']

    def reserve_silver(self):
        return P['RESERVE_DAYS'][self.reserve] * self.n * P['UPKEEP']

    def spare(self):
        return self.silver - self.reserve_silver()


def split(s):
    """'напасть:ватагу 3' -> ('напасть', 'ватагу 3')"""
    if ':' in s:
        a, p = s.split(':', 1)
        return a, p
    return s, None


# ================================================================ игра
class Game:
    def __init__(self, seed, archetypes, allies=None, record=False, trace=False):
        self.rng = random.Random(seed)
        self.world = World(self.rng, len(archetypes))
        self.tick = 0
        self.events = []
        self.announce_at = None
        self.bands = []
        for i, arch in enumerate(archetypes):
            s = self.world.starts[i]
            b = Band(id=i, name=NAMES[i], arch=arch, start=s, pos=s,
                     people=[100] * P['START_PEOPLE'], silver=P['START_SILVER'])
            self.bands.append(b)
        self.used_names = set()
        self.trace = trace
        self.actlog = {}
        for b in self.bands:
            b.people = []
            for _ in range(P['START_PEOPLE']):
                self.add_person(b)
            self.reveal(b, b.pos)
        if allies:
            for a, c in allies:
                self.bands[a].allies.add(c)
                self.bands[c].allies.add(a)
        self.arrived = set()
        self.vis = {}
        for b in self.bands:
            self.apply_policy(b)

    def add_person(self, b, hp=100):
        free = [x for x in PEOPLE if x not in self.used_names] or PEOPLE
        nm = self.rng.choice(free)
        self.used_names.add(nm)
        b.people.append(hp)
        b.names.append(nm)
        b.traits[nm] = self.rng.choice(TRAITS)
        return nm

    def cull(self, b):
        """Убрать погибших (здоровье ≤ 0); вернуть их имена."""
        dead = [nm for h, nm in zip(b.people, b.names) if h <= 0]
        keep = [(h, nm) for h, nm in zip(b.people, b.names) if h > 0]
        b.people = [h for h, _ in keep]
        b.names = [nm for _, nm in keep]
        b.deaths += len(dead)
        return dead

    def compile_nakaz(self, b, nk):
        """Наказ из частей -> список правил движка. Порядок: оговорки, нрав, дело."""
        delo, par = nk['дело'], nk.get('к')
        b.delo = delo
        b.nrav = nk.get('нрав', 'осторожный')
        b.sell_mode = 'выгодно' if nk.get('сбыт') == 'выгодный' else None
        side = nk.get('сторона')
        D = {
            'промысел': [([], 'охотиться на зверя' if nk.get('зверь') == 'крупный' else 'промышлять')],
            'разведка': [([], f'разведать {nk.get("как", "осторожно")}' + (f':{side}' if side else '')), ([], 'промышлять')],
            'поход': [([], f'идти к:{par}'), ([], 'встать лагерем'), ([], 'ждать')],
            'засада': [([], f'засада:у метки {par or "А"}')],
            'застава': [([], f'брать пошлину:у метки {par or "А"}')],
            'зимовье': [([], 'поставить зимовье'), ([], 'промышлять')],
            'отдых': [([], 'встать лагерем'), ([], 'ждать')],
            'взять столицу': [([], 'идти к столице'), ([], 'разведать смело:к слухам'), ([], 'промышлять')],
            'осада': [([], 'осадить'), ([], 'идти к столице'), ([], 'промышлять')],
            'держать столицу': [(['столица в осаде', '!изранены'], 'вылазка'), (['изранены'], 'лечиться'),
                                (['богаты', 'ватага в силе'], 'укреплять стены'),
                                ([], 'держаться'), ([], 'идти к столице'), ([], 'промышлять')],
        }[delo]
        cl = [(list(c), a) for c, a in nk.get('оговорки', [])][:P['MAX_CLAUSES']]
        rules = cl + [([], 'нрав')] + D
        src = [f'оговорка {i + 1}' for i in range(len(cl))] + ['нрав'] + ['дело'] * len(D)
        return rules, src

    # ------------------------------------------------ простой наказ: дело + нрав, рутина — сама
    NRAV3 = {'тихо': ('осторожный', 'скрытный'), 'твёрдо': ('гордый', 'обычный'), 'лихо': ('хищный', 'обычный')}
    def sense(self, nk):
        """Вынужденные ходы, которые воевода делает сам: раненых — лечить, полные мешки — продать,
        пустую казну — пополнить. Наём — только если князь велел «набирать людей»."""
        sell = 'торговать:выгодно'
        r = [(['изранены'], 'лечиться'), (['казна на исходе', '!мешки пусты'], 'торговать'),
             (['казна на исходе'], 'промышлять'), (['мешки полны'], sell)]
        if nk.get('казна', 'копить') == 'набирать':
            r.append((['богаты'], 'нанять'))
        return r

    def resolve_spot(self, b, where):
        """Место словами -> клетка: «у торга», «на дороге к столице», «здесь»."""
        w = self.world
        bad = b.known_danger
        if where == 'на дороге к столице' and b.capital_known:
            roads = [c for c, t in b.seen.items() if t == 'R' and 2 <= manh(c, w.capital) <= P.get('ROAD_R', 4) and c not in bad]
            if roads:
                return min(roads, key=lambda c: manh(c, b.pos))
        if where in ('у торга', 'на дороге к столице'):
            mk = [v for v, t in b.seen.items() if t == 'V' and v in w.markets] or [v for v, t in b.seen.items() if t == 'V']
            for v in sorted(mk, key=lambda v: (-getattr(w, 'sold_yday', {}).get(v, 0), manh(v, b.pos))):
                for u in nbrs(v, N4):
                    if b.seen.get(u) in ('F', 'W', 'R') and u not in bad:
                        return u
        if w.terr(b.pos) not in 'VC':
            return b.pos
        for u in nbrs(b.pos, N4):
            if b.seen.get(u) in ('F', 'W', 'R') and u not in bad:
                return u
        return None

    def compile_simple(self, b, nk):
        delo, par = nk['дело'], nk.get('к')
        b.nrav, b.gait = self.NRAV3[nk.get('нрав', 'тихо')]
        b.delo, b.reserve = delo, 'средний'
        b.sell_mode = 'выгодно'
        quiet = nk.get('нрав', 'тихо') == 'тихо'
        holding = self.world.owner == b.id and b.pos == self.world.capital
        if delo == 'столица' and holding:
            D = [(['столица в осаде', '!изранены'], 'вылазка'), (['изранены'], 'лечиться'),
                 (['богаты', 'ватага в силе'], 'укреплять стены'), ([], 'держаться')]
            return D, ['дело'] * len(D)
        if delo == 'промысел':
            D = [([], 'охотиться на зверя' if par == 'крупный зверь' else 'промышлять')]
        elif delo == 'разведка':
            how = 'осторожно' if quiet else 'смело'
            D = []
            if par == 'к слухам':
                D.append((['здесь деревня', '!столица известна'], 'расспросить'))
            D += [([], f'разведать {how}' + (f':{par}' if par else '')), ([], 'промышлять')]
        elif delo == 'засада':
            spot = self.resolve_spot(b, par or 'у торга')
            if spot is None:
                D = [([], 'промышлять')]
            else:
                b.marks['А'] = spot
                D = [([], 'брать пошлину:у метки А' if quiet else 'засада:у метки А')]
        elif delo == 'столица' and par == 'осадить':
            D = [(['мы сильнее хозяина'], 'штурмовать'), ([], 'осадить'), ([], 'идти к столице'),
                 ([], 'разведать смело:к слухам'), ([], 'промышлять')]
        elif delo == 'столица':
            D = [([], 'идти к столице'), (['ватага в силе'], 'осадить'), ([], 'разведать смело:к слухам'), ([], 'промышлять')]
        else:   # отдых
            D = [([], 'лечиться'), ([], 'нанять'), ([], 'встать лагерем'), ([], 'ждать')]
        D = D + [([], 'разведать осторожно'), ([], 'встать лагерем')]     # делу нечего делать — ищем новое
        sense = [r for r in self.sense(nk) if not (delo == 'отдых' and r[1] in ('лечиться', 'нанять'))]
        rules = sense + [([], 'нрав')] + D
        return rules, ['сам'] * len(sense) + ['нрав'] + ['дело'] * len(D)

    def apply_policy(self, b):
        res = POLICIES[b.arch](self, b)
        if 'план' in res:
            b.plan = list(res['план'])[:P['PLAN_STEPS']]
            b.nrav, b.gait = self.NRAV3[res.get('нрав', 'тихо')]
            b.step_i, b.plan_t0, b.anchor, b.step_hired = 0, self.tick, b.pos, 0
            if b.busy != 'укреплять стены':          # начатый венец новый наказ не прерывает
                b.busy, b.work_left = None, 0
            b.sell_mode = 'выгодно'
            b.rules = []
            b.nakaz = res
            b.nakaz_hist = getattr(b, 'nakaz_hist', []) + [(self.tick, dict(res))]
            return
        if 'дело' in res and res.get('нрав') in self.NRAV3:
            b.rules, b.rule_src = self.compile_simple(b, res)
            b.rules_hist.append((self.tick, list(b.rules)))
            b.src_hist = getattr(b, 'src_hist', []) + [(self.tick, list(b.rule_src))]
            b.nakaz_hist = getattr(b, 'nakaz_hist', []) + [(self.tick, dict(res))]
            b.nakaz = res
            return
        if 'дело' in res:
            b.rules, b.rule_src = self.compile_nakaz(b, res)
            b.rules_hist.append((self.tick, list(b.rules)))
            if not hasattr(b, 'src_hist'):
                b.src_hist = []
            b.src_hist.append((self.tick, list(b.rule_src)))
            if not hasattr(b, 'nakaz_hist'):
                b.nakaz_hist = []
            b.nakaz_hist.append((self.tick, dict(res)))
            b.gait = res.get('ход', 'обычный')
            b.reserve = res.get('запас', 'малый')
            b.marks.update(res.get('метки', {}))
            b.nakaz = res
            return
        b.rules = res['rules'][:P['MAX_RULES']]
        b.rules_hist.append((self.tick, list(b.rules)))
        b.gait = res.get('gait', 'обычный')
        b.reserve = res.get('reserve', 'малый')
        b.marks.update(res.get('marks', {}))

    # ---------------------------------------------------------- знание
    def visible_smoke(self, b, c):
        for o in self.bands:
            if o is b or not o.n or o.hidden or o.gait == 'скрытный':
                continue
            if cheb(o.pos, c) <= 1:
                return True
        return False

    def reveal(self, b, c):
        w = self.world
        b.visited.add(c)
        b.seen[c] = w.terr(c)
        b.seen_at.setdefault(c, self.tick)
        for v in nbrs(c):
            t = w.terr(v)
            if t == 'C' and manh(v, c) > 1:
                t = 'F'
            if v not in b.seen or b.seen[v] == 'F':
                if v not in b.seen or t != 'F':
                    b.seen_at[v] = self.tick if v not in b.seen_at or t == 'C' else b.seen_at[v]
                b.seen[v] = t
            if t == 'C':
                b.capital_known = True
        b.signs[c] = dict(
            wolves=any(v in w.danger for v in nbrs(c)),
            stones=any(w.terr(v) == 'R' for v in nbrs(c)) or w.terr(c) == 'R',
            smoke=self.visible_smoke(b, c))
        if w.terr(c) == 'C' or cheb(c, w.capital) <= P.get('CAP_SEE', 1):
            b.capital_known = True                  # башни столицы видно издалека
            b.seen[w.capital] = 'C'
            b.seen_at.setdefault(w.capital, self.tick)
        if w.terr(c) == 'V':
            b.price_seen[c] = (self.tick, w.price(c))

    def safe_cells(self, b):
        safe = set(b.visited)
        for c in b.visited:
            if not b.signs[c]['wolves']:
                safe.update(nbrs(c))
        return safe

    def risk(self, b, u, safe):
        if u in safe:
            return 0.0
        if u in b.known_danger:
            return 1.0
        best = None
        for v in nbrs(u):
            if v in b.visited and b.signs[v]['wolves']:
                cand = [z for z in nbrs(v) if z not in safe and z not in b.known_danger and b.seen.get(z) != 'M']
                explained = any(z in b.known_danger for z in nbrs(v))
                r = (1.0 / max(1, len(cand))) * (0.5 if explained else 1.0)
                best = r if best is None else max(best, r)
        return 0.12 if best is None else best

    def path_to(self, b, goal, allow_unknown=False, risk_w=0.0, avoid=None):
        start = b.pos
        dist = {start: 0}
        prev = {}
        pq = [(0, start)]
        safe = self.safe_cells(b) if risk_w else None
        while pq:
            d, u = heapq.heappop(pq)
            if d > dist[u]:
                continue
            if u != start and goal(u):
                path = [u]
                while prev[path[-1]] != start:
                    path.append(prev[path[-1]])
                return list(reversed(path)), d
            for v in nbrs(u, N4):
                t = b.seen.get(v)
                if t == 'M' or v in b.known_danger:
                    continue
                if t is None:
                    if not allow_unknown and not goal(v):
                        continue
                    cost = 12
                else:
                    cost = P['COST'][t]
                if risk_w:
                    cost += risk_w * self.risk(b, v, safe) * 20
                if avoid and v in avoid:
                    cost += 30
                nd = d + cost
                if nd < dist.get(v, 1e9):
                    dist[v] = nd
                    prev[v] = u
                    heapq.heappush(pq, (nd, v))
        return None, None

    # ---------------------------------------------------------- видимость
    def compute_visibility(self):
        """vis[b.id] = список ватаг в той же клетке, которых b видит."""
        self.vis = {}
        act = [o for o in self.bands if o.n and o.transit_left == 0]
        R = P.get('MEET_R', 0)
        groups = []
        for b in act:
            groups.append((b, [o for o in act if cheb(o.pos, b.pos) <= R and (R == 0 or self.world.terr(o.pos) != 'C'
                                                                              or o.pos == b.pos)]))
        for b, lst in groups:
            if True:
                seen = []
                for o in lst:
                    if o is b:
                        continue
                    if o.pos != b.pos and self.world.terr(b.pos) == 'C':
                        continue          # из-за стен столицы соседей не видно
                    if o.hidden:
                        continue          # засаду не видно, пока она не ударит
                    if o.gait == 'скрытный' and o.id in self.arrived and self.rng.random() > P['STEALTH_NOTICE']:
                        continue          # скрытный прошёл незамеченным
                    seen.append(o)
                self.vis[b.id] = seen

    def others(self, b):
        return self.vis.get(b.id, [])

    def foes(self, b):
        return [o for o in self.others(b) if o.id not in b.allies]

    def fresh_wound(self, b, o):
        """Сутки после поражения на обидчика сами не лезут — только по прямому приказу."""
        return self.tick - b.beaten_by.get(o.id, -10 ** 9) < P['TICKS_PER_DAY']

    def hour(self):
        return (21 + self.tick * 10 / 60) % 24

    def day(self):
        return (21 * 60 + self.tick * 10) // 1440 + 1

    # ---------------------------------------------------------- условия
    def cond(self, b, c):
        neg = c.startswith('!')
        if neg:
            c = c[1:]
        name, par = split(c)
        v = self._cond(b, name, par)
        return (not v) if neg else v

    def _cond(self, b, name, par):
        w = self.world
        foes = self.foes(b)
        if name == 'изранены': return b.avg_hp() < 50
        if name == 'потрёпаны': return b.avg_hp() < 75
        if name == 'здоровы': return b.avg_hp() >= 90
        if name == 'ватага мала': return b.n <= 2
        if name == 'ватага в силе': return b.n >= 4
        if name == 'ватага большая': return b.n >= 6
        if name == 'мешки пусты': return b.furs < 0.1 * b.cap()
        if name == 'мешки полны': return b.furs >= 0.9 * b.cap()
        if name == 'казна на исходе': return b.silver < b.n * P['UPKEEP'] * 1.5
        if name == 'богаты': return b.spare() >= P['HIRE_COST']
        if name == 'рядом чужие': return bool(foes)
        if name == 'чужие сильнее': return any(o.strength() > b.strength() for o in foes)
        if name == 'чужие слабее': return any(o.strength() < b.strength() for o in foes)
        if name == 'чужих больше нас': return any(o.n > b.n for o in foes)
        if name == 'рядом свои': return any(o.id in b.allies for o in self.others(b))
        if name == 'рядом ватага': return any(o.name == par for o in self.others(b))
        if name == 'нас недавно били': return self.tick - b.attacked_at <= 18
        if name == 'дым рядом':
            return any(cheb(o.pos, b.pos) == 1 for o in self.bands
                       if o is not b and o.n and not o.hidden and o.gait != 'скрытный')
        if name == 'волчьи приметы': return b.signs.get(b.pos, {}).get('wolves', False)
        if name == 'здесь лес': return w.terr(b.pos) == 'W'
        if name == 'здесь деревня': return w.terr(b.pos) == 'V'
        if name == 'здесь торг': return b.pos in getattr(w, 'markets', ())
        if name == 'здесь дорога': return w.terr(b.pos) == 'R'
        if name == 'здесь наше зимовье': return b.camp == b.pos
        if name == 'здесь чужое зимовье': return w.camps.get(b.pos) not in (None, b.id)
        if name == 'зимовье есть': return b.camp is not None
        if name == 'лес истощён': return w.terr(b.pos) == 'W' and w.stock.get(b.pos, 0) <= 0
        if name == 'ночь':
            h = self.hour(); return h >= 21 or h < 6
        if name == 'после дня': return self.day() > int(par)
        if name == 'дорога известна': return any(t == 'R' for t in b.seen.values())
        if name == 'столица известна': return b.capital_known
        if name == 'столица наша': return w.owner == b.id
        if name == 'столица чужая': return w.owner is not None and w.owner != b.id
        if name == 'столица пуста': return b.capital_known and w.owner is None
        if name == 'столица в осаде': return w.besieged
        if name == 'мы сильнее хозяина':
            return b.cap_seen is not None and b.strength() >= 0.9 * b.cap_seen[1]
        raise KeyError(name)

    # ---------------------------------------------------------- действия
    # План: dict(kind=..., ...). kind: move | stay | attack | demand | pay | flee | raze
    def plan_move(self, path, label, **kw):
        return dict(kind='move', path=path, label=label, **kw) if path else None

    def to_village(self, b, label, pred=None):
        path, _ = self.path_to(b, lambda u: b.seen.get(u) == 'V' and (pred is None or pred(u)))
        return self.plan_move(path, label)

    ALIAS = {'отдохнуть': 'встать лагерем', 'продать': 'торговать', 'домой': 'идти к:зимовью', 'промысел': 'промышлять',
             'крупный зверь': 'охотиться на зверя', 'взять столицу': 'идти к столице', 'штурм': 'штурмовать',
             'осада': 'осадить', 'зимовье': 'поставить зимовье'}

    def act(self, b, a):
        w = self.world
        a = self.ALIAS.get(a, a)
        name, par = split(a)
        here = w.terr(b.pos)
        foes = self.foes(b)

        # ---------- путь
        if name in ('разведать осторожно', 'разведать смело'):
            cautious = name.endswith('осторожно')
            frontier = {u for c in b.visited for u in nbrs(c, N4)
                        if u not in b.visited and b.seen.get(u) != 'M' and u not in b.known_danger}
            if not frontier:
                return None
            safe = self.safe_cells(b)
            dvec = DIRS.get(par)
            if par == 'к слухам':
                if not b.hint:
                    dvec = None
                else:
                    hx, hy = b.hint[0][0] - b.pos[0], b.hint[0][1] - b.pos[1]
                    L = max(1.0, (hx * hx + hy * hy) ** 0.5)
                    dvec = (hx / L * 1.6, hy / L * 1.6)

            def score(u):
                s = manh(u, b.pos) * 10
                if cautious:
                    s += self.risk(b, u, safe) * 60
                s -= 3.0 * sum(1 for z in nbrs(u) if z not in b.seen)
                if b.seen.get(u) == 'R':
                    s -= 40
                if dvec:
                    s -= 6.0 * ((u[0] - b.pos[0]) * dvec[0] + (u[1] - b.pos[1]) * dvec[1])
                elif not cautious:
                    s -= 1.0 * manh(u, b.start)
                return s
            target = min(sorted(frontier), key=score)
            path, _ = self.path_to(b, lambda u: u == target, risk_w=1.0 if cautious else 0.0)
            return self.plan_move(path, 'разведывает' + (f' на {par}' if dvec and par in DIRS else ''))

        if name == 'идти по дороге':
            roads = [c for c, t in b.seen.items() if t == 'R' and c not in b.visited]
            if not roads:
                return None
            target = min(roads, key=lambda u: manh(u, b.pos))
            path, _ = self.path_to(b, lambda u: u == target)
            return self.plan_move(path, 'идёт по старой дороге')

        if name == 'идти к':
            if par and par.startswith('метке'):
                m = b.marks.get(par.split()[-1])
                if m is None or m == b.pos:
                    return None
                path, _ = self.path_to(b, lambda u: u == m, allow_unknown=True, risk_w=0.5)
                return self.plan_move(path, f'идёт к метке {par.split()[-1]}')
            if par == 'деревне':
                if here == 'V':
                    return None
                return self.to_village(b, 'идёт в деревню')
            if par == 'зимовью':
                if b.camp is None or b.pos == b.camp:
                    return None
                path, _ = self.path_to(b, lambda u: u == b.camp)
                return self.plan_move(path, 'идёт к зимовью')
            return None

        if name == 'встать лагерем':
            if b.avg_hp() >= 99:
                return None
            return dict(kind='stay', label='стоит лагерем')

        if name == 'ждать':
            return dict(kind='stay', label='стоит')

        if name == 'нрав':
            return self.nrav_plan(b)

        if name == 'расспросить':
            if here != 'V' or b.pos in b.lore or b.silver < P['ASK_COST']:
                return None
            return dict(kind='stay', label='расспрашивает', ask=True)

        # ---------- встречи
        if name == 'напасть':
            foes = [o for o in foes if self.tick - o.paid_to.get(b.id, -999) > P['TICKS_PER_DAY']]
            if not foes:
                return None
            if par and par.startswith('ватагу'):
                tg = [o for o in foes if o.name == par.split()[-1]]
                if not tg:
                    return None
                t = tg[0]
            else:
                foes = [o for o in foes if not self.fresh_wound(b, o)]
                if not foes:
                    return None
                t = min(foes, key=lambda o: o.strength())
            return dict(kind='attack', target=t, mode='attack')

        if name == 'уйти':
            if not foes:
                return None
            # уходим прочь от чужих: в ту из соседних клеток, что дальше всего от них; при равенстве — откуда пришли
            opts = [v for v in nbrs(b.pos, N4) if b.seen.get(v) not in (None, 'M') and v not in b.known_danger]
            if b.prev and b.prev != b.pos and b.prev not in opts:
                opts.append(b.prev)
            if not opts:
                return None
            fp = [o.pos for o in foes]
            back = max(opts, key=lambda v: (min(cheb(v, p) for p in fp), sum(manh(v, p) for p in fp), v == b.prev))
            return dict(kind='flee', path=[back], label='уходит')

        if name in ('засада', 'брать пошлину') and par and par.startswith('у метки'):
            m = b.marks.get(par.split()[-1])
            if m is None:
                return None
            if b.pos != m:
                path, _ = self.path_to(b, lambda u: u == m, allow_unknown=True, risk_w=0.5)
                return self.plan_move(path, f'идёт к метке {par.split()[-1]}')
        if name == 'засада':
            if here in 'VC':
                return None        # в деревне и в столице не спрячешься
            if b.hidden:           # уже сидим в засаде: бьём любого, кто проходит рядом (даже сильного)
                prey = [o for o in self.passers(b) if not self.fresh_wound(b, o)]
                if b.nrav == 'хищный':     # «лихо» бьёт всех, от кого не бежит (до 1,5 нашей силы); «твёрдо» — любого
                    prey = [o for o in prey if o.strength() <= b.strength() * P['NRAV_FLEE']['хищный']]
                if prey:
                    return dict(kind='attack', target=min(prey, key=lambda o: o.strength()), mode='ambush')
            return dict(kind='stay', label='в засаде', hide=True)

        if name == 'брать пошлину':
            if here in 'VC':
                return None
            fresh = [o for o in self.passers(b) if b.strength() >= P['DUTY_RATIO'] * o.strength()
                     and self.tick - o.paid_to.get(b.id, -999) > P['TICKS_PER_DAY']]
            if fresh:
                return dict(kind='demand', target=fresh[0], toll='пошлина')
            return dict(kind='stay', label='берёт пошлину')

        if name == 'откупиться':
            if not foes:
                return None
            return dict(kind='pay', label='готов откупиться')

        # ---------- хозяйство
        if name in ('промышлять', 'охотиться на зверя'):
            big = name == 'охотиться на зверя'
            if b.plan is None and (b.furs >= 0.9 * b.cap() or (here == 'V' and b.furs >= 1 and b.busy in ('промышлять', 'охотиться на зверя'))):
                return self.act(b, 'торговать:выгодно' if b.sell_mode else 'торговать') or self.act(b, 'торговать')
            if here == 'W' and w.stock.get(b.pos, 0) > 0:
                if b.plan is not None and b.furs >= 0.95 * b.cap():
                    return None
                return dict(kind='stay', label='охотится на зверя' if big else 'промышляет')
            if here == 'W' and b.pos not in b.depleted:
                # пришли в выбитый лес: узнали это на месте, запомнили и идём искать другой
                b.depleted.add(b.pos)
                if self.trace:
                    lh = getattr(w, 'last_hunt', {}).get(b.pos)
                    self.ev('empty_wood', band=b.id, cell=b.pos, others=bool(lh and lh[0] != b.id))
            path, _ = self.path_to(b, lambda u: b.seen.get(u) == 'W' and u not in b.depleted)
            return self.plan_move(path, 'идёт к лесу')

        if name == 'торговать':
            if b.furs < 1:
                return None
            if par == 'выгодно' and b.silver < b.n * P['UPKEEP'] * 1.5:
                par = None                     # платить нечем — продаём в ближней деревне
            if par == 'выгодно':
                best = None
                for v, t in b.seen.items():
                    if t != 'V':
                        continue
                    full = P['FUR_PRICE'] * (1 if v in w.markets else P.get('VILLAGE_PRICE', 1))
                    ts, pr = b.price_seen.get(v, (-1, full))
                    if ts < self.tick - (self.tick % P['TICKS_PER_DAY']):
                        pr = full                  # с прошлого вечера цена восстановилась
                    dist = manh(v, b.pos)
                    val = pr * b.furs - dist * 2.5
                    if best is None or val > best[0]:
                        best = (val, v)
                if best is None:
                    return None
                if best[1] == b.pos:
                    return dict(kind='stay', label='продаёт меха')
                path, _ = self.path_to(b, lambda u: u == best[1])
                return self.plan_move(path, 'несёт меха в выгодную деревню')
            if here == 'V':
                return dict(kind='stay', label='продаёт меха')
            if b.furs < 0.3 * b.cap():
                return None
            return self.to_village(b, 'несёт меха в деревню')

        if name == 'лечиться':
            if b.avg_hp() >= 95 or b.spare() < b.n * P['HEAL_COST']:
                return None
            if here == 'V' or (here == 'C' and w.owner == b.id and not getattr(w, 'starving', w.besieged)):
                return dict(kind='stay', label='лечится')
            if b.camp == b.pos:
                return dict(kind='stay', label='лечится в зимовье')
            return self.to_village(b, 'идёт лечиться')

        if name == 'нанять':
            if b.n >= P['MAX_PEOPLE'] or b.spare() < P['HIRE_COST'] + P['UPKEEP'] * 2:
                return None
            if here == 'C' and w.owner == b.id:
                if not P['CAP_HIRE']:
                    return None
                if b.n >= P.get('CAP_HIRE_MAX', P['MAX_PEOPLE']) or b.spare() < P.get('CAP_HIRE_COST', P['HIRE_COST']) + P['UPKEEP'] * 2:
                    return None
                return dict(kind='stay', label='нанимает') if w.cap_hired_today < 1 and not getattr(w, 'starving', w.besieged) else None
            if here == 'V' and w.hired_today[b.pos] < P['HIRE_PER_VILLAGE_DAY']:
                if b.spare() < self.hire_price(b.pos) + P['UPKEEP'] * 2:
                    return None
                return dict(kind='stay', label='нанимает')
            if b.camp == b.pos and w.camp_hired.get(b.pos, 0) < 1:
                return dict(kind='stay', label='нанимает')
            return self.to_village(b, 'идёт нанимать людей',
                                   pred=lambda u: u != b.pos and w.hired_today.get(u, 0) < P['HIRE_PER_VILLAGE_DAY'])

        if name == 'поставить зимовье':
            if b.camp is not None and b.busy != 'поставить зимовье':
                return None
            if here not in 'FW' or b.pos in w.camps or b.pos in w.roads:
                return None
            if b.busy != 'поставить зимовье' and b.spare() < P['CAMP_COST']:
                return None
            return dict(kind='stay', label='ставит зимовье', work='camp')

        if name == 'разорить зимовье':
            owner = w.camps.get(b.pos)
            if owner is None or owner == b.id or owner in b.allies:
                return None
            o = self.bands[owner]
            if o.pos == b.pos and o.n and o.transit_left == 0:
                return dict(kind='attack', target=o, mode='attack')
            return dict(kind='raze', label='разоряет зимовье')

        # ---------- столица
        if name in ('идти к столице', 'штурмовать'):
            storm = name == 'штурмовать'
            if not b.capital_known:
                return None
            if w.owner == b.id and b.pos == w.capital:
                return dict(kind='stay', label='держит столицу')
            if (not storm and b.pos != w.capital and b.cap_seen and self.tick - b.cap_seen[0] < P['TICKS_PER_DAY']
                    and w.owner not in (None, b.id) and b.strength() < P.get('STORM_MIN', 0.8) * b.cap_seen[1]):
                return None
            if b.pos == w.capital:
                own = self.bands[w.owner] if w.owner is not None else None
                if own and own is not b and own.pos == w.capital and own.n and own.transit_left == 0:
                    if own.id in b.allies:
                        return None
                    need = own.strength() * self.wall_mult()
                    b.cap_seen = (self.tick, need)
                    if storm or b.strength() >= P.get('STORM_MIN', 0.8) * need:
                        return dict(kind='attack', target=own, mode='storm')
                    back = b.prev if b.prev and b.prev != b.pos else None
                    return self.plan_move([back] if back else None, 'отходит от стен')
                if w.owner == b.id:
                    return dict(kind='stay', label='держит столицу')   # дошли — значит держим
                return dict(kind='stay', label='занимает столицу')
            path, _ = self.path_to(b, lambda u: u == w.capital, allow_unknown=True, risk_w=0.5)
            return self.plan_move(path, 'идёт на штурм' if storm else 'идёт к столице')

        if name == 'держаться':
            if b.pos != w.capital or w.owner != b.id:
                return None
            # вылазка против осаждающих
            return dict(kind='stay', label='держит столицу')

        if name == 'осадить':
            if not b.capital_known or w.owner in (None, b.id) or w.owner in b.allies:
                return None
            spots = [v for v in nbrs(w.capital, N4) if self.world.terr(v) != 'M' and v not in b.known_danger]
            if b.pos in spots:
                return dict(kind='stay', label='осаждает столицу')
            path, _ = self.path_to(b, lambda u: u in spots, allow_unknown=True, risk_w=0.5)
            return self.plan_move(path, 'идёт осаждать столицу')

        if name == 'укреплять стены':
            if b.pos != w.capital or w.owner != b.id or w.walls >= P['WALL_MAX']:
                return None
            if b.busy != 'укреплять стены' and b.spare() < P['WALL_COST']:
                return None
            return dict(kind='stay', label='укрепляет стены', work='wall')

        if name == 'вылазка':
            if b.pos != w.capital or w.owner != b.id:
                return None
            sieg = [o for o in self.bands if o.n and o.transit_left == 0 and o.id not in b.allies and o is not b
                    and manh(o.pos, w.capital) == 1 and o.activity == 'осаждает столицу']
            if not sieg:
                return None
            eff = lambda o: o.strength() * (P.get('SIEGE_DUG', 1) if self.tyn(o) else 1)
            o = min(sieg, key=eff)
            if b.strength() < P.get('SORTIE_EDGE', 1.2) * eff(o):
                return None            # выходить из-за стен на равного или сильнейшего — себе дороже
            return dict(kind='attack', target=o, mode='sortie')

        raise KeyError(a)

    def nrav_plan(self, b):
        """Что делает нрав сам, без приказа, когда рядом чужие."""
        nr = b.nrav
        foes = [o for o in self.foes(b) if self.tick - o.paid_to.get(b.id, -999) > P['TICKS_PER_DAY']
                and not self.fresh_wound(b, o)]
        if not nr or not self.foes(b):
            return None
        st = b.strength()
        if not foes:
            strong = max(self.foes(b), key=lambda o: o.strength())
            if nr in P['NRAV_FLEE'] and strong.strength() > P['NRAV_FLEE'][nr] * st:
                b.shy = (self.tick, strong.id)
                return self.act(b, 'уйти')
            return None
        weak = min(foes, key=lambda o: o.strength())
        strong = max(self.foes(b), key=lambda o: o.strength())
        if nr in P['NRAV_FLEE'] and strong.strength() > P['NRAV_FLEE'][nr] * st:
            b.shy = (self.tick, strong.id)
            return self.act(b, 'уйти')
        if nr == 'хищный':
            if weak.strength() < P['NRAV_PREY'] * st:
                return dict(kind='demand', target=weak, toll='мзда')
            return dict(kind='attack', target=weak, mode='attack')
        if nr == 'лютый':
            return dict(kind='attack', target=weak, mode='attack')
        return None

    def nrav_response(self, d, a, p):
        """Как отвечает дружина на нападение или требование, если наказ об этом молчит."""
        nr = d.nrav
        if nr == 'мирный':
            return dict(kind='pay')
        if nr in ('гордый', 'лютый'):
            return dict(kind='attack', target=a)
        if nr in P['NRAV_FLEE'] and a.strength() > P['NRAV_FLEE'][nr] * d.strength():
            return dict(kind='flee')
        return {}

    def passers(self, b, roads_only=False):
        """Чужие, вошедшие в этот тик в нашу клетку или в соседнюю (для засады и пошлины)."""
        out = []
        for o in self.bands:
            if o is b or not o.n or o.transit_left or o.id in b.allies or o.id not in self.arrived:
                continue
            d = cheb(o.pos, b.pos)
            if d > P.get('AMBUSH_R', 1):
                continue
            if roads_only and d == 1 and self.world.terr(o.pos) != 'R':
                continue
            if o.gait == 'скрытный' and self.rng.random() > P['STEALTH_NOTICE']:
                continue
            out.append(o)
        return out

    def _hp(self, b):
        return (self.hire_price(b.pos) if self.world.terr(b.pos) == 'V' else P['HIRE_COST']) + P['UPKEEP'] * 2

    def hire_price(self, v):
        """В селе за день по обычной цене нанимается один; второго переманивают вдвое дороже, третьего — втрое."""
        k = self.world.hired_today.get(v, 0)
        return P['HIRE_COST'] * (1 + k) if P.get('HIRE_ESCALATE') else P['HIRE_COST']

    def tyn(self, x):
        """Тын стоит, если дружина простояла в осаде на этой клетке не меньше SIEGE_DUG_TICKS тиков."""
        return getattr(x, 'siege_cell', None) == x.pos and self.tick - x.siege_since >= P.get('SIEGE_DUG_TICKS', 0)

    def wall_mult(self):
        return P['CAPITAL_DEFENSE'] + P['WALL_STEP'] * self.world.walls

    # ---------------------------------------------------------- решение
    BUSY = ('промышлять', 'охотиться на зверя', 'лечиться', 'поставить зимовье', 'укреплять стены')

    def rule_ok(self, b, conds):
        return all(self.cond(b, c) for c in conds)

    PLAN_DL = {'утро': 66, 'полдень': 90, 'вечер': 138}

    def hold_plan(self, b):
        w = self.world
        if P.get('HUNGRY_LEAVE') and getattr(w, 'starving', False) and b.avg_hp() < P['HUNGRY_LEAVE']:
            p = self.leave_city(b)               # город голодает, люди изранены — воевода уводит их
            if p:
                return p
        if w.besieged and (P.get('SORTIE_ANY_HEALTH') or not self.cond(b, 'изранены')):
            p = self.act(b, 'вылазка')
            if p:
                return p
        if self.cond(b, 'изранены'):
            # раненых лечат в городе; уводить людей из столицы воевода сам не станет — наказ «держать»
            p = self.act(b, 'лечиться')
            if p and p.get('kind') == 'stay':
                return p
        if P.get('HOLD_HIRE') and b.n < P['MAX_PEOPLE'] and not getattr(w, 'starving', w.besieged):
            p = self.act(b, 'нанять')
            if p and p.get('kind') == 'stay':
                return p
        if b.busy == 'укреплять стены' and b.work_left > 0:
            p = self.act(b, 'укреплять стены')          # начатый венец доводят до конца
            if p:
                return p
        if self.cond(b, 'богаты'):
            p = self.act(b, 'укреплять стены')
            if p:
                b.busy, b.work_left = 'укреплять стены', P['WALL_WORK']
                return p
        return self.act(b, 'держаться') or dict(kind='stay', label='держит столицу')

    def leave_city(self, b):
        """Отход из голодающей столицы по правилу «уйти»: прочь от осаждающих и дорожных постов,
        обидчик (самый сильный из них) запоминается, как при бегстве. Уйти некуда — остаются защищаться."""
        w = self.world
        threats = [o for o in self.bands if o is not b and o.n and o.id not in b.allies and not o.transit_left
                   and ((o.activity == 'осаждает столицу' and manh(o.pos, w.capital) == 1) or o in w.road_posts)]
        opts = [v for v in nbrs(b.pos, N4) if b.seen.get(v) not in (None, 'M') and v not in b.known_danger]
        if b.prev and b.prev != b.pos and b.prev not in opts:
            opts.append(b.prev)
        if not opts or not threats:
            return None
        fp = [o.pos for o in threats]
        back = max(opts, key=lambda v: (min(cheb(v, q) for q in fp), sum(manh(v, q) for q in fp), v == b.prev))
        b.shy = (self.tick, max(threats, key=lambda o: (o.strength(), -o.id)).id)
        self.ev('left_city', band=b.id, why='осада' if w.besieged else 'блокада', hp=round(b.avg_hp()))
        return dict(kind='flee', path=[back], label='уходит из города')

    def step_target(self, b, st):
        w = self.world
        kind = st['куда'][0]
        if kind == 'место':
            return tuple(st['куда'][1])
        if kind == 'здесь':
            return b.anchor
        if kind == 'столица':
            return w.capital if b.capital_known else None
        return None

    def step_done(self, b, st):
        w = self.world
        a = st['что']
        if a in ('промышлять', 'крупный зверь'):
            return b.furs >= 0.95 * b.cap()
        if a == 'продать':
            return b.furs < 1
        if a == 'продать, нанять':
            return b.furs < 1 and (b.step_hired >= st.get('сколько', 1) or b.n >= P['MAX_PEOPLE'] or b.spare() < self._hp(b))
        if a == 'нанять':
            return b.step_hired >= st.get('сколько', 1) or b.n >= P['MAX_PEOPLE'] or b.spare() < self._hp(b)
        if a == 'лечиться':
            return not b.n or min(b.people) >= 90
        if a == 'расспросить':
            T = self.step_target(b, st)
            return T is None or T in b.lore or b.capital_known
        if a == 'взять':
            return w.owner == b.id and b.pos == w.capital
        if a == 'идти':
            T = self.step_target(b, st)
            return (T is not None and b.pos == T) or (st['куда'][0] == 'дорога' and b.pos == w.capital)
        return False

    def follow_road(self, b):
        w = self.world
        if b.pos in w.road_next:
            return self.plan_move([w.road_next[b.pos]], 'идёт по старой дороге')
        path, _ = self.path_to(b, lambda u: b.seen.get(u) == 'R')
        return self.plan_move(path, 'идёт к старой дороге')

    def step_act(self, b, st):
        """Шаг плана, но не прямо в руки тем, от кого нас только что увёл нрав или кто нас только что побил."""
        r = self._step_act(b, st)
        sh = getattr(b, 'shy', None)
        if r and sh and self.tick - sh[0] <= P['TRACK_MEMORY'] and r.get('path'):
            o = self.bands[sh[1]]
            if o.n and o.id not in b.allies and cheb(r['path'][0], o.pos) <= 1:
                if getattr(b, '_shy_ev', None) != (sh[0], b.step_i):
                    b._shy_ev = (sh[0], b.step_i)
                    self.ev('shy_skip', band=b.id, cell=r['path'][-1], other=o.id)
                return None
        return r

    def _step_act(self, b, st):
        w = self.world
        kind, a = st['куда'][0], st['что']
        cautious = b.nrav == 'осторожный'
        sh = getattr(b, 'shy', None)
        if sh and self.tick - sh[0] <= P['TRACK_MEMORY']:
            # нрав только что увёл нас от сильных чужих: к месту, где они стоят, пока не лезем
            o = self.bands[sh[1]]
            T = self.step_target(b, st)
            if T is not None and o.n and cheb(o.pos, T) <= 1:
                if getattr(b, '_shy_ev', None) != (sh[0], b.step_i):
                    b._shy_ev = (sh[0], b.step_i)
                    self.ev('shy_skip', band=b.id, cell=T, other=o.id)
                return None
        if kind == 'сторона':
            return self.act(b, f"разведать {'осторожно' if cautious else 'смело'}:{st['куда'][1]}")
        if kind == 'дорога':
            return self.follow_road(b)
        if w.owner == b.id and b.pos == w.capital:
            return self.hold_plan(b)
        if a == 'держать':
            return None if w.owner != b.id else self.act(b, 'идти к столице')
        if a == 'взять':
            return self.act(b, 'идти к столице')
        if a == 'осадить':
            # осада: стоим под стенами и морим; когда защитники ослабли — идём на приступ
            own = self.bands[w.owner] if w.owner is not None else None
            if (own and own.n and own.pos == w.capital and own.id not in b.allies and manh(b.pos, w.capital) <= 1
                    and b.strength() >= P.get('SIEGE_STORM', P.get('STORM_MIN', 0.9)) * own.strength() * self.wall_mult()):
                return self.act(b, 'штурмовать')
            return self.act(b, 'осадить') or self.act(b, 'идти к столице')
        T = self.step_target(b, st)
        if T is None:
            return None
        if a in ('промышлять', 'крупный зверь') and (T in b.depleted or w.terr(T) != 'W'):
            return self.act(b, 'охотиться на зверя' if a == 'крупный зверь' else 'промышлять')
        if b.pos != T:
            path, _ = self.path_to(b, lambda u: u == T, allow_unknown=True, risk_w=0.6 if cautious else 0.2)
            return self.plan_move(path, 'идёт по наказу')
        if a == 'идти':
            return None
        if a in ('промышлять', 'крупный зверь'):
            return self.act(b, 'охотиться на зверя' if a == 'крупный зверь' else 'промышлять')
        if a == 'продать':
            return dict(kind='stay', label='продаёт меха') if w.terr(b.pos) == 'V' and b.furs >= 1 else None
        if a in ('продать, нанять', 'нанять'):
            if a == 'продать, нанять' and w.terr(b.pos) != 'V':
                return None
            if a == 'продать, нанять' and b.furs >= 1:
                return dict(kind='stay', label='продаёт меха')
            if w.terr(b.pos) == 'V' and w.hired_today[b.pos] >= P['HIRE_PER_VILLAGE_DAY']:
                # в этой деревне сегодня людей больше нет — шаг не вышел, а не бег по соседним сёлам
                day = self.tick // P['TICKS_PER_DAY']
                if getattr(b, '_nohire_ev', None) != (day, b.pos):
                    b._nohire_ev = (day, b.pos)
                    self.ev('no_hire', band=b.id, cell=b.pos)
                return None
            return self.act(b, 'нанять')
        if a == 'лечиться':
            return self.act(b, 'лечиться')
        if a == 'расспросить':
            return self.act(b, 'расспросить')
        if a in ('засада', 'застава'):
            b.marks['А'] = T
            return self.act(b, 'засада:у метки А' if a == 'засада' else 'брать пошлину:у метки А')
        if a == 'отдых':
            return self.act(b, 'встать лагерем') or dict(kind='stay', label='стоит лагерем')
        return dict(kind='stay', label='ждёт')

    def step_ev(self, b, i, done, stuck=False):
        """Событие step пишется только когда состояние шага сменилось (в пределах одного наказа)."""
        st = getattr(b, '_step_state', None)
        if st is None or st[0] != b.plan_t0:
            st = b._step_state = (b.plan_t0, {})
        key = (done, stuck)
        if st[1].get(i) != key:
            st[1][i] = key
            if stuck:
                self.ev('step', band=b.id, i=i, done=False, stuck=True)
            else:
                self.ev('step', band=b.id, i=i, done=done)

    def decide_plan(self, b):
        w = self.world
        holding = w.owner == b.id and b.pos == w.capital
        if not holding and b.n and sum(b.people) / b.n < P['SELF_HEAL']:
            p = self.act(b, 'лечиться')
            if p:
                b._rule = -2
                return p, 'сам: лечиться'
        if not holding:
            p = self.nrav_plan(b)
            if p:
                b._rule = -3
                return p, 'нрав'
        el = self.tick - b.plan_t0
        wrapped = False
        while True:
            if b.step_i >= len(b.plan):
                # план повторяется по кругу до нового наказа (шаги с прошедшим сроком пропускаются)
                if wrapped or not b.plan:
                    break
                wrapped = True
                b.step_i = 0
                continue
            st = b.plan[b.step_i]
            dl = self.PLAN_DL.get(st.get('до'))
            if (dl is not None and el >= dl) or self.step_done(b, st):
                self.step_ev(b, b.step_i, done=self.step_done(b, st))
                b.step_i += 1
                b.step_hired = 0
                continue
            p = self.step_act(b, st)
            if p:
                b._rule = b.step_i
                return p, f'шаг {b.step_i + 1}'
            self.step_ev(b, b.step_i, done=False, stuck=True)
            b.step_i += 1
            b.step_hired = 0
        b.step_i = len(b.plan)
        b._rule = -1
        if holding:
            return self.hold_plan(b), 'держать'
        return (self.act(b, 'встать лагерем') or dict(kind='stay', label='стоит')), 'после плана'

    def decide(self, b):
        if getattr(b, 'stuck_until', 0) > self.tick:
            return dict(kind='stay', label='выбирается из беды'), 'беда'
        if b.plan is not None:
            return self.decide_plan(b)
        if b.busy:
            interrupt = bool(self.foes(b)) or (b.busy != 'лечиться' and self.cond(b, 'изранены'))
            if b.busy in ('промышлять', 'охотиться на зверя') and b.capital_known:
                for conds, a in b.rules:
                    if split(a)[0] in ('идти к столице', 'штурмовать', 'осадить') and self.rule_ok(b, conds):
                        interrupt = True
                        break
            if not interrupt:
                plan = self.act(b, b.busy)
                if plan and (plan['kind'] == 'stay' or b.busy in ('промышлять', 'охотиться на зверя')):
                    b._rule = getattr(b, '_busy_rule', -1)
                    return plan, b.busy
            b.busy = None
            b.work_left = 0
        for i, (conds, a) in enumerate(b.rules):
            if self.rule_ok(b, conds):
                plan = self.act(b, a)
                if plan:
                    nm = split(a)[0]
                    if nm in self.BUSY:
                        if b.busy != nm and plan.get('work'):
                            b.work_left = P['CAMP_BUILD'] if plan['work'] == 'camp' else P['WALL_WORK']
                        b.busy = nm
                        b._busy_rule = i
                    b._rule = i
                    return plan, a
        b._rule = -1
        return dict(kind='stay', label='стоит'), 'ждать'

    # ---------------------------------------------------------- события
    def ev(self, typ, **data):
        self.events.append((self.tick, typ, data))

    def hurt(self, b, lo, hi, one=False):
        if one:
            i = self.rng.randrange(b.n)
            b.people = [h - (self.rng.uniform(lo, hi) if j == i else 0) for j, h in enumerate(b.people)]
        else:
            b.people = [h - self.rng.uniform(lo, hi) for h in b.people]
        dead = self.cull(b)
        b._last_dead = dead
        return len(dead)

    def enter(self, b, c):
        w = self.world
        first = c not in b.visited
        seen_before = set(k for k, v in b.seen.items() if v in ('V', 'R', 'C', 'W'))
        b.prev = b.pos
        b.pos = c
        self.arrived.add(b.id)
        if b.gait == 'быстрый':
            b.people = [h - P['FAST_FATIGUE'] for h in b.people]
            b.people = [max(1, h) for h in b.people]
        self.reveal(b, c)
        if self.trace:
            new = [(k, v) for k, v in b.seen.items() if v in ('V', 'R', 'C', 'W') and k not in seen_before]
            sg = b.signs[c]
            self.ev('enter', band=b.id, cell=c, frm=b.prev, first=first, terr=w.terr(c),
                    price=round(w.price(c), 1) if w.terr(c) == 'V' else None,
                    wolves=sg['wolves'], stones=sg['stones'], smoke=sg['smoke'],
                    new_v=[k for k, v in new if v == 'V'], new_r=[k for k, v in new if v == 'R'],
                    new_c=[k for k, v in new if v == 'C'], new_w=len([1 for k, v in new if v == 'W']))
        if c in w.danger:
            kind = w.dkind.get(c, 'волки')
            hit, splash, furs_lost, delay = DANGER_FX[kind]
            i = self.rng.randrange(b.n)
            victim = b.names[i]
            b.people = [h - (self.rng.uniform(*hit) if j == i else self.rng.uniform(*splash))
                        for j, h in enumerate(b.people)]
            lost = int(b.furs * furs_lost)
            b.furs -= lost
            if delay:
                b.stuck_until = self.tick + delay
            dead = self.cull(b)
            died = len(dead)
            hurt = victim if victim not in dead and b.people[b.names.index(victim)] < 40 else None
            b.known_danger.add(c)
            self.ev('danger', band=b.id, cell=c, died=died, names=dead, kind=kind, victim=victim, hurt=hurt,
                    furs_lost=lost, delay=delay, more=b.signs[c]['wolves'] if self.trace else False)
            if not b.n:
                self.wipe(b, None)
                return
        if c == w.capital and w.found_by is None:
            w.found_by = b.id
            w.found_tick = self.tick
            w.owner = b.id
            if P.get('FIND_GLORY'):
                b.points += P['FIND_GLORY']
                b.glory_src['открытие'] = P['FIND_GLORY']
            self.ev('found', band=b.id, cell=c)
            m = (21 * 60 + self.tick * 10) % 1440          # минута суток, без дробей
            later = [x for x in (480, 840, 1200) if x > m]
            self.announce_at = self.tick + ((min(later) if later else 480 + 1440) - m) // 10

    def starve(self, b, why):
        """Голод или холод: у кого здоровье дошло до нуля — умер. Умерли все — дружины нет."""
        dead = self.cull(b)
        if dead:
            self.ev('starved', band=b.id, names=dead, why=why)
            if not b.n:
                self.wipe(b, None, why='вымерла')

    def wipe(self, b, killer, why='разбита'):
        w = self.world
        b.wiped += 1
        if w.owner == b.id:
            w.owner = None
        b.points //= 2
        b.people = []
        b.names = []
        b.furs = 0
        if b.camp is None:
            b.silver = 0
        else:
            b.silver = max(0, b.silver - P['CAMP_SAFE_CARRY'])   # то, что в зимовье, уцелело
        b.path = []
        b.transit_left = 0
        b.busy = None
        b.hidden = False
        if b.wiped >= P['WIPES_TO_OUT']:
            b.out = True
            b.activity = 'выбыла'
            if b.camp in w.camps:
                del w.camps[b.camp]
            b.camp = None
            self.ev('out', band=b.id, by=killer.id if killer else None, why=why)
        else:
            b.respawn = True
            b.activity = why
            self.ev('wiped', band=b.id, by=killer.id if killer else None, why=why)

    def respawn(self, b):
        b.respawn = False
        b.people, b.names = [], []
        for _ in range(P['RESPAWN_PEOPLE']):
            self.add_person(b)
        if b.camp is None:
            b.silver = 0
        b.unpaid = 0
        b.grace = True
        b.pos = b.camp or b.start
        b.prev = None
        b.activity = 'стоит'
        self.ev('respawn', band=b.id)

    def loot_cap(self, b):
        """Сколько серебра можно отнять у ватаги (с зимовьем — только то, что при себе)."""
        return b.silver if b.camp is None else min(b.silver, P['CAMP_SAFE_CARRY'])

    def take(self, frm, to, fur_share, silver_share, minimum=0):
        f = frm.furs * fur_share
        s = max(min(minimum, self.loot_cap(frm)), self.loot_cap(frm) * silver_share)
        frm.furs -= f
        frm.silver -= s
        to.furs = min(to.cap(), to.furs + f)
        to.silver += s
        return f, s

    def battle(self, a, d, mode):
        """a — нападающий, d — защищающийся. Свои ватаги в клетке вступаются."""
        w = self.world
        side_a = [a] + [o for o in self.bands if o is not a and o is not d and o.n and o.transit_left == 0
                         and o.pos == a.pos and a.id in o.allies and d.id not in o.allies and o.id not in self.engaged]
        side_d = [d] + [o for o in self.bands if o is not a and o is not d and o.n and o.transit_left == 0
                         and o.pos == d.pos and d.id in o.allies and a.id not in o.allies and o.id not in self.engaged
                         and o not in side_a]
        sa = sum(o.strength() for o in side_a)
        sd = sum(o.strength() for o in side_d)
        if mode == 'ambush':
            sa *= P['AMBUSH_BONUS']
        if a.nrav == 'лютый':
            sa *= P.get('FURY', 1)
        if d.nrav == 'лютый':
            sd *= P.get('FURY', 1)
        if mode == 'storm' or (d.pos == w.capital and w.owner == d.id and mode != 'sortie'):
            sd *= self.wall_mult()
        if mode == 'sortie' and self.tyn(d):
            sd *= P.get('SIEGE_DUG', 1)          # осаждающие стоят за тыном
        if d.camp == d.pos and mode not in ('storm', 'sortie'):
            sd *= P['CAMP_DEFENSE']
        k = P['BATTLE_POWER']
        pa = sa ** k / (sa ** k + sd ** k) if sa + sd > 0 else 0.5
        a_wins = self.rng.random() < pa
        win_side, lose_side = (side_a, side_d) if a_wins else (side_d, side_a)
        fallen = {}
        # проба: урон с поправкой на силу противника, k = 2 × S(противника) / (S_a + S_d); при равных силах k = 1
        ka = kd = 1.0
        if P.get('DMG_BY_STRENGTH') and sa + sd > 0:
            ka, kd = 2 * sd / (sa + sd), 2 * sa / (sa + sd)
        for o in win_side:
            k_ = ka if o in side_a else kd
            self.hurt(o, P['WIN_DMG'][0] * k_, P['WIN_DMG'][1] * k_)
            fallen[o.id] = list(o._last_dead)
        for o in lose_side:
            k_ = ka if o in side_a else kd
            self.hurt(o, P['LOSE_DMG'][0] * k_, P['LOSE_DMG'][1] * k_)
            fallen[o.id] = list(o._last_dead)
        win, lose = (a, d) if a_wins else (d, a)
        lose.beaten_by[win.id] = self.tick
        glory = 0
        if P.get('VICTORY_GLORY'):          # слава за саму победу — к концу сезона дороже
            vg = int(P['VICTORY_GLORY'] * (1 + (self.day() - 1) / P['POINTS_RAMP']))
            win.points += vg
            win.glory_src['победы'] = win.glory_src.get('победы', 0) + vg
        if P.get('GLORY_TAKE'):
            share = P['GLORY_TAKE_AMBUSH'] if (mode == 'ambush' and a_wins) else P['GLORY_TAKE']
            glory = int(lose.points * share)
            lose.points -= glory
            win.points += glory
            win.glory_src['отнятая'] = win.glory_src.get('отнятая', 0) + glory
        for o in lose_side:
            if win.n:
                if mode == 'ambush' and o in side_d:
                    self.take(o, win, P['AMBUSH_LOOT_FURS'], P['AMBUSH_LOOT_SILVER'])
                else:
                    self.take(o, win, P['LOOT_FURS'], P['LOOT_SILVER'])
            o.attacked_at = self.tick
        for o in side_a + side_d:
            self.engaged.add(o.id)
            o.hidden = False
        self.ev('battle', att=a.id, dfn=d.id, win=win.id, cell=a.pos, p=round(pa, 2), mode=mode,
                helpers=[o.id for o in side_a[1:] + side_d[1:]], fallen=fallen, glory=glory,
                n_att=sum(o.n for o in side_a), n_dfn=sum(o.n for o in side_d))
        if mode == 'storm' and a_wins:
            w.walls = max(0, w.walls - 1)
        if d.pos == w.capital and w.owner == d.id and a_wins and mode != 'sortie':
            w.owner = a.id if a.n else None
            if a.n:
                self.ev('capital_taken', band=a.id, from_=d.id)
        for o in side_a + side_d:
            if not o.n:
                self.wipe(o, win if o in lose_side else lose)
        for o in lose_side:
            if mode == 'sortie' and o.pos == w.capital:
                continue                      # хозяин после неудачной вылазки остаётся за стенами
            if o.n and o.prev and o.prev != o.pos:
                o.path = [o.prev]
                o.transit_left = max(1, int(P['COST'].get(w.terr(o.prev), 9)))
                o.activity = 'отступает'
                if win_side:
                    o.shy = (self.tick, max(win_side, key=lambda z: z.strength()).id)
                o.busy = None
                o.hidden = False

    # ---------------------------------------------------------- тик
    def daily(self):
        w = self.world
        for b in self.bands:
            if not b.n:
                continue
            if b.grace:
                b.grace = False
                continue
            cost = b.n * P['UPKEEP']
            if b.silver >= cost:
                b.silver -= cost
                b.unpaid = 0
            else:
                short = cost - b.silver
                b.silver = 0
                b.unpaid += 1
                k = min(b.n, math.ceil(short / P['UPKEEP']))
                if b.unpaid < 2:
                    k = min(k, b.n - 1)
                if k >= b.n:
                    b.deserted += b.n
                    b._last_dead = list(b.names)
                    self.wipe(b, None, why='распалась')
                elif k > 0:
                    pairs = sorted(zip(b.people, b.names))
                    gone = [nm for _, nm in pairs[:k]]
                    b.people = [h for h, _ in pairs[k:]]
                    b.names = [nm for _, nm in pairs[k:]]
                    b.deserted += k
                    self.ev('desert', band=b.id, n=k, names=gone)
        for b in self.bands:
            if b.respawn and not b.out:
                self.respawn(b)
        w.sold_yday = dict(w.sold_today)
        for v in w.villages:
            w.sold_today[v] = 0
            w.hired_today[v] = 0
        w.cap_hired_today = 0
        w.camp_hired = {}
        for b in self.bands:
            if not b.out:
                self.apply_policy(b)

    def step(self):
        if self.tick % P['TICKS_PER_DAY'] == P['TICKS_PER_DAY'] - 7:
            # к вечернему донесению: сколько мыта собрала застава за сутки
            for b in self.bands:
                if getattr(b, '_myt_day', 0) >= 1 and self.trace:
                    self.ev('myt_day', band=b.id, silver=round(b._myt_day), cell=b.pos)
                b._myt_day = 0
        w = self.world
        T = self.tick
        if T % P['TICKS_PER_DAY'] == 0 and T > 0:
            self.daily()
        if w.found_by is None and T in P['HINT_TICKS']:
            k = P['HINT_TICKS'].index(T)
            mk = sorted(w.markets, key=lambda v: manh(v, w.capital))
            v = mk[k % len(mk)]
            sd, far = w.oldtimers(v)
            self.ev('hint', village=v, side=sd, far=far, k=k)
            for b in self.bands:
                b.lore.add(v)               # слышали все — но толк есть, только если знаешь, где это село
        if self.announce_at is not None and T >= self.announce_at:
            for b in self.bands:
                b.capital_known = True
                b.seen[w.capital] = 'C'
            self.ev('announce', band=w.found_by)
            self.announce_at = None

        # 1. движение
        self.arrived = set()
        was_hidden = {b.id for b in self.bands if b.hidden}
        for b in self.bands:
            if b.transit_left > 0 and b.n:
                b.transit_left -= 1
                if b.transit_left == 0 and b.path:
                    self.enter(b, b.path.pop(0))
        # 2. кто кого видит
        self.compute_visibility()
        if self.trace:
            for b in self.bands:
                for o in self.foes(b):
                    key = (b.id, o.id)
                    if T - self.actlog.get(key, -999) > 12:
                        self.ev('meet', band=b.id, other=o.id, cell=b.pos, on=o.n,
                                stronger=o.strength() > b.strength())
                    self.actlog[key] = T
        # 3. решения
        plans = {}
        for b in self.bands:
            if b.transit_left > 0 or not b.n:
                continue
            plan, a = self.decide(b)
            plans[b.id] = plan
            if self.trace:
                b.rule_log.append((T, b._rule))
            nm = split(a)[0]
            b.acts[nm] = b.acts.get(nm, 0) + 1
        # 4. встречи: нападения и требования
        self.engaged = set()
        aggr = [(bid, p) for bid, p in plans.items() if p['kind'] in ('attack', 'demand')]
        self.rng.shuffle(aggr)
        # засадные бьют первыми
        aggr.sort(key=lambda x: 0 if x[0] in was_hidden else 1)
        for bid, p in aggr:
            a = self.bands[bid]
            d = p['target']
            if bid in self.engaged or d.id in self.engaged or not a.n or not d.n:
                continue
            reach = p.get('mode') in ('sortie', 'ambush') or p.get('toll') == 'пошлина'
            near = P.get('MEET_R', 0) and cheb(d.pos, a.pos) <= P['MEET_R'] and p.get('mode') not in ('storm',)
            if d.pos != a.pos or d.transit_left > 0:
                if d.transit_left > 0:
                    continue
                if not (reach and cheb(d.pos, a.pos) <= P.get('AMBUSH_R', 1)) and not near:
                    continue
                if near and p.get('mode') not in ('sortie',) and p['kind'] == 'attack' and d.pos != w.capital:
                    a.prev, a.pos = a.pos, d.pos           # подходят вплотную
            if d.id in a.allies:
                continue
            mode = p.get('mode', 'attack')
            if p['kind'] == 'attack' and bid in was_hidden and d.id in self.arrived:
                mode = 'ambush'
            if (mode == 'ambush' or p.get('toll') == 'пошлина') and a.pos != d.pos and cheb(a.pos, d.pos) > 1:
                if cheb(a.pos, d.pos) > P.get('AMBUSH_R', 1):
                    continue
            if mode == 'ambush' and a.pos != d.pos:      # засада выскакивает на дорогу
                a.prev, a.pos = a.pos, d.pos
            dp = plans.get(d.id, {})
            if d.nrav and dp.get('kind') not in ('pay', 'flee') and not (dp.get('kind') == 'attack' and dp.get('target') is a):
                dp = self.nrav_response(d, a, p)
            if d.pos == w.capital and w.owner == d.id and dp.get('kind') in ('pay', 'flee'):
                dp = {}                       # из столицы не убежишь и не откупишься: стоят на стенах
            # ответ цели
            if dp.get('kind') == 'pay' and p['kind'] != 'demand':     # откуп от нападения (старый нрав «мирный»)
                if mode != 'ambush' and self.rng.random() < P['BUYOFF_ACCEPT']:
                    f, s = self.take(d, a, P['BUYOFF_FURS'], P['BUYOFF_SILVER'], minimum=P['TOLL_MIN'])
                    d.paid_to[a.id] = T
                    self.engaged.update({a.id, d.id})
                    self.ev('buyoff', frm=d.id, to=a.id, furs=round(f), silver=round(s))
                    continue
            if dp.get('kind') == 'flee' and mode != 'ambush':
                ch = P['FLEE_CHANCE'][0] if d.n >= a.n else P['FLEE_CHANCE'][1]
                if d.gait == 'скрытный':
                    ch += P['STEALTH_FLEE']
                if self.rng.random() < ch:
                    self.ev('escaped', band=d.id, frm=a.id)
                    continue
            if p['kind'] == 'demand':
                # мзда и пошлина: требуют только с того, кто заметно слабее. Платят все, кроме «твёрдо»;
                # не платит и тот, кто сам шёл на нас, и держатель за стенами. Не заплатил — бой.
                fights_back = dp.get('kind') == 'attack' and dp.get('target') is a
                holder = d.pos == w.capital and w.owner == d.id
                if d.nrav != 'гордый' and not fights_back and not holder:
                    sh = (P['TOLL_FURS'], P['TOLL_SILVER']) if p['toll'] == 'мзда' else (P['DUTY_FURS'], P['DUTY_SILVER'])
                    f, s_ = self.take(d, a, *sh, minimum=P['TOLL_MIN'])
                    d.paid_to[a.id] = T
                    self.engaged.update({a.id, d.id})
                    self.ev('toll', frm=d.id, to=a.id, kind=p['toll'], furs=round(f), silver=round(s_))
                    continue
                self.ev('toll_refused', frm=d.id, to=a.id, kind=p['toll'])
            self.battle(a, d, mode)
        # 5. мирные дела
        for bid, p in plans.items():
            b = self.bands[bid]
            if bid in self.engaged or not b.n or b.transit_left > 0:
                continue
            b.hidden = bool(p.get('hide'))
            k = p['kind']
            if k in ('move', 'flee'):
                if not p['path']:
                    continue
                b.path = list(p['path'])
                nxt = b.path[0]
                m = {'обычный': 1.0, 'скрытный': P['STEALTH_COST'], 'быстрый': P['FAST_COST']}[b.gait]
                b.transit_left = max(1, int(round(P['COST'].get(w.terr(nxt), 9) * m)))
                b.activity = p['label']
                b.hidden = False
            elif k == 'stay':
                b.activity = p['label']
                self.stay(b, p)
            elif k == 'pay':
                b.activity = 'стоит'
            elif k == 'raze':
                self.raze(b)
            else:
                b.activity = 'стоит'
        # 6. столица, осада, лечение
        sieging = [o for o in self.bands if o.n and o.transit_left == 0 and manh(o.pos, w.capital) == 1
                   and o.activity == 'осаждает столицу']
        own = self.bands[w.owner] if w.owner is not None else None
        for x in self.bands:
            if x in sieging:
                if getattr(x, 'siege_cell', None) != x.pos:
                    x.siege_cell, x.siege_since = x.pos, self.tick
                elif own and self.tick - x.siege_since == P.get('SIEGE_DUG_TICKS', 0) and P.get('SIEGE_DUG', 1) > 1:
                    self.ev('tyn', band=x.id, owner=own.id)
            else:
                x.siege_cell = None
        w.besieged = bool(own and sieging and sum(o.strength() for o in sieging if o.id not in own.allies)
                          >= P['SIEGE_RATIO'] * own.strength())
        was = getattr(w, 'blockade', False)
        w.blockade, w.road_posts = False, []
        if own and own.pos == w.capital and own.transit_left == 0 and w.road_routes:
            w.road_posts = [x for x in self.bands if x.n and x is not own and x.id not in own.allies and x.transit_left == 0
                            and w.terr(x.pos) == 'R' and manh(x.pos, w.capital) <= P.get('ROAD_R', 4)
                            and (x.hidden or x.activity == 'берёт пошлину')]
            if P.get('BLOCKADE_ROADS') is not None:
                cells = {x.pos for x in w.road_posts}
                covered = sum(1 for r in w.road_routes if cells & set(r))
                need = len(w.road_routes) if not P['BLOCKADE_ROADS'] else min(P['BLOCKADE_ROADS'], len(w.road_routes))
                w.blockade = covered >= need
        if w.blockade != was:
            self.ev('blockade', on=w.blockade, owner=w.owner, posts=[x.id for x in w.road_posts])
        w.starving = w.besieged or w.blockade
        for b in self.bands:
            if not b.n:
                continue
            if b.activity == 'стоит лагерем':
                b.people = [min(100, h + P['LAGER_HEAL']) for h in b.people]
            elif b.activity == 'лечится в зимовье':
                b.people = [min(100, h + P['CAMP_HEAL']) for h in b.people]
            elif b.activity != 'лечится' and not (w.starving and w.owner == b.id and b.pos == w.capital) \
                    and not (P.get('SIEGE_COLD_NO_HEAL') and w.besieged and b in sieging):
                b.people = [min(100, h + P['NATURAL_HEAL']) for h in b.people]
            if b.pos == w.capital and b.transit_left == 0 and w.owner is None and w.found_by is not None:
                w.owner = b.id
                self.ev('capital_taken', band=b.id, from_=None)
        if w.owner is not None:
            o = self.bands[w.owner]
            if o.pos == w.capital and o.n and o.transit_left == 0:
                if not (P.get('POINTS_AFTER_ANNOUNCE') and self.announce_at is not None):
                    ramp = 1 + (self.day() - 1) / P['POINTS_RAMP'] if P['POINTS_RAMP'] else 1
                    W, k_cut = 2, 0
                    if P.get('ROAD_SHARE'):
                        # слава столицы делится между всеми, кто держит её подступы:
                        # хозяину — двойная доля, осаждающим и засадам/заставам на старых дорогах у города — по одной
                        sg = [x for x in sieging if x.id not in o.allies] if w.besieged else []
                        rd = [x for x in self.bands if x.n and x is not o and x.id not in o.allies and x not in sg
                              and w.terr(x.pos) == 'R' and manh(x.pos, w.capital) <= P.get('ROAD_R', 4)
                              and (x.hidden or x.activity == 'берёт пошлину')]
                        kS, kR = P.get('SIEGE_K', 1), P.get('ROAD_K', 1)
                        W = 2 + kS * len(sg) + kR * len(rd)
                        for x, k, key in [(o, 2, 'столица')] + [(x, kS, 'осада') for x in sg] + [(x, kR, 'дань') for x in rd]:
                            if x is o and w.blockade and P.get('BLOCKADE_NO_GLORY'):
                                continue                 # город в голоде: держателю не до славы
                            x.siege_acc = getattr(x, 'siege_acc', 0) + ramp * k / W
                            while x.siege_acc >= 1:
                                x.points += 1
                                x.glory_src[key] = x.glory_src.get(key, 0) + 1
                                x.siege_acc -= 1
                        kT = P.get('ROAD_TAX_K', kR)
                        Wt = 2 + kT * len(rd)
                        for x in rd:
                            if not w.besieged:
                                x.silver += P['CAPITAL_TAX'] * (1 / len(rd) if w.blockade else kT / Wt)
                            if self.tick % 36 == 0:
                                self.ev('intercept', band=x.id, owner=o.id, cell=x.pos)
                        k_cut = 1 if w.blockade else kT * len(rd) / Wt
                    else:
                        # засады на старых дорогах перехватывают обозы с данью
                        cut = [x for x in self.bands if x.n and x.hidden and x is not o and x.id not in o.allies
                               and w.terr(x.pos) == 'R' and P.get('INTERCEPT')]
                        k_cut = min(0.75, P.get('INTERCEPT', 0) * len(cut))
                        for x in cut:
                            x.siege_acc = getattr(x, 'siege_acc', 0) + ramp * P['INTERCEPT']
                            while x.siege_acc >= 1:
                                x.points += 1
                                x.glory_src['дань'] = x.glory_src.get('дань', 0) + 1
                                x.siege_acc -= 1
                            if not w.besieged:
                                x.silver += P['CAPITAL_TAX'] * P['INTERCEPT'] * 2
                            if self.tick % 36 == 0:
                                self.ev('intercept', band=x.id, owner=o.id, cell=x.pos)
                        o.siege_acc = getattr(o, 'siege_acc', 0) + ramp * (1 - k_cut) * (P['SIEGE_POINTS'] if w.besieged else 1)
                        while o.siege_acc >= 1:
                            o.points += 1
                            o.glory_src['столица'] = o.glory_src.get('столица', 0) + 1
                            o.siege_acc -= 1
                        if w.besieged and P.get('SIEGE_SHARE'):
                            sg = [x for x in sieging if x.id not in o.allies]
                            for x in sg:
                                x.siege_acc = getattr(x, 'siege_acc', 0) + ramp * P.get('SIEGE_SHARE_K', 0.5) * (1 - P['SIEGE_POINTS']) / len(sg)
                                while x.siege_acc >= 1:
                                    x.points += 1
                                    x.glory_src['осада'] = x.glory_src.get('осада', 0) + 1
                                    x.siege_acc -= 1
                if w.starving:                       # голод: в осаде или когда перекрыты дороги
                    o.people = [h - P['SIEGE_HUNGER'] for h in o.people]
                    self.starve(o, 'голод')
                if w.besieged:
                    for x in sieging:                # а осаждающие мёрзнут в поле
                        x.people = [h - P.get('SIEGE_COLD', 0) for h in x.people]
                        self.starve(x, 'холод')
                    w.siege_ticks = getattr(w, 'siege_ticks', 0) + 1
                    if P['SIEGE_SAP'] and w.siege_ticks % P['SIEGE_SAP'] == 0 and w.walls > 0:
                        w.walls -= 1
                        self.ev('sapped', level=w.walls)
                else:
                    w.siege_ticks = 0
                if not w.starving:
                    o.silver += P['CAPITAL_TAX'] * (1 - k_cut)
            else:
                w.owner = None
        if self.trace:
            if not hasattr(self, 'name_snaps'):
                self.name_snaps, self.hp_snaps, self.res_snaps, self.pts_snaps, self.owner_snaps = {}, {}, {}, {}, []
            for b in self.bands:
                self.actlog.setdefault(b.id, []).append((T, b.activity, b.pos, b.n))
                ns = self.name_snaps.setdefault(b.id, [])
                if not ns or ns[-1][1] != b.names:
                    ns.append((T, list(b.names)))
                self.hp_snaps.setdefault(b.id, []).append(int(b.avg_hp()) if b.n else 0)
                if not hasattr(self, 'ppl_snaps'):
                    self.ppl_snaps = {}
                self.ppl_snaps.setdefault(b.id, []).append(tuple((nm, int(h)) for nm, h in zip(b.names, b.people)))
                self.res_snaps.setdefault(b.id, []).append((int(b.furs), int(b.silver)))
                self.pts_snaps.setdefault(b.id, []).append(b.points)
            self.owner_snaps.append(w.owner)
        self.tick += 1

    def stay(self, b, p):
        w = self.world
        lab = p['label']
        if lab == 'промышляет':
            take = min(P['HUNT_RATE'] * b.n, w.stock[b.pos], b.cap() - b.furs)
            b.furs += take
            w.stock[b.pos] -= take
            if not hasattr(w, 'last_hunt'):
                w.last_hunt = {}
            w.last_hunt[b.pos] = (b.id, self.tick)
            if self.trace:
                self.ev('hunt', band=b.id, cell=b.pos, n=take, empty=w.stock[b.pos] <= 0)
            if w.stock[b.pos] <= 0:
                b.depleted.add(b.pos)
            # крупный зверь: пока в лесу есть зверь и в мешках место, он может выйти на промысел
            if w.stock[b.pos] > 0 and b.furs < b.cap() and self.rng.random() < P['BEAST_CHANCE']:
                n = min(P['BEAST_FURS'] * b.n, w.stock[b.pos], b.cap() - b.furs)
                b.furs += n
                w.stock[b.pos] -= n
                if w.stock[b.pos] <= 0:
                    b.depleted.add(b.pos)
                hurt = self.rng.random() < P['BEAST_INJURY']
                d = self.hurt(b, *P['BEAST_DMG'], one=True) if hurt else 0
                self.ev('beast', band=b.id, cell=b.pos, n=n, hurt=hurt, died=d, names=b._last_dead if hurt else [])
                if not b.n:
                    self.wipe(b, None)
        elif lab == 'берёт пошлину' and P.get('MYT_NPC'):
            # мыт с торговых людей, что идут в село и из села: у торга — полный, у простой деревни — вполовину
            vs = [v for v in w.villages if cheb(v, b.pos) <= P.get('MYT_R', 2)]
            if vs:
                v = min(vs, key=lambda u: cheb(u, b.pos))
                rivals = sum(1 for o in self.bands if o.n and o.activity == 'берёт пошлину' and cheb(o.pos, v) <= P.get('MYT_R', 2))
                k = (1 if v in w.markets else 0.5) / max(1, rivals)
                b.silver += P['MYT_NPC'] * k
                b._myt_acc = getattr(b, '_myt_acc', 0) + P.get('MYT_NPC_GLORY', 0) * k * (1 + (self.day() - 1) / P['POINTS_RAMP'])
                while b._myt_acc >= 1:
                    b._myt_acc -= 1
                    b.points += 1
                    b.glory_src['мыт'] = b.glory_src.get('мыт', 0) + 1
                b._myt_day = getattr(b, '_myt_day', 0) + P['MYT_NPC'] * k
        elif lab == 'расспрашивает':
            b.silver -= P['ASK_COST']
            b.lore.add(b.pos)
            sd, far = w.oldtimers(b.pos)
            self.ev('ask', band=b.id, cell=b.pos, side=sd, far=far)
        elif lab == 'продаёт меха':
            v = b.pos
            n = int(b.furs)
            gain = 0
            for _ in range(n):
                gain += w.price(v)
                w.sold_today[v] += 1
            myt = [o for o in self.bands if o is not b and o.n and o.id not in b.allies and o.transit_left == 0
                   and o.activity == 'берёт пошлину' and cheb(o.pos, v) <= P.get('MYT_R', 2)]
            if myt and P.get('MYT_SHARE') and gain > 0:
                o = max(myt, key=lambda z: z.strength())
                cut = gain * P['MYT_SHARE']
                gain -= cut
                o.silver += cut
                tg = int(P.get('MYT_GLORY', 0) * (1 + (self.day() - 1) / P['POINTS_RAMP']))
                o.points += tg
                o.glory_src['мыт'] = o.glory_src.get('мыт', 0) + tg
                self.ev('myt', frm=b.id, to=o.id, cell=v, silver=round(cut))
            b.silver += gain
            b.furs -= n
            if self.trace:
                self.ev('sell', band=b.id, cell=v, furs=n, silver=round(gain), price=round(w.price(v), 1))
            b.price_seen[v] = (self.tick, w.price(v))
            if b.busy in ('промышлять', 'охотиться на зверя'):
                b.busy = None
        elif lab == 'лечится':
            b.silver -= b.n * P['HEAL_COST']
            b.people = [min(100, h + P['HEAL_RATE']) for h in b.people]
        elif lab == 'нанимает':
            b.step_hired += 1
            cost = self.hire_price(b.pos) if w.terr(b.pos) == 'V' else (P.get('CAP_HIRE_COST', P['HIRE_COST']) if w.terr(b.pos) == 'C' else P['HIRE_COST'])
            b.silver -= cost
            nm = self.add_person(b)
            if w.terr(b.pos) == 'C':
                w.cap_hired_today += 1
            elif b.camp == b.pos and w.terr(b.pos) != 'V':
                w.camp_hired[b.pos] = w.camp_hired.get(b.pos, 0) + 1
            else:
                w.hired_today[b.pos] += 1
            self.ev('hire', band=b.id, name=nm, cell=b.pos, cost=cost)
        elif lab == 'ставит зимовье':
            if b.work_left == P['CAMP_BUILD']:
                b.silver -= P['CAMP_COST']
            b.work_left -= 1
            if b.work_left <= 0:
                if b.camp in w.camps:
                    del w.camps[b.camp]
                b.camp = b.pos
                w.camps[b.pos] = b.id
                b.busy = None
                self.ev('camp', band=b.id, cell=b.pos)
        elif lab == 'укрепляет стены':
            if b.work_left == P['WALL_WORK']:
                b.silver -= P['WALL_COST']
            b.work_left -= 1
            if b.work_left <= 0:
                w.walls = min(P['WALL_MAX'], w.walls + 1)
                b.busy = None
                self.ev('walls', band=b.id, level=w.walls)

    def raze(self, b):
        w = self.world
        owner = self.bands[w.camps[b.pos]]
        stash = max(0, owner.silver - self.loot_cap(owner))
        got = stash * P['RAZE_TAKE']
        owner.silver -= got
        b.silver += got
        del w.camps[b.pos]
        owner.camp = None
        b.activity = 'разоряет зимовье'
        self.ev('raze', band=b.id, owner=owner.id, silver=round(got))

    # ---------------------------------------------------------- прогон
    def run(self):
        total = P['TICKS_PER_DAY'] * P['DAYS']
        while self.tick < total:
            self.step()
        return self.result()

    def result(self):
        w = self.world
        bs = self.bands
        if w.found_by is not None:
            winner = max(bs, key=lambda b: (b.points, b.silver))
        else:
            winner = max(bs, key=lambda b: (len(b.visited), b.silver))
        ev = {}
        for _, t, d in self.events:
            key = t if t != 'battle' else 'battle:' + d['mode']
            ev[key] = ev.get(key, 0) + 1
        ev['battle:helped'] = sum(1 for _, t, d in self.events if t == 'battle' and d['helpers'])
        for _, t, d in self.events:
            if t == 'battle':
                ev['win:' + d['mode']] = ev.get('win:' + d['mode'], 0) + (1 if d['win'] == d['att'] else 0)
        acts = {}
        for b in bs:
            for k, v in b.acts.items():
                acts[k] = acts.get(k, 0) + v
        return dict(
            found=w.found_by is not None,
            found_day=(w.found_tick / P['TICKS_PER_DAY']) if w.found_tick is not None else None,
            finder=bs[w.found_by].arch if w.found_by is not None else None,
            winner=winner.arch,
            holder_changes=sum(1 for e in self.events if e[1] == 'capital_taken'),
            battles=sum(1 for e in self.events if e[1] == 'battle'),
            wipes=sum(b.wiped for b in bs), out=sum(1 for b in bs if b.out),
            deaths=sum(b.deaths for b in bs), deserted=sum(b.deserted for b in bs),
            explored=sum(len(b.visited) for b in bs) / len(bs) / (P['W'] * P['H']),
            final_size=sum(b.n for b in bs) / len(bs),
            final_silver=sum(b.silver for b in bs) / len(bs),
            danger_hits=ev.get('danger', 0),
            walls=w.walls, events=ev, acts=acts,
            bands=[(b.arch, b.points, b.n, int(b.silver), len(b.visited), b.wiped) for b in bs],
        )


PEOPLE = ['Ратша', 'Нечай', 'Будимир', 'Вышата', 'Истома', 'Третьяк', 'Первуша', 'Беляй', 'Чурила',
          'Ставр', 'Козьма', 'Фома', 'Савва', 'Онфим', 'Гордей', 'Влас', 'Мирон', 'Еремей', 'Дорофей', 'Нежата',
          'Путята', 'Добрило', 'Сбыслав', 'Ефрем', 'Харитон', 'Агафон', 'Пимен', 'Микула', 'Твердята', 'Остромир',
          'Гаврила', 'Лазарь', 'Прохор', 'Демид', 'Ермола', 'Захар', 'Кондрат', 'Мокей', 'Назар', 'Ослябя', 'Пересвет',
          'Радим', 'Семён', 'Терентий', 'Ульян', 'Филат', 'Хотен', 'Шумила', 'Якун']
TRAITS = ['ворчун', 'балагур', 'молчун', 'бывший лодочник', 'охотник', 'хромой', 'рыжий', 'самый старый', 'совсем мальчишка',
          'набожный', 'жадный до добычи', 'осторожный', 'горячий', 'знахарь', 'кузнец', 'грамотный']

NAMES = ['Федор', 'Петр', 'Андрей', 'Ждан', 'Ратмир', 'Олег', 'Глеб', 'Яромир', 'Борис', 'Святослав', 'Игорь', 'Вадим', 'Тихон', 'Мирон', 'Лука', 'Ефим']
GEN = {'Федор': 'Федора', 'Петр': 'Петра', 'Андрей': 'Андрея', 'Ждан': 'Ждана', 'Ратмир': 'Ратмира',
       'Олег': 'Олега', 'Глеб': 'Глеба', 'Яромир': 'Яромира', 'Борис': 'Бориса', 'Святослав': 'Святослава',
       'Игорь': 'Игоря', 'Вадим': 'Вадима', 'Тихон': 'Тихона', 'Мирон': 'Мирона', 'Лука': 'Луки', 'Ефим': 'Ефима'}

POLICIES = {}

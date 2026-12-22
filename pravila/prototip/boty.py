"""Боты на «плане на сутки»: каждый вечер — до трёх шагов «куда → что → до какого часа» и нрав.
Семь стилей и случайный. Боты читают то же, что игрок: свою карту, слова стариков, «торг» из летописи."""
import random
from dvizhok import POLICIES, P, manh, nbrs, N4, side8, far_band

NRAV_OVERRIDE = {}
R = random.Random(7)


def S(kuda, chto, do='пока', **kw):
    d = dict(куда=kuda, что=chto, до=do)
    d.update(kw)
    return d


def plan(b, steps, nrav):
    return dict(план=steps, нрав=NRAV_OVERRIDE.get(b.id, nrav))


def near(b, cells):
    return min(cells, key=lambda c: manh(c, b.pos)) if cells else None


def forests(b):
    return [c for c, t in b.seen.items() if t == 'W' and c not in b.depleted and c not in b.known_danger]


def villages(b):
    return [c for c, t in b.seen.items() if t == 'V']


def best_village(g, b, frm=None):
    frm = frm or b.pos
    best = None
    for v in villages(b):
        full = P['FUR_PRICE'] * (1 if v in g.world.markets else P['VILLAGE_PRICE'])
        val = full * max(b.furs, 15) - manh(v, frm) * 2.5
        if best is None or val > best[0]:
            best = (val, v)
    return best[1] if best else None


def away(g, b):
    """Куда идти в незнакомое: от края к середине поля, иначе наугад."""
    W, H = P['W'], P['H']
    return side8(b.pos, (W // 2 + R.randint(-4, 4), H // 2 + R.randint(-4, 4))) if manh(b.pos, (W // 2, H // 2)) > 4 \
        else R.choice(['север', 'юг', 'запад', 'восток'])


def estimate(g, b):
    """Где может быть столица, если сложить слова стариков из знакомых деревень."""
    w = g.world
    st = [(v, w.oldtimers(v)) for v in b.lore if v in b.seen]
    if not st:
        return None
    best = None
    for y in range(P['H']):
        for x in range(P['W']):
            c = (x, y)
            if b.seen.get(c) == 'M' or c in b.visited:
                continue
            if all(side8(v, c) == sd and far_band(manh(v, c)) == fr for v, (sd, fr) in st):
                d = manh(c, b.pos)
                if best is None or d < best[0]:
                    best = (d, c)
    return best[1] if best else None


def explore(g, b):
    return [S(('сторона', away(g, b)), 'разведать', 'вечер')]


def economy(g, b, hire=True, k=2):
    F, V = near(b, forests(b)), best_village(g, b)
    if not F or not V:
        return explore(g, b)
    want = k if hire and b.n < P['MAX_PEOPLE'] else 0
    sell = S(('место', V), 'продать, нанять' if want else 'продать', сколько=want)
    first = [sell, S(('место', F), 'промышлять')] if b.furs >= 0.6 * b.cap() else [S(('место', F), 'промышлять'), sell]
    # столица ещё не найдена: где продаём — там и расспросим; с третьего дня часть ночи — на поиски
    if not b.capital_known and g.day() >= 2:
        if V not in b.lore and b.silver >= P['ASK_COST'] + b.n * P['UPKEEP']:
            return first + [S(('место', V), 'расспросить')]
        if g.day() >= 3:
            E = estimate(g, b)
            if E:
                return first + [S(('сторона', side8(V, E)), 'разведать', 'утро')]
            if any(t == 'R' for t in b.seen.values()):
                return first + [S(('дорога',), 'идти', 'утро')]
    return first + [S(('место', near(b, forests(b)) or F), 'промышлять', 'утро')]


def seek(g, b):
    """Поиск столицы: расспросить в ближней деревне, потом — по дороге или туда, куда сходятся слова стариков."""
    steps = []
    unasked = [v for v in villages(b) if v not in b.lore and manh(v, b.pos) <= 6]
    if unasked and b.silver >= P['ASK_COST'] + b.n * P['UPKEEP']:
        steps.append(S(('место', near(b, unasked)), 'расспросить'))
    E = estimate(g, b)
    if E:
        steps.append(S(('сторона', side8(b.pos, E)), 'разведать', 'вечер'))
    elif any(t == 'R' for t in b.seen.values()):
        steps.append(S(('дорога',), 'идти', 'вечер'))
    else:
        steps += explore(g, b)
    return steps


def broke(b):
    return b.silver < b.n * P['UPKEEP'] * 1.5


def ours(g, b):
    return g.world.owner == b.id


def other_owns(g, b):
    return b.capital_known and g.world.owner not in (None, b.id)


def TAKE_(g, b):
    """Взять город; не вышло — промысел и торг, чтобы не сидеть под стенами без жалованья."""
    return [S(('столица',), 'взять')] + economy(g, b)[:2]
HOLD = [S(('столица',), 'держать', 'утро')]


def market_spot(g, b):
    """Засаду ставят у села, где вчера больше всего продали (это пишет летопись), на подходе к нему."""
    w = g.world
    vs = villages(b)
    if not vs:
        return None
    sold = getattr(w, 'sold_yday', {})
    v = max(vs, key=lambda u: (sold.get(u, 0), u in w.markets, -manh(u, b.pos)))
    for u in sorted(nbrs(v, N4), key=lambda u: manh(u, b.pos)):
        if b.seen.get(u) in ('F', 'W', 'R') and u not in b.known_danger:
            return u
    return None


def road_spot(g, b):
    w = g.world
    rs = [c for c, t in b.seen.items() if t == 'R' and 2 <= manh(c, w.capital) <= 4 and c not in b.known_danger]
    if rs:
        # у каждой дружины своя дорога (по жребию от id), а не ближайшая — так заставы расходятся по разным путям
        side = {c: side8(w.capital, c) for c in rs}
        sides = sorted(set(side.values()))
        rs = [c for c in rs if side[c] == sides[b.id % len(sides)]] or rs
    return near(b, rs)


def s_builder(g, b):
    if ours(g, b):
        return plan(b, HOLD, 'твёрдо')
    if b.capital_known and (b.n >= 6 or g.day() >= 10):
        return plan(b, TAKE_(g, b), 'твёрдо')
    return plan(b, economy(g, b), 'тихо')


def s_rush(g, b):
    if ours(g, b):
        return plan(b, HOLD, 'твёрдо')
    if b.capital_known:
        return plan(b, TAKE_(g, b), 'твёрдо')
    if broke(b):
        return plan(b, economy(g, b, hire=False), 'твёрдо')
    return plan(b, seek(g, b), 'твёрдо')


def s_siege(g, b):
    if ours(g, b):
        return plan(b, HOLD, 'твёрдо')
    if broke(b):
        return plan(b, economy(g, b, k=3), 'твёрдо')
    if b.capital_known and b.n >= 4:
        # стоять под стенами весь день: осада держится, пока стоят, а не до утра
        return plan(b, [S(('столица',), 'осадить', 'вечер')] if other_owns(g, b) else TAKE_(g, b), 'твёрдо')
    return plan(b, economy(g, b, k=3), 'твёрдо')


def ambush_plan(g, b, what, nrav, take_n=6, hire=1):
    if ours(g, b):
        return plan(b, HOLD, nrav)
    # застава, когда город держит другой: сидеть на дороге у столицы и брать дань, а не лезть на стены (до 7 человек)
    dan = what == 'застава' and other_owns(g, b) and b.n < 7 and road_spot(g, b)
    if dan and getattr(g.world, 'blockade', False) and b.n >= 4:
        dan = False                       # дороги перекрыты, в городе голод — пора брать город
    if not dan and b.capital_known and (b.n >= take_n or (g.day() >= 10 and b.n >= take_n - 1)):
        return plan(b, TAKE_(g, b), nrav)
    if broke(b) or b.n <= 2:
        return plan(b, economy(g, b), nrav)
    road = road_spot(g, b) if other_owns(g, b) else None
    spot = road or market_spot(g, b)
    if not spot:
        return plan(b, economy(g, b), nrav)
    V = best_village(g, b, spot)
    if road and what == 'застава':
        # на дороге у чужой столицы стоять весь день: блокада держится, пока стоят
        return plan(b, [S(('место', spot), what, 'вечер')], nrav)
    if hire > 1:
        # застава ночь и утро, днём — в село нанять людей на собранное серебро, к вечеру — снова на заставу
        steps = [S(('место', spot), what, 'полдень')]
        if V:
            steps.append(S(('место', V), 'продать, нанять', сколько=hire))
        steps.append(S(('место', spot), what, 'вечер'))
        return plan(b, steps, nrav)
    steps = [S(('место', spot), what, 'вечер')]
    if V:
        steps.append(S(('место', V), 'продать, нанять', сколько=hire))
    steps.append(S(('место', spot), what, 'утро'))
    return plan(b, steps, nrav)


def s_raider(g, b):
    return ambush_plan(g, b, 'засада', 'лихо')


def s_publican(g, b):
    return ambush_plan(g, b, 'застава', 'тихо', take_n=5, hire=2)


def s_hunter(g, b):
    if ours(g, b):
        return plan(b, HOLD, 'лихо')
    if b.capital_known and b.n >= 5:
        return plan(b, TAKE_(g, b), 'лихо')
    return plan(b, economy(g, b), 'лихо')       # промышляет «лихо»: со слабых — мзда, на равных — бой


def s_patient(g, b):
    if ours(g, b):
        return plan(b, HOLD, 'твёрдо')
    if b.capital_known and g.day() >= 9:
        return plan(b, TAKE_(g, b), 'твёрдо')
    return plan(b, economy(g, b, hire=g.day() >= 6, k=3 if g.day() >= 7 else 2), 'тихо')


# что можно приказать в клетке по её местности (правило 04)
ALLOWED = {'V': ['продать', 'продать, нанять', 'расспросить'], 'W': ['промышлять', 'засада', 'застава'],
           'F': ['засада', 'застава'], 'S': ['засада', 'застава'], 'R': ['засада', 'застава']}


def s_random(g, b):
    """Случайные, но годные шаги: шаг, которого здесь не сделать, не ставится."""
    opts = []
    for _ in range(R.randint(1, 3)):
        k = R.choice(['место', 'место', 'сторона', 'на месте', 'дорога', 'столица'])
        if k == 'место':
            c = R.choice(list(b.seen))
            if b.seen[c] in ALLOWED:
                a = R.choice(ALLOWED[b.seen[c]])
                opts.append(S(('место', c), a, R.choice(['пока', 'полдень', 'вечер', 'утро']), сколько=1))
        elif k == 'сторона':
            opts.append(S(('сторона', R.choice(['север', 'юг', 'запад', 'восток', 'северо-восток', 'юго-запад'])), 'разведать', R.choice(['полдень', 'утро'])))
        elif k == 'на месте':
            if 'засада' in ALLOWED.get(b.seen.get(b.pos), []):
                opts.append(S(('место', b.pos), R.choice(['засада', 'застава']), R.choice(['полдень', 'утро'])))
        elif k == 'дорога':
            if any(t == 'R' for t in b.seen.values()):
                opts.append(S(('дорога',), 'идти', 'утро'))
        elif b.capital_known:
            opts.append(S(('столица',), R.choice(['взять', 'осадить', 'держать']), 'утро'))
    return plan(b, opts, R.choice(['тихо', 'твёрдо', 'лихо']))


STYLES = {'хозяйственник': s_builder, 'первопроходец': s_rush, 'осадник': s_siege, 'разбойник': s_raider,
          'мытарь': s_publican, 'ловчий': s_hunter, 'терпеливый': s_patient, 'случайный': s_random}
POLICIES.update(STYLES)

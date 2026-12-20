import sys, json, random, collections, statistics as st
from multiprocessing import Pool
import dvizhok, boty as bots5
from dvizhok import Game, P

ROSTER = ['хозяйственник', 'первопроходец', 'осадник', 'разбойник', 'мытарь', 'ловчий', 'терпеливый', 'случайный']


def setup(s, roster):
    r = random.Random(s)
    a = list(roster)
    r.shuffle(a)
    return a, {}


def one(args):
    s, ov, roster, mix = args
    if ov:
        P.update(ov)
    a, al = setup(s, roster)
    bots5.NRAV_OVERRIDE.clear()
    if mix:
        r = random.Random(s * 7 + 1)
        for i in range(len(a)):
            bots5.NRAV_OVERRIDE[i] = r.choice(['тихо', 'твёрдо', 'лихо'])
    bots5.R.seed(s)
    g = Game(seed=5000 + s, archetypes=a, allies=al)
    g.run()
    w = max(g.bands, key=lambda b: (b.points, b.silver)) if g.world.found_by is not None else \
        max(g.bands, key=lambda b: (len(b.visited), b.silver))
    caps = sum(1 for e in g.events if e[1] == 'capital_taken')
    contacts = collections.Counter()
    for t, typ, d in g.events:
        if typ == 'battle':
            contacts[d['att']] += 1; contacts[d['dfn']] += 1
        if typ in ('toll', 'buyoff', 'escaped', 'toll_refused'):
            for k in ('frm', 'to', 'band'):
                if isinstance(d.get(k), int):
                    contacts[d[k]] += 1
    nrav = [getattr(b, 'nakaz', {}).get('нрав') for b in g.bands]
    return dict(arch=[b.arch for b in g.bands], win=w.id, found=g.world.found_by is not None, caps=caps,
                battles=sum(1 for e in g.events if e[1] == 'battle'), out=sum(1 for b in g.bands if b.out),
                contacts=[contacts[i] for i in range(len(g.bands))], nrav=nrav, final_nrav=nrav[w.id],
                win_nrav=nrav[w.id], wpts=w.points,
                pts=sorted((b.points for b in g.bands), reverse=True))


def run(n, ov=None, roster=ROSTER, mix=False):
    with Pool(2) as p:
        return p.map(one, [(s, ov, roster, mix) for s in range(n)])


def report(R):
    part, win = collections.Counter(), collections.Counter()
    for r in R:
        for a in r['arch']:
            part[a] += 1
        win[r['arch'][r['win']]] += 1
    c = [x for r in R for x in r['contacts']]
    margin = [r['pts'][0] / max(1, r['pts'][1]) for r in R if r['pts'][1] > 0]
    return {'побед %': {a: round(100 * win[a] / part[a], 1) for a in sorted(part, key=lambda a: -win[a] / part[a])},
            'нашли %': round(100 * sum(r['found'] for r in R) / len(R)),
            'смен хозяина': round(st.mean(r['caps'] for r in R), 1), 'боёв': round(st.mean(r['battles'] for r in R), 1),
            'выбыло': round(st.mean(r['out'] for r in R), 1), 'стычек на дружину': round(st.mean(c), 1),
            'без стычек %': round(100 * sum(1 for x in c if x == 0) / len(c)),
            'отрыв победителя (медиана, во сколько раз больше второго)': round(st.median(margin), 2)}


if __name__ == '__main__':
    n = int(sys.argv[1]) if len(sys.argv) > 1 else 60
    print(json.dumps(report(run(n)), ensure_ascii=False, indent=1))

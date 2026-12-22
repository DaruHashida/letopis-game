<?php

declare(strict_types=1);

namespace App\Chronicle;

use Poka\Engine\Geometry\Cell;
use Poka\Engine\World\Terrain;

/**
 * Шутка в донесении — по обстановке, редко; у одной дружины за сезон не повторяется.
 * Сюжеты из старых книг, пересказаны своими словами: берестяные грамоты, Даниил Заточник, «Поучение» Мономаха,
 * Повесть временных лет, Галицко-Волынская летопись, Шемякин суд, Калязинская челобитная.
 */
final class JokePicker
{
    private const SITUATIONAL_CHANCE = 0.22;
    private const POST_CHANCE = 0.08;

    private const JOKES = [
        'siege_att' => [
            'Ночью по нашему стану ходил какой-то парень с уздечкой и спрашивал, не видал ли кто коня. {nm} не видал. Утром спохватились.',
            '{nm} предлагает сделать как княгиня Ольга: попросить у осаждённых по три голубя со двора. В городе, видно, тоже читали летопись: голубей не дают.',
            'Со стен кричат, что запасов у них на три года. {nm} кричит в ответ, что и мы не торопимся. Врут, похоже, обе стороны.',
        ],
        'siege_def' => [
            '{nm} ночью прошёл через стан осаждающих с уздечкой в руке и всех спрашивал, не видал ли кто коня. Никто не видал. Вернулся тем же путём.',
            '{nm} нашёл в городе старый колодец и хочет опустить туда кадку с киселём, чтобы осаждающие решили, будто нас кормит сама земля. Колодец есть. Киселя нет.',
            '{nm} весь вечер считал со стены костры осаждающих. Насчитал больше, чем у них людей. Хитрят.',
        ],
        'amb_wait' => [
            'В засаде нельзя ни огня, ни разговоров. {nm} молчит так выразительно, что всем всё понятно.',
            '{nm} хотел по старому обычаю послать вперёд весть «иду на вы». Отговорили: засада так не делается.',
            'Князь Мономах завещал, ложась, оружия не снимать. Не снимаем. Спать в нём так себе.',
        ],
        'hold' => [
            '{nm} задремал на стене стоя. Утром рядом было нацарапано: «{nm} стоя уснул, а лба не расшиб».',
            'В развалинах нашли корчагу с одним нацарапанным словом. Грамотные спорят, горчица это или имя хозяина. Корчага пустая, спросить не у кого.',
            'На стене старой церкви кто-то давно нацарапал: «Ох, тяжко». {nm} приписал рядом: «И нам».',
            '{nm} посидел на княжеском месте в пустом тереме. Сказал, что жёстко, и пошёл на стену.',
        ],
        'poor' => [
            'Пока было серебро, нас в деревнях слушали молча. Теперь чуть заговорим — все кричат.',
            '{nm} говорит, что богатого и на чужой стороне привечают, а бедный и дома ходит чужим. Это он к тому, что пора бы платить.',
            'Люди написали на меня жалобу на бересте: жалованья не даю, будить велю затемно, костра в засаде не позволяю. Жалобу я прочёл и сжёг. Погрелись.',
            'Казна так пуста, что {nm} предложил продать воеводу. Цену дают плохую.',
        ],
        'rich' => [
            'Серебра много. Теперь что ни скажем в деревне — все молчат и кивают.',
            'Серебра много. Люди сразу вспомнили, что им давно не прибавляли.',
        ],
        'lost' => [
            'Земля велика и обильна, а дорог в ней нет.',
            '{nm} уверяет, что знает, где север. За день уверял уже трижды, и каждый раз по-разному.',
        ],
        'cheap' => [
            'Скупщик клялся, что мехов у него и так полно, а на прощание попросил принести ещё, только подешевле.',
            'Скупщик просил добыть ему хорошего соболя, а не выйдет — так хоть половину.',
        ],
        'hire' => [
            'Новенький говорит, что в гневе рвёт сырую кожу руками. Проверять не стали.',
            'Новенький первым делом спросил, когда делёж. Ещё ничего не добыли.',
        ],
        'heal' => ['Знахарка велела раненым неделю лежать. Сговорились на полдня: князь ждёт.'],
        'won' => [
            '{nm} уже рассказывает, что их было вдвое больше нас. К вечеру будет втрое.',
            '{nm} просит записать в донесение, что ходил на врагов яко лев, сердит был яко рысь, а губил их яко коркодил. Коркодила никто из нас не видел. Записали.',
        ],
        'won_clean' => [
            '{nm} обходит поле: «Кто сему не рад? Тут лежат люди {foe}, а своя дружина цела». Люди {foe} с ним не согласны.',
        ],
        'toll_take' => [
            '{nm} хочет завтра взять с них ещё раз. Старик напомнил, чем кончает волк, который повадился к овцам. {nm} передумал.',
            'Взяли плату. {nm} записал на бересте, кто сколько дал, — для порядка. Порядка у нас теперь больше, чем серебра.',
            '{nm} всё-таки развязал узелок: вдруг там камень в платке. Нет, серебро.',
        ],
        'toll_pay' => [
            '{nm} говорит, что мы как дерево у дороги: кто ни пройдёт, тот и рубит.',
            'Заплатили. {nm} спросил, нет ли послабления бедным. Ответили, что это оно и есть.',
        ],
        'hunt' => [
            '{nm} вспомнил, как Мономаха на охоте два тура метали на рогах, олень бодал, а лось топтал. Нам попались одни соболя, и те кусаются.',
            '{nm} просит часть мехов оставить себе на рукавицы. Князю, говорит, не обидно.',
        ],
        'camp' => [
            'Отдыхали. {nm} сказал, что лень всему мать: что умел — забудешь, чему не умел — не научишься. Сказал и лёг.',
            '{nm} слышал, что один князь, дома сидя, выучил пять языков. Сам он за неделю в лесу выучил, как тут ругаются. Говорит, начало положено.',
            '{nm} спит, положив под голову мешок с мехами. Говорит, князь Святослав клал под голову седло, а мы чем хуже.',
            'Встали до солнца, как учил Мономах. Зачем — никто не понял: сегодня отдыхаем.',
        ],
        'post' => [
            '{nm} написал на бересте: «Невежа писал, недоумок сказывал, а кто читает…» Дальше неприлично. Оставил на тропе — пусть читают.',
            '{nm} приписал: «Матушке {vil} поклон. Рукавицы не потерял».',
            '{nm} приписал: «Скупщику {vil}: ты мне должен полгривны. Помню».',
            '{nm} нарисовал на бересте, как мы бьём врагов. У воеводы на рисунке шесть пальцев. Отправляю, пусть князь посмотрит.',
            'Если что написано не так, не взыщи, княже: писано на санях, на ходу.',
            '{nm} приписал: «Пришлите рубаху. Рубаху забыл».',
            'Мономах советовал детям не полагаться на воевод. Надеюсь, княже, ты этой грамоты не читал.',
        ],
        'meet' => [
            'Встречные кричали нам вслед, что мы плотники и годимся только хоромы рубить. {nm} обиделся: хоромы он рубить не умеет.',
            'Мономах учил никого не пропускать без привета. Поприветствовали встречных. Они схватились за топоры, но обошлось.',
        ],
        'fled' => ['Бежали от нас так, как радимичи от Волчьего Хвоста.'],
        'won_def' => ['Перед боем {nm} кричал им через поле, что проткнёт жердью толстое брюхо. Жердь не понадобилась.'],
        'storm_go' => [
            '{nm} хвалится, что возьмёт город один. Старики осадили: не хвались, на рать идучи, а хвались, идучи с рати.',
        ],
        'village' => [
            'В деревне натопили баню. {nm} вспомнил, чем кончилась баня для древлянских послов у княгини Ольги, и мыться не пошёл.',
            'В деревне угощали. Кто-то вспомнил, что веселие Руси есть пити. Утром выяснилось, что пити — за наш счёт.',
        ],
        'skull' => ['{nm} обошёл лошадиный череп стороной: помнит, чем кончил князь Олег.'],
        'others' => ['Слышали, что соседей побили. У костра все сразу знают, как надо было: о чужой беде всякий хитёр.'],
        'hunt_empty' => [
            'Промышляли как Фома с Ерёмой: Ерёма упустил соболя, Фома — Ерёму.',
            'Новенькому третий день показывают, как ставить силки. {nm} говорит: скорее свинья на белку залает.',
            'Весь день по пустому лесу. {nm} поймал одну белку и отпустил: говорит, жалко, она тут одна.',
        ],
        'meet_rich' => [
            'Люди просят передать, княже: у встречных все при оружии и в справной одежде, а мы будто голые. Это они про жалованье.',
        ],
        'post_rival' => ['{nm} нацарапал на бересте записку людям {rival}: «Удавитесь». Отправить не дали.'],
    ];

    public function __construct(private readonly Chronicle $chronicle)
    {
    }

    /** @param list<array{string, int}> $people имя и здоровье, воевода первым */
    public function pick(ReportScene $scene, array $people): ?string
    {
        $n = \count($people);
        if ($n < 2 || $this->sad($scene)) {
            return null;
        }
        $c = $this->chronicle;
        $state = $c->state;
        $id = $scene->id;
        $to = $scene->to;
        $band = $scene->band;
        $silver = (int) $band->silver();
        $holder = $c->holderAt($to) === $id;
        $besieged = $this->besieged($scene);
        $now = $c->at($id, $to);
        $pos = $now->cell;
        $total = \count($scene->acts);
        $balance = $c->game->balance();
        $ctx = [];
        if ($scene->spent('осаждает столицу') > $total * 0.3) {
            $ctx[] = 'siege_att';
        }
        if ($holder && $besieged) {
            $ctx[] = 'siege_def';
        }
        if ($scene->spent('в засаде') > $total * 0.3 && !$scene->has('battle')) {
            $ctx[] = 'amb_wait';
        }
        if ($holder && !$besieged) {
            $ctx[] = 'hold';
        }
        if ($silver < $n * $balance->upkeep) {
            $ctx[] = 'poor';
        }
        if ($silver > 350) {
            $ctx[] = 'rich';
        }
        if (!$this->villageNear($scene, $pos) && Terrain::Capital !== $c->places->terrain($pos)) {
            $ctx[] = 'lost';
        }
        if ($this->any($scene, static fn (Entry $e): bool => 'sell' === $e->type && $id === $e->band() && true === $c->game->world()->villageAt($e->cell())?->isMarket() && $e->number('price') < 0.7 * $balance->furPrice)) {
            $ctx[] = 'cheap';
        }
        if ([] !== $scene->own('hire')) {
            $ctx[] = 'hire';
        }
        if ($scene->spent('лечится') > 6) {
            $ctx[] = 'heal';
        }
        if ($this->any($scene, static fn (Entry $e): bool => 'battle' === $e->type && $id === $e->int('win'))) {
            $ctx[] = 'won';
        }
        $foe = '';
        foreach ($scene->events as $e) {
            if ('battle' === $e->type && $id === $e->int('win')) {
                $loser = $e->int('win') === $e->int('att') ? $e->int('dfn') : $e->int('att');
                if ([] === $e->fallen($id) && [] !== $e->fallen($loser)) {
                    $foe = $c->genitive($loser);
                }
            }
        }
        if ('' !== $foe) {
            $ctx[] = 'won_clean';
        }
        if ($this->any($scene, static fn (Entry $e): bool => 'toll' === $e->type && $id === $e->int('to'))) {
            $ctx[] = 'toll_take';
        }
        if ($this->any($scene, static fn (Entry $e): bool => 'toll' === $e->type && $id === $e->int('frm'))) {
            $ctx[] = 'toll_pay';
        }
        if (array_sum(array_map(static fn (Entry $e): int|float => $e->number('n'), $scene->own('hunt'))) >= 10) {
            $ctx[] = 'hunt';
        }
        if ($this->any($scene, static fn (Entry $e): bool => 'hunt' === $e->type && $id === $e->band() && $e->flag('empty'))) {
            $ctx[] = 'hunt_empty';
        }
        if ($this->any($scene, static fn (Entry $e): bool => 'meet' === $e->type && $id === $e->band() && (int) $c->game->band($e->int('other'))->silver() > 1.5 * max($silver, 10))) {
            $ctx[] = 'meet_rich';
        }
        if ($scene->spent('стоит лагерем') > $total * 0.3) {
            $ctx[] = 'camp';
        }
        if ([] !== $scene->own('meet') && !$scene->has('battle')) {
            $ctx[] = 'meet';
        }
        if ($this->any($scene, static fn (Entry $e): bool => 'escaped' === $e->type && $id === $e->int('frm'))) {
            $ctx[] = 'fled';
        }
        if ($this->any($scene, static fn (Entry $e): bool => 'battle' === $e->type && $id === $e->int('dfn') && $id === $e->int('win') && 'attack' === $e->string('mode'))) {
            $ctx[] = 'won_def';
        }
        if ($scene->spent('идёт на штурм') > 0 || ($scene->spent('идёт к столице') > $total * 0.3 && $n >= 5)) {
            $ctx[] = 'storm_go';
        }
        if (Terrain::Village === $c->places->terrain($pos) && $scene->spent('лечится') + $scene->spent('нанимает') + $scene->spent('продаёт меха') > 0) {
            $ctx[] = 'village';
        }
        if (str_contains($scene->omen, 'череп')) {
            $ctx[] = 'skull';
        }
        if ($this->othersSuffered($scene)) {
            $ctx[] = 'others';
        }
        $met = [];
        foreach ($c->history->ofBand($id) as $e) {
            if ('meet' === $e->type && $id === $e->band() && $e->tick >= $to - 72 && $e->tick < $to) {
                $met[] = $e->int('other');
            }
        }
        if ([] !== $ctx) {
            if ($state->random->float() > self::SITUATIONAL_CHANCE) {
                return null;
            }
        } else {
            if ($state->random->float() > self::POST_CHANCE) {
                return null;
            }
            $ctx = [...([] === $met ? [] : ['post_rival']), 'post'];
        }
        $names = array_map(static fn (array $p): string => $p[0], \array_slice($people, 1)) ?: throw new \LogicException('Шутят, когда в дружине двое и больше.');
        $moving = self::moving(Chronicle::label($now));
        $village = $c->places->village($state->random->pick($c->game->world()->villages() ?: throw new \LogicException('В мире нет деревень.'))->cell())[2];
        $used = $state->used["joke|{$id}"] ?? [];
        $options = [];
        foreach ($ctx as $kind) {
            foreach (self::JOKES[$kind] as $joke) {
                if ((str_contains($joke, 'на санях') && !$moving) || \in_array($joke, $used, true)) {
                    continue;
                }
                $options[] = $joke;
            }
        }
        if ([] === $options) {
            return null;
        }
        $joke = $state->random->pick($options);
        $state->used["joke|{$id}"][] = $joke;

        return strtr($joke, [
            '{nm}' => $state->random->pick($names),
            '{vil}' => $village,
            '{rival}' => [] === $met ? '' : $c->genitive($met[array_key_last($met)]),
            '{foe}' => $foe,
        ]);
    }

    /** Идут — по занятию: «идёт», «несёт», «разведывает». */
    public static function moving(string $label): bool
    {
        return str_starts_with($label, 'идёт') || str_starts_with($label, 'несёт') || str_starts_with($label, 'разведывает');
    }

    /** Было горе — шутке не время. */
    private function sad(ReportScene $scene): bool
    {
        $id = $scene->id;

        return $this->any($scene, static fn (Entry $e): bool => ('danger' === $e->type && $id === $e->band() && [] !== $e->names())
            || ('battle' === $e->type && ([] !== $e->fallen($id) || $id !== $e->int('win')) && \in_array($id, [$e->int('att'), $e->int('dfn')], true))
            || (\in_array($e->type, ['desert', 'wiped', 'out', 'respawn', 'starved'], true) && $id === $e->band()));
    }

    private function besieged(ReportScene $scene): bool
    {
        foreach ($this->chronicle->game->bands() as $band) {
            if ($band->id() !== $scene->id && 'осаждает столицу' === $this->chronicle->at($band->id(), $scene->to)->activity->value) {
                return true;
            }
        }

        return false;
    }

    private function villageNear(ReportScene $scene, Cell $pos): bool
    {
        foreach ($this->chronicle->places->knownVillages($scene->id, $scene->to) as $village) {
            if ($village->cheb($pos) <= 6) {
                return true;
            }
        }

        return false;
    }

    /** У других в эти полсуток разгром или бой без нас — не на приступе. */
    private function othersSuffered(ReportScene $scene): bool
    {
        foreach ($this->chronicle->history->between($scene->from, $scene->to) as $e) {
            if ((\in_array($e->type, ['wiped', 'out'], true) && $scene->id !== $e->band())
                || ('battle' === $e->type && !\in_array($scene->id, [$e->int('att'), $e->int('dfn')], true) && 'storm' !== $e->string('mode'))) {
                return true;
            }
        }

        return false;
    }

    /** @param \Closure(Entry): bool $test */
    private function any(ReportScene $scene, \Closure $test): bool
    {
        foreach ($scene->events as $e) {
            if ($test($e)) {
                return true;
            }
        }

        return false;
    }
}

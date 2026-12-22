<?php

declare(strict_types=1);

namespace App\Season;

use App\Chronicle\Places;
use App\Entity\Band;
use App\Entity\GameState;
use App\Entity\Player;
use App\Entity\Report;
use App\Entity\Season;
use App\Entity\SeasonStatus;
use Doctrine\ORM\EntityManagerInterface;
use Poka\Engine\Engine\Game;
use Poka\Engine\Snapshot\SnapshotSerializer;

/** Справки игроку (ТЗ 6.3): последнее донесение, набросок карты, ход сезона, правила. */
final readonly class PlayerInfo
{
    public const RULES = <<<'TEXT'
        Наказ — нрав и до трёх шагов. Шаг — куда, что делать и до какого часа; для найма ещё сколько людей (1–3). Наказ вступает в силу в 21:00; не отдал — дружина идёт по вчерашнему. План идёт по кругу.

        Что можно делать и где:
        • деревня — продать меха; продать и нанять; расспросить стариков;
        • лес — промышлять; засада; застава;
        • поле, болото, клетка старой дороги — засада; застава;
        • столица — взять; осадить; держать;
        • сторона света — разведать;
        • старая дорога — идти по ней к столице.

        Сроки: до утра (8:00), до полудня (12:00), до вечера (20:00), пока не сделаем.
        Нрав: тихо — идём незаметно, от сильных уходим; твёрдо — не бежим и не платим; лихо — со слабых берём мзду, на равных нападаем.

        Сезон — 14 суток. Побеждает самый славный: слава — за столицу, победы, отнятую славу, мыт и открытия.
        TEXT;

    public const HELP = <<<'TEXT'
        /nakaz — наказ кнопками: замыслы воеводы или свой
        /наказ — наказ одной строкой, например:
        /наказ лес у Березника: промышлять; Овражье: продать, нанять 2; на северо-восток: разведать до вечера; лихо
        /report — повторить последнее донесение
        /map — набросок изведанной земли вокруг дружины
        /season — день сезона, кто держит столицу, слава первых
        /rules — правила и что где можно делать
        /join Имя — записаться в набор
        TEXT;

    private const NO_BAND = 'Твоей дружины в идущем сезоне нет. Записаться в набор: /join Имя князя.';

    public function __construct(
        private EntityManagerInterface $em,
        private HistoryRepository $history,
    ) {
    }

    public function report(Player $player): string
    {
        $band = $this->band($player);
        $report = null === $band ? null : $this->em->getRepository(Report::class)->findOneBy(['band' => $band], ['id' => 'DESC']);

        return $report?->text() ?? (null === $band ? self::NO_BAND : 'Донесений ещё не было: первое воевода пришлёт в 8:00.');
    }

    /** Последний выпуск летописи сезона. */
    public function chronicle(Player $player): string
    {
        $band = $this->band($player);
        $edition = null === $band ? null : $this->em->getRepository(Report::class)->findOneBy(['season' => $band->season(), 'band' => null], ['id' => 'DESC']);

        return $edition?->text() ?? (null === $band ? self::NO_BAND : 'Выпусков летописи ещё не было: первый выйдет в 8:00.');
    }

    /** Девять на девять клеток вокруг дружины, север сверху. */
    public function map(Player $player): string
    {
        $band = $this->band($player);
        if (null === $band) {
            return self::NO_BAND;
        }
        $game = $this->game($band->season());
        $tick = $game->clock()->tick();
        $engine = $game->band($band->number());
        $sketch = (new Places($game, $this->history->at($game, $band->season()->id(), $tick)))->sketch($engine->id(), $tick, $engine->pos());

        return implode("\n", $sketch['rows'])."\n\n".([] === $sketch['names'] ? '' : implode('; ', $sketch['names']).".\n\n").$sketch['legend'];
    }

    public function season(Player $player): string
    {
        $season = $this->band($player)?->season() ?? $this->em->getRepository(Season::class)->findOneBy(['status' => SeasonStatus::Running], ['id' => 'DESC']);
        if (null === $season) {
            return 'Сейчас ни один сезон не идёт.';
        }
        $game = $this->game($season);
        $holder = $game->world()->capital()->holderId();
        $glory = $game->bands();
        usort($glory, static fn ($a, $b): int => $b->glory()->total() <=> $a->glory()->total());
        $top = array_map(static fn ($band): string => "{$band->prince()} — {$band->glory()->total()}", \array_slice($glory, 0, 3));

        return \sprintf(
            "День %d из 14.\n%s\nСлава: %s.",
            $game->clock()->day(),
            null === $holder ? 'Столицу никто не держит.' : "Столицу держит князь {$game->band($holder)->prince()}.",
            implode(', ', $top),
        );
    }

    private function band(Player $player): ?Band
    {
        foreach ($this->em->getRepository(Band::class)->findBy(['player' => $player], ['id' => 'DESC']) as $band) {
            if (SeasonStatus::Running === $band->season()->status()) {
                return $band;
            }
        }

        return null;
    }

    private function game(Season $season): Game
    {
        $state = $this->em->find(GameState::class, $season->id()) ?? throw new \LogicException("У сезона {$season->id()} нет снимка.");

        return (new SnapshotSerializer())->fromJson($state->state());
    }
}

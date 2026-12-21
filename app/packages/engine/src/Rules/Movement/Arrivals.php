<?php

declare(strict_types=1);

namespace Poka\Engine\Rules\Movement;

use Poka\Engine\Band\Band;
use Poka\Engine\Event\EventLog;
use Poka\Engine\Event\Type\Entered;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\Rules\Capital\Discovery;
use Poka\Engine\Rules\Hazard\Dangers;
use Poka\Engine\Rules\Knowledge\Reveal;
use Poka\Engine\World\World;

/**
 * Ведёт дружины по их переходам; кто дошёл — входит в клетку: обзор, гиблое место, находка столицы.
 */
final readonly class Arrivals
{
    public function __construct(
        private World $world,
        private Reveal $reveal,
        private Dangers $dangers,
        private Discovery $discovery,
        private EventLog $events,
    ) {
    }

    /**
     * @param list<Band> $bands по возрастанию id: в гиблых местах бросают кости
     *
     * @return list<int> id тех, кто вошёл в клетку в этом тике
     */
    public function advance(array $bands, int $tick): array
    {
        $arrived = [];
        foreach ($bands as $band) {
            $transit = $band->transit()?->advance();
            if (null === $transit) {
                continue;
            }
            if (!$transit->arrived()) {
                $band->setOut($transit);
                continue;
            }
            $this->enter($band, $transit->to, $bands, $tick);
            $arrived[] = $band->id();
        }

        return $arrived;
    }

    /** @param list<Band> $bands */
    private function enter(Band $band, Cell $cell, array $bands, int $tick): void
    {
        $from = $band->pos();
        $first = !$band->knowledge()->visited($cell);
        $knownBefore = $band->knowledge()->terrains();

        $band->arrive($cell);
        $signs = $this->reveal->around($band, $bands, $tick);
        $this->events->record(new Entered(
            $tick,
            $band->id(),
            $cell,
            $from,
            $first,
            $this->world->terrain($cell),
            $band->knowledge()->priceSeen($cell)?->price,
            $signs,
            array_diff_key($band->knowledge()->terrains(), $knownBefore),
        ));
        $this->dangers->strike($band, $tick);
        if (!$band->isEmpty()) {
            $this->discovery->enter($band, $tick);
        }
    }
}

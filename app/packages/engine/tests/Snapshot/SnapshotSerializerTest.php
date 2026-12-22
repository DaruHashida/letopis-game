<?php

declare(strict_types=1);

namespace Poka\Engine\Tests\Snapshot;

use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Poka\Engine\Band\Band;
use Poka\Engine\Bot\BotStyles;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Engine\Game;
use Poka\Engine\Engine\SeasonBuilder;
use Poka\Engine\Event\GameEvent;
use Poka\Engine\Random\SeededRandom;
use Poka\Engine\Snapshot\SnapshotSerializer;

final class SnapshotSerializerTest extends TestCase
{
    private const SEED = 5045;
    private const EVERY = 50;

    #[TestDox('Сезон, прерванный снимками, идёт так же, как без них: тот же журнал и тот же итог')]
    public function testInterruptedSeasonIsTheSame(): void
    {
        $whole = self::game();
        $straight = self::journal($whole->advanceTo($whole->balance()->seasonTicks()));

        $serializer = new SnapshotSerializer();
        $game = self::game();
        $journal = [];
        while (!$game->isOver()) {
            array_push($journal, ...self::journal($game->advanceTo($game->clock()->tick() + self::EVERY)));
            $game = $serializer->fromJson($serializer->toJson($game));
        }

        self::assertSame($straight, $journal);
        self::assertSame(self::finale($whole), self::finale($game));
    }

    #[TestDox('Снимок восстановленного сезона — тот же, что у исходного')]
    public function testSnapshotRoundTrip(): void
    {
        $serializer = new SnapshotSerializer();
        $game = self::game();
        $game->advanceTo(400);

        $json = $serializer->toJson($game);

        self::assertSame($json, $serializer->toJson($serializer->fromJson($json)));
    }

    #[TestDox('Снимок другой версии не читается')]
    public function testRejectsOtherVersion(): void
    {
        $snapshot = (new SnapshotSerializer())->snapshot(self::game());
        $snapshot['version'] = SnapshotSerializer::VERSION + 1;

        $this->expectException(\UnexpectedValueException::class);
        (new SnapshotSerializer())->restore($snapshot);
    }

    #[TestDox('Чужой класс в снимке не создаётся')]
    public function testRejectsForeignClass(): void
    {
        $this->expectException(\UnexpectedValueException::class);
        (new SnapshotSerializer())->restore(['version' => SnapshotSerializer::VERSION, 'tick' => 0, 'season' => ['#' => \ArrayObject::class, 'props' => []]]);
    }

    private static function game(): Game
    {
        return SeasonBuilder::build(new Balance(), self::SEED, SeededRandom::fromSeed(45)->shuffle(BotStyles::all()));
    }

    /**
     * @param list<GameEvent> $events
     *
     * @return list<string>
     */
    private static function journal(array $events): array
    {
        return array_map(static fn (GameEvent $event): string => $event->tick().' '.$event->type()->value.' '.json_encode($event->payload(), \JSON_THROW_ON_ERROR), $events);
    }

    /** @return list<string> */
    private static function finale(Game $game): array
    {
        return [
            'победитель '.$game->winner()->id(),
            'случай '.$game->random()->int(0, 1_000_000),
            ...array_map(static fn (Band $band): string => \sprintf('%d %d %.9f %d', $band->id(), $band->glory()->total(), $band->silver(), $band->size()), $game->bands()),
        ];
    }
}

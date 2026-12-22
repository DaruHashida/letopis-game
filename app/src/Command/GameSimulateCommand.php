<?php

declare(strict_types=1);

namespace App\Command;

use Poka\Engine\Band\Band;
use Poka\Engine\Bot\BotStyle;
use Poka\Engine\Bot\BotStyles;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Engine\Game;
use Poka\Engine\Engine\SeasonBuilder;
use Poka\Engine\Random\SeededRandom;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('game:simulate', 'Прогоняет сезон ботов по сиду или много сезонов подряд с таблицей побед')]
final class GameSimulateCommand extends Command
{
    /** Мир сезона N — от сида 5000 + N, места ботов — по жребию от N, как в progon.py: иначе места связаны с картой. */
    private const WORLD_SEED = 5000;

    protected function configure(): void
    {
        $this
            ->addOption('seed', null, InputOption::VALUE_REQUIRED, 'Номер сезона', '46')
            ->addOption('seasons', null, InputOption::VALUE_REQUIRED, 'Сколько сезонов прогнать, с номерами от 0');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $seed = filter_var($input->getOption('seed'), \FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        $seasons = null === $input->getOption('seasons') ? null : filter_var($input->getOption('seasons'), \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (false === $seed || false === $seasons) {
            $io->error('Номер сезона — целое число не меньше 0, сезонов — не меньше 1.');

            return Command::INVALID;
        }

        return null === $seasons ? $this->one($io, $seed) : $this->many($io, $seasons);
    }

    private function one(SymfonyStyle $io, int $seed): int
    {
        $balance = new Balance();
        $bots = self::bots($seed);
        $game = SeasonBuilder::build($balance, self::WORLD_SEED + $seed, $bots);
        $started = hrtime(true);
        $rows = [];
        for ($day = 1; $day <= $balance->days; ++$day) {
            $rows[] = [$day, \count($game->advanceTo($day * $balance->ticksPerDay))];
        }
        $seconds = (hrtime(true) - $started) / 1e9;

        $io->table(['Сутки', 'Событий'], $rows);
        $io->table(
            ['Дружина', 'Стиль', 'Людей', 'Слава', 'Серебро'],
            array_map(static fn (Band $band): array => [
                $band->id(),
                $bots[$band->id()]->name(),
                $band->size(),
                $band->glory()->total(),
                round($band->silver(), 1),
            ], $game->bands()),
        );
        $io->success(\sprintf('Сезон %d: %d суток за %.2f с, победила дружина %d.', $seed, $balance->days, $seconds, $game->winner()->id()));

        return Command::SUCCESS;
    }

    /** Сезоны 0…N−1: победы по стилям, находка столицы, скорость и профиль тика. */
    private function many(SymfonyStyle $io, int $seasons): int
    {
        $balance = new Balance();
        $wins = array_fill_keys(array_map(static fn (BotStyle $style): string => $style->name(), BotStyles::all()), 0);
        $found = 0;
        $evening = $other = [];
        $started = hrtime(true);
        $io->progressStart($seasons);
        for ($seed = 0; $seed < $seasons; ++$seed) {
            $bots = self::bots($seed);
            $game = SeasonBuilder::build($balance, self::WORLD_SEED + $seed, $bots);
            $this->play($game, $balance, $evening, $other);
            ++$wins[$bots[$game->winner()->id()]->name()];
            $found += (int) $game->world()->capital()->isFound();
            $io->progressAdvance();
        }
        $io->progressFinish();
        $seconds = (hrtime(true) - $started) / 1e9;

        arsort($wins);
        $io->table(['Стиль', 'Побед, %'], array_map(
            static fn (string $style, int $won): array => [$style, \sprintf('%.1f', 100 * $won / $seasons)],
            array_keys($wins),
            $wins,
        ));
        $ticks = [...$evening, ...$other];
        $io->table(['Тик', 'Среднее, мс', 'Наибольшее, мс'], [
            ['вечер, наказы ботов', ...self::profile($evening)],
            ['прочие', ...self::profile($other)],
            ['все', ...self::profile($ticks)],
        ]);
        $io->success(\sprintf(
            '%d сезонов за %.1f с (%.2f с на сезон); столицу нашли в %.0f%%.',
            $seasons,
            $seconds,
            $seconds / $seasons,
            100 * $found / $seasons,
        ));

        return Command::SUCCESS;
    }

    /**
     * Сезон по тику, с замером каждого.
     *
     * @param list<float> $evening время вечерних тиков, мс
     * @param list<float> $other   время прочих тиков, мс
     */
    private function play(Game $game, Balance $balance, array &$evening, array &$other): void
    {
        for ($tick = 0; $tick < $balance->seasonTicks(); ++$tick) {
            $started = hrtime(true);
            $game->advanceTo($tick + 1);
            $ms = (hrtime(true) - $started) / 1e6;
            if (0 === $tick % $balance->ticksPerDay) {
                $evening[] = $ms;
            } else {
                $other[] = $ms;
            }
        }
    }

    /**
     * @param list<float> $ms
     *
     * @return array{string, string}
     */
    private static function profile(array $ms): array
    {
        return [\sprintf('%.3f', array_sum($ms) / max(1, \count($ms))), \sprintf('%.3f', [] === $ms ? 0.0 : max($ms))];
    }

    /** @return array<int, BotStyle> все места — боты, рассаженные по жребию от номера сезона */
    private static function bots(int $seed): array
    {
        return SeededRandom::fromSeed($seed)->shuffle(BotStyles::all());
    }
}

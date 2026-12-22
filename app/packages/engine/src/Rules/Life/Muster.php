<?php

declare(strict_types=1);

namespace Poka\Engine\Rules\Life;

use Poka\Engine\Band\Band;
use Poka\Engine\Band\Newcomers;
use Poka\Engine\Engine\Balance;
use Poka\Engine\Rules\Knowledge\Reveal;
use Poka\Engine\World\World;

/**
 * Собирает дружины к началу сезона.
 */
final readonly class Muster
{
    private const PRINCES = [
        'Федор', 'Петр', 'Андрей', 'Ждан', 'Ратмир', 'Олег', 'Глеб', 'Яромир',
        'Борис', 'Святослав', 'Игорь', 'Вадим', 'Тихон', 'Мирон', 'Лука', 'Ефим',
    ];

    public function __construct(
        private Balance $balance,
        private Newcomers $newcomers,
        private Reveal $reveal,
    ) {
    }

    /**
     * @param array<int, string> $princes id дружины → имя князя-игрока; у остальных — князья из списка
     *
     * @return list<Band> по одной на каждый старт, id — номер старта
     */
    public function gather(World $world, array $princes = []): array
    {
        $names = [];
        foreach (array_keys($world->starts()) as $id) {
            $names[$id] = $princes[$id] ?? self::PRINCES[$id];
        }
        // Имя, что взял игрок, у бота не повторяется: бот берёт первое имя из списка, которого нет ни у кого.
        $free = array_values(array_diff(self::PRINCES, $names));
        foreach ($names as $id => $name) {
            if (!isset($princes[$id]) && \in_array($name, $princes, true)) {
                $names[$id] = array_shift($free) ?? throw new \LogicException('Князей в списке не хватило.');
            }
        }
        $bands = [];
        foreach ($world->starts() as $id => $start) {
            $bands[] = new Band($id, $names[$id], $start, $this->balance->startSilver);
        }
        foreach ($bands as $band) {
            for ($i = 0; $i < $this->balance->startPeople; ++$i) {
                $band->addPerson($this->newcomers->next());
            }
            $this->reveal->around($band, $bands, 0);
        }

        return $bands;
    }
}

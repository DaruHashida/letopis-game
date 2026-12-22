<?php

declare(strict_types=1);

namespace App\Recruitment;

use App\Entity\Band;
use App\Entity\Player;
use App\Entity\Season;
use App\Entity\SeasonStatus;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Запись в сезон (ФТ-02): игрок — одна дружина в ближайшем сезоне в наборе, имя князя в сезоне не повторяется.
 */
final readonly class Recruitment
{
    /** Людей в сезоне не больше 16: на большее карта не рассчитана (правило 01). */
    public const MAX_PLAYERS = 16;

    public function __construct(private EntityManagerInterface $em)
    {
    }

    /** Игрок по Telegram: заводится при первом слове боту. */
    public function player(int $tgUserId, int $chatId, string $name): Player
    {
        $player = $this->em->getRepository(Player::class)->findOneBy(['tgUserId' => $tgUserId]);
        if (null === $player) {
            $player = new Player($tgUserId, $chatId, mb_substr($name, 0, 64));
            $this->em->persist($player);
            $this->em->flush();
        }

        return $player;
    }

    /** Ближний сезон в наборе: в него и записывают. */
    public function open(): ?Season
    {
        return $this->em->getRepository(Season::class)->findOneBy(['status' => SeasonStatus::Recruiting], ['id' => 'ASC']);
    }

    /** @return string ответ игроку */
    public function join(Player $player, string $name): string
    {
        $season = $this->open();
        if (null === $season) {
            return 'Набора сейчас нет. Когда откроется новый сезон, здесь можно будет записаться.';
        }
        $bands = $this->em->getRepository(Band::class);
        $mine = $bands->findOneBy(['season' => $season, 'player' => $player]);
        if (null !== $mine) {
            return "Ты уже в наборе: князь {$mine->princeName()}. Сезон начнётся, когда его запустят; первое донесение придёт сюда.";
        }
        $prince = PrinceName::parse($name);
        if (null === $prince) {
            return "Как зовут твоего князя? Имя — от 2 до 20 русских букв, например:\n/join Всеволод";
        }
        if (null !== $bands->findOneBy(['season' => $season, 'princeName' => $prince])) {
            return "Князь {$prince} в этом сезоне уже есть. Выбери другое имя.";
        }
        if ($bands->count(['season' => $season]) >= self::MAX_PLAYERS) {
            return 'В этом сезоне мест больше нет. Дождись следующего набора.';
        }
        $this->em->persist(new Band($season, null, $prince, player: $player));
        $this->em->flush();

        return "Князь {$prince} записан в сезон. Место на карте выпадет по жребию, когда сезон начнётся; первое донесение придёт сюда.";
    }
}

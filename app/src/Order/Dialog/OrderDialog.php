<?php

declare(strict_types=1);

namespace App\Order\Dialog;

use App\Chronicle\History;
use App\Chronicle\Places;
use App\Entity\Band;
use App\Entity\BandOrder;
use App\Entity\GameState;
use App\Entity\OrderDraft;
use App\Entity\Player;
use App\Entity\Season;
use App\Entity\SeasonStatus;
use App\Order\OrderCodec;
use App\Order\TextOrder;
use App\Telegram\BotApi;
use Doctrine\ORM\EntityManagerInterface;
use Poka\Engine\Band\Band as EngineBand;
use Poka\Engine\Engine\Game;
use Poka\Engine\Order\InvalidOrder;
use Poka\Engine\Order\Nrav;
use Poka\Engine\Order\Order;
use Poka\Engine\Order\OrderValidator;
use Poka\Engine\Snapshot\SnapshotSerializer;
use Psr\Clock\ClockInterface;

/**
 * Диалог наказа кнопками (ТЗ 6.4): весь в одном сообщении, которое переписывается; черновик — в order_draft.
 */
final readonly class OrderDialog
{
    private const TICKS_PER_DAY = 144;

    /** @var array<string, class-string<Stage>> */
    private const STAGES = [
        IdeasStage::NAME => IdeasStage::class,
        IdeaStage::NAME => IdeaStage::class,
        MenuStage::NAME => MenuStage::class,
        StepStage::NAME => StepStage::class,
        PlaceStage::NAME => PlaceStage::class,
        SideStage::NAME => SideStage::class,
        ActionStage::NAME => ActionStage::class,
        CountStage::NAME => CountStage::class,
        DeadlineStage::NAME => DeadlineStage::class,
        NravStage::NAME => NravStage::class,
        ReviewStage::NAME => ReviewStage::class,
        ConfirmedStage::NAME => ConfirmedStage::class,
    ];

    public function __construct(
        private EntityManagerInterface $em,
        private BotApi $botApi,
        private ClockInterface $clock,
    ) {
    }

    /** К каким 21:00 пойдёт наказ, отданный сейчас: номер суток сезона. */
    public static function orderDay(int $tick): int
    {
        return intdiv($tick + self::TICKS_PER_DAY - 1, self::TICKS_PER_DAY);
    }

    /** Наказ, что в силе сейчас, — вчерашний; в первые сутки — первый наказ. */
    public static function yesterday(Game $game, EngineBand $band): ?Order
    {
        return $band->plan()->order ?? $game->firstOrder($band);
    }

    /** /nakaz: черновик — новым сообщением; старые сообщения с кнопками закрываются. */
    public function open(Player $player): void
    {
        $band = $this->band($player);
        if (null === $band) {
            $this->botApi->sendMessage($player->chatId(), 'Твоей дружины в идущем сезоне нет. Записаться в набор: /join Имя князя.');

            return;
        }
        $c = $this->context($band);
        $c->draft->touch($this->clock->now());
        $this->em->flush();
        $this->send($c);
    }

    /**
     * Наказ строкой (ТЗ 6.5): разобран — показать целиком с кнопкой «Отправить»; нет — сказать, что непонятно, и дать кнопки.
     */
    public function text(Player $player, string $text): void
    {
        $band = $this->band($player);
        if (null === $band) {
            $this->botApi->sendMessage($player->chatId(), 'Твоей дружины в идущем сезоне нет. Записаться в набор: /join Имя князя.');

            return;
        }
        $c = $this->context($band);
        $order = (new TextOrder($c->view, $c->game->world()))->parse($text, Nrav::from($c->draft->nrav()));
        if (\is_string($order)) {
            $c->draft->moveTo(MenuStage::NAME);
            $c->draft->touch($this->clock->now());
            $this->em->flush();
            $screen = $this->stage(MenuStage::NAME)->screen($c);
            $this->botApi->sendMessage($player->chatId(), $order."\n\nМожно поправить строку или собрать наказ кнопками.\n\n".$screen->text, $screen->keyboard($c->draft->revision()));

            return;
        }
        $c->setSteps($order->steps);
        $c->draft->setNrav($order->nrav->value);
        $c->draft->moveTo(ReviewStage::NAME);
        $c->draft->touch($this->clock->now());
        $this->em->flush();
        $this->send($c);
    }

    /** Нажатие кнопки под сообщением диалога. */
    public function press(Player $player, int $messageId, string $callbackId, string $data): void
    {
        $band = $this->band($player);
        [$revision, $code] = explode(':', $data, 2) + [1 => ''];
        if (null === $band) {
            $this->botApi->answerCallbackQuery($callbackId, 'Этот черновик уже закрыт: сезон кончился.');

            return;
        }
        $c = $this->context($band);
        if ((string) $c->draft->revision() !== $revision) {
            $c->draft->touch($this->clock->now());
            $this->em->flush();
            $this->botApi->answerCallbackQuery($callbackId, 'Этот черновик уже закрыт');
            $this->send($c);

            return;
        }
        $next = $this->stage($c->draft->stage())->press($c, $code);
        if (null === $next) {
            $this->botApi->answerCallbackQuery($callbackId);

            return;
        }
        $answer = '';
        if (null !== $c->confirmed) {
            try {
                $this->confirm($c);
                $answer = 'Наказ принят';
            } catch (InvalidOrder $e) {
                $next = ReviewStage::NAME;
                $answer = $e->getMessage();
            }
        }
        $c->draft->moveTo($next);
        $c->draft->touch($this->clock->now());
        $this->em->flush();
        $this->botApi->answerCallbackQuery($callbackId, $answer);
        $screen = $this->stage($next)->screen($c);
        $this->botApi->editMessageText($player->chatId(), $messageId, $screen->text, $screen->keyboard($c->draft->revision()));
    }

    /** Дружина игрока в идущем сезоне. */
    private function band(Player $player): ?Band
    {
        foreach ($this->em->getRepository(Band::class)->findBy(['player' => $player], ['id' => 'DESC']) as $band) {
            if (SeasonStatus::Running === $band->season()->status()) {
                return $band;
            }
        }

        return null;
    }

    /** Мир, каким его знает дружина сейчас, и черновик к ближним 21:00: прошли 21:00 — черновик начинается заново. */
    private function context(Band $band): DialogContext
    {
        $season = $band->season();
        $game = $this->game($season);
        $engine = $game->band($band->number());
        $day = self::orderDay(max($season->tick(), $season->dueTick($this->clock->now())));
        $draft = $this->em->find(OrderDraft::class, $band);
        $yesterday = self::yesterday($game, $engine);
        $steps = OrderCodec::encode($yesterday->steps ?? []);
        $nrav = $yesterday->nrav->value ?? 'тихо';
        if (null === $draft) {
            $draft = new OrderDraft($band, $day, $steps, $nrav, MenuStage::NAME, $this->clock->now());
            $this->em->persist($draft);
        } elseif ($draft->day() !== $day) {
            $draft->restart($day, $steps, $nrav, MenuStage::NAME, [], '', $this->clock->now());
        }

        return new DialogContext($draft, $game, $engine, new Places($game, new History([], [])));
    }

    private function game(Season $season): Game
    {
        $state = $this->em->find(GameState::class, $season->id()) ?? throw new \LogicException("У сезона {$season->id()} нет снимка.");

        return (new SnapshotSerializer())->fromJson($state->state());
    }

    /** @throws InvalidOrder */
    private function confirm(DialogContext $c): void
    {
        (new OrderValidator())->check($c->order(), $c->band);
        $this->em->persist(new BandOrder($c->draft->band(), $c->draft->day(), $c->draft->steps(), $c->draft->nrav(), (string) $c->confirmed, $this->clock->now()));
    }

    private function send(DialogContext $c): void
    {
        $screen = $this->stage($c->draft->stage())->screen($c);
        $this->botApi->sendMessage($c->draft->band()->player()?->chatId() ?? throw new \LogicException('У дружины бота нет чата.'), $screen->text, $screen->keyboard($c->draft->revision()));
    }

    private function stage(string $name): Stage
    {
        $class = self::STAGES[$name] ?? throw new \LogicException("Нет шага диалога «{$name}».");

        return new $class();
    }
}

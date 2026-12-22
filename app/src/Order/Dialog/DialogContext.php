<?php

declare(strict_types=1);

namespace App\Order\Dialog;

use App\Chronicle\OrderWords;
use App\Chronicle\Places;
use App\Entity\OrderDraft;
use App\Order\OrderCodec;
use Poka\Engine\Band\Band;
use Poka\Engine\Bot\BandView;
use Poka\Engine\Engine\Game;
use Poka\Engine\Geometry\Cell;
use Poka\Engine\Order\Nrav;
use Poka\Engine\Order\Order;
use Poka\Engine\Order\OrderStep;

/** Всё, что нужно шагу диалога: черновик, дружина, как она сейчас знает мир, и итог нажатия. */
final class DialogContext
{
    /** Откуда наказ, если нажатие его отдало: замысел, свой, как вчера. */
    public ?string $confirmed = null;

    public readonly BandView $view;

    public function __construct(
        public readonly OrderDraft $draft,
        public readonly Game $game,
        public readonly Band $band,
        public readonly Places $places,
    ) {
        $this->view = new BandView($band, $game->world(), $game->balance(), $game->clock()->day());
    }

    /** @return list<OrderStep> */
    public function steps(): array
    {
        return OrderCodec::decode($this->draft->steps());
    }

    /** @param array<int, OrderStep> $steps по порядку шагов, ключи могут идти с пропусками */
    public function setSteps(array $steps): void
    {
        $this->draft->setSteps(OrderCodec::encode(array_values($steps)));
    }

    public function order(): Order
    {
        return new Order(Nrav::from($this->draft->nrav()), $this->steps());
    }

    public function orderText(): string
    {
        return [] === $this->steps()
            ? "Шагов нет: воевода сам ставит лагерь и лечит людей.\nНрав: {$this->draft->nrav()}."
            : OrderWords::order($this->places, $this->band->id(), $this->game->clock()->tick(), $this->order());
    }

    /** Наказ, что в силе сейчас, — вчерашний; в первые сутки — первый наказ. */
    public function yesterday(): ?Order
    {
        return OrderDialog::yesterday($this->game, $this->band);
    }

    /** Отдать наказ как есть. */
    public function confirm(string $source): string
    {
        $this->confirmed = $source;

        return ConfirmedStage::NAME;
    }

    /** Место словами, как его знает дружина. */
    public function place(Cell $cell): string
    {
        return $this->places->place($cell, $this->band->id(), $this->game->clock()->tick());
    }

    /** Собранный шаг встаёт в наказ: на место правленого или в конец. */
    public function commitStep(OrderStep $step): void
    {
        $steps = $this->steps();
        $steps[$this->draft->editingStep() ?? \count($steps)] = $step;
        $this->setSteps($steps);
        $this->draft->setWip(null);
        $this->draft->setEditingStep(null);
    }
}

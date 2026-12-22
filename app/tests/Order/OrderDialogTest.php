<?php

declare(strict_types=1);

namespace App\Tests\Order;

use App\Entity\BandOrder;
use App\Entity\GameState;
use App\Entity\Player;
use App\Order\Dialog\OrderDialog;
use App\Order\OrderCodec;
use App\Recruitment\Recruitment;
use App\Season\GameService;
use App\Telegram\BotApi;
use App\Telegram\Keyboard;
use App\Tests\Telegram\RecordingBotApi;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestDox;
use Poka\Engine\Engine\Game;
use Poka\Engine\Order\Action;
use Poka\Engine\Order\OrderStep;
use Poka\Engine\Snapshot\SnapshotSerializer;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\MockClock;

#[Group('integration')]
final class OrderDialogTest extends KernelTestCase
{
    private const SEED = 46;
    private const SECONDS_PER_TICK = 6;
    /** Сутки на демо-скорости: окно наказа — шесть тиков по 20 секунд. */
    private const DAY = 138 * self::SECONDS_PER_TICK + 6 * 20;
    /** 20:00 четвёртых суток, тик 570: раньше дружина этого сезона замыслов не знает — нет ни деревни, ни столицы. */
    private const EVENING = 3 * self::DAY + 138 * self::SECONDS_PER_TICK;

    private EntityManagerInterface $em;
    private RecordingBotApi $api;
    private GameService $games;
    private OrderDialog $dialog;
    private MockClock $clock;
    private Player $player;
    private int $season;
    private \DateTimeImmutable $start;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->api = new RecordingBotApi();
        self::getContainer()->set(BotApi::class, $this->api);
        $this->start = new \DateTimeImmutable('2027-01-05 21:00:00+03:00');
        $this->clock = new MockClock($this->start);
        self::getContainer()->set(ClockInterface::class, $this->clock);
        $this->em = self::service(EntityManagerInterface::class);
        $this->em->getConnection()->executeStatement('TRUNCATE game, player, outbox_message RESTART IDENTITY CASCADE');
        $this->games = self::service(GameService::class);
        $this->dialog = self::service(OrderDialog::class);
        $recruitment = self::service(Recruitment::class);
        $this->season = $this->games->open(self::SEED, self::SECONDS_PER_TICK)->id();
        $this->player = $recruitment->player(7, 7, 'Игрок');
        $recruitment->join($this->player, 'Всеволод');
        $this->games->start($this->season, $this->start);
    }

    #[TestDox('Вечером за донесением — замыслы; замысел и нрав — два нажатия, и после 21:00 дружина идёт по нему')]
    public function testIdeaInTwoPresses(): void
    {
        $this->at(self::EVENING);
        $cards = $this->lastOutbox();
        self::assertStringStartsWith('Воевода принёс замыслы на завтра — дела на день.', $cards['text']);
        self::assertDoesNotMatchRegularExpression('/\d/', (string) preg_replace('/^\d+\. /m', '', $cards['text']), 'в карточках нет чисел, кроме их номеров');

        $this->press($this->button($cards['keyboard'], 0, 0));
        $this->press($this->button($this->lastKeyboard(), 0, 1));

        $order = $this->em->getRepository(BandOrder::class)->findOneBy([]) ?? self::fail('Наказа нет.');
        self::assertSame(['замысел', 4, 'твёрдо'], [$order->source(), $order->day(), $order->nrav()]);
        self::assertStringStartsWith('Наказ принят', $this->api->edited()[1][2] ?? '');

        // Наказ движок берёт, проходя тик 21:00, — сезону надо уйти за него.
        $this->at(4 * self::DAY + 2 * self::SECONDS_PER_TICK);
        $band = $this->game()->band($this->number());
        self::assertEquals(OrderCodec::decode($order->steps()), $band->plan()?->order?->steps);
    }

    #[TestDox('Замыслы складываются в наказ по порядку: каждый — шаг; «Убрать последний» снимает шаг')]
    public function testIdeasMakeSteps(): void
    {
        $this->at(self::EVENING);
        $this->dialog->open($this->player);
        $this->press($this->find('1. Промысел'));
        $this->press($this->find('+ Взять столицу'));
        $this->press($this->find('+ Промысел'));
        $labels = array_column(array_merge(...($this->lastKeyboard() ?? self::fail('Нет кнопок.'))->rows), 0);
        self::assertSame([], preg_grep('/^\+ /', $labels), 'после трёх шагов добавлять нечего');
        $this->press($this->find('Убрать последний'));
        $this->press($this->find('Лихо'));

        $order = $this->em->getRepository(BandOrder::class)->findOneBy([]) ?? self::fail('Наказа нет.');
        self::assertSame(['замысел', 'лихо'], [$order->source(), $order->nrav()]);
        self::assertSame([Action::Hunt, Action::Take], array_map(static fn (OrderStep $step): Action => $step->action, OrderCodec::decode($order->steps())));
    }

    #[TestDox('Свой наказ по шагам: место, действие, срок, отправить')]
    public function testOwnOrderStepByStep(): void
    {
        $this->at(self::EVENING);
        $this->dialog->open($this->player);
        $this->press($this->find('Свой наказ'));
        self::assertStringStartsWith('Наказ к 21:00:', $this->lastText());

        $this->press($this->find('Новый план'));
        self::assertStringStartsWith('Шаг 1. Куда?', $this->lastText());
        $this->press($this->lastKeyboard()?->rows[0][0][1] ?? '');
        self::assertStringStartsWith('Что делать', $this->lastText());
        $this->press($this->lastKeyboard()?->rows[0][0][1] ?? '');
        self::assertSame('До какого часа?', $this->lastText());
        $this->press($this->find('До вечера'));
        self::assertStringStartsWith('Наказ целиком:', $this->lastText());
        $this->press($this->find('Отправить'));

        $order = $this->em->getRepository(BandOrder::class)->findOneBy([]) ?? self::fail('Наказа нет.');
        self::assertSame('свой', $order->source());
        self::assertCount(1, $order->steps());
        self::assertSame('вечер', $order->steps()[0]['till']);
    }

    #[TestDox('Наказ строкой: разобран — целиком с «Отправить»; непонятен — что не так и кнопки')]
    public function testTextOrder(): void
    {
        $this->at(self::EVENING);

        $this->dialog->text($this->player, 'Тридевятое: продать');
        self::assertStringStartsWith('Шаг 1 «тридевятое: продать»: не знаем такого места', $this->lastText());
        $this->find('Новый план');

        $this->dialog->text($this->player, 'столица: взять; твёрдо');
        self::assertStringStartsWith("Наказ целиком:\n1. Взять столицу\nНрав: твёрдо.", $this->lastText());
        $this->press($this->find('Отправить'));
        self::assertSame('свой', $this->em->getRepository(BandOrder::class)->findOneBy([])?->source());
    }

    #[TestDox('Кнопка из старого сообщения: «черновик уже закрыт» и свежий черновик новым сообщением')]
    public function testStaleButton(): void
    {
        $this->at(self::EVENING);
        $this->dialog->open($this->player);
        $old = $this->find('Свой наказ');
        $this->dialog->open($this->player);

        $this->press($old);

        self::assertSame('Этот черновик уже закрыт', $this->api->answered()[0][1] ?? '');
        self::assertCount(3, $this->api->sent());
        self::assertSame([], $this->api->edited());
    }

    #[TestDox('В 20:40 напоминают тем, кто наказа не отдал')]
    public function testReminder(): void
    {
        $this->at(self::EVENING + 80);

        self::assertStringStartsWith('Скоро 21:00. Наказа на завтра ты не отдал', $this->lastOutbox()['text']);
    }

    #[TestDox('Отдал наказ — напоминания нет')]
    public function testNoReminderAfterOrder(): void
    {
        $this->at(self::EVENING);
        $this->dialog->open($this->player);
        $this->press($this->find('Как вчера'));
        self::assertSame('как вчера', $this->em->getRepository(BandOrder::class)->findOneBy([])?->source());

        $this->at(self::EVENING + 80);

        self::assertStringStartsWith('Воевода принёс замыслы', $this->lastOutbox()['text']);
    }

    private function at(int $seconds): void
    {
        $this->clock->modify($this->start->modify("+{$seconds} seconds")->format(\DATE_ATOM));
        $this->games->advance($this->season, $this->clock->now());
    }

    private function press(string $data): void
    {
        $this->dialog->press($this->player, 1, 'cb', $data);
        $this->em->clear();
        $this->player = $this->em->find(Player::class, $this->player->id()) ?? throw new \LogicException('Нет игрока.');
    }

    /** @return array{text: string, keyboard: ?Keyboard} */
    private function lastOutbox(): array
    {
        /** @var array{text: string, keyboard: string|null} $row */
        $row = $this->em->getConnection()->fetchAssociative('SELECT text, keyboard FROM outbox_message ORDER BY id DESC LIMIT 1');

        return ['text' => $row['text'], 'keyboard' => null === $row['keyboard'] ? null : Keyboard::fromArray((array) json_decode($row['keyboard'], true))];
    }

    private function button(?Keyboard $keyboard, int $row, int $column): string
    {
        return $keyboard->rows[$row][$column][1] ?? '';
    }

    private function lastKeyboard(): ?Keyboard
    {
        return $this->api->lastKeyboard();
    }

    private function lastText(): string
    {
        $edited = $this->api->edited();

        return [] === $edited ? ($this->api->sent()[\count($this->api->sent()) - 1][1] ?? '') : $edited[\count($edited) - 1][2];
    }

    /** Код кнопки с этой подписью в последнем сообщении. */
    private function find(string $label): string
    {
        foreach ($this->lastKeyboard()->rows ?? [] as $row) {
            foreach ($row as [$text, $data]) {
                if ($text === $label) {
                    return $data;
                }
            }
        }
        self::fail("Нет кнопки «{$label}».");
    }

    private function game(): Game
    {
        $this->em->clear();

        return (new SnapshotSerializer())->fromJson($this->em->find(GameState::class, $this->season)?->state() ?? '');
    }

    private function number(): int
    {
        return (int) $this->em->getConnection()->fetchOne('SELECT number FROM band WHERE player_id IS NOT NULL');
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private static function service(string $class): object
    {
        $service = self::getContainer()->get($class);

        return $service instanceof $class ? $service : throw new \LogicException("Нет сервиса {$class}.");
    }
}

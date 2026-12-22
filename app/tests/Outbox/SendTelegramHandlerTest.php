<?php

declare(strict_types=1);

namespace App\Tests\Outbox;

use App\Entity\OutboxMessage;
use App\Outbox\SendTelegram;
use App\Outbox\SendTelegramHandler;
use App\Telegram\BotApi;
use App\Telegram\BotApiException;
use App\Telegram\Keyboard;
use App\Tests\Telegram\RecordingBotApi;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestDox;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

#[Group('integration')]
final class SendTelegramHandlerTest extends KernelTestCase
{
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::service(EntityManagerInterface::class);
        $this->em->getConnection()->executeStatement('TRUNCATE outbox_message RESTART IDENTITY');
    }

    #[TestDox('Строка уходит в Telegram с кнопками один раз: повторное письмо её не шлёт')]
    public function testSendsOnce(): void
    {
        $api = new RecordingBotApi();
        $id = $this->row(new Keyboard([[['Торг', 'i:1']]]));

        $this->handle($api, $id);
        $this->handle($api, $id);

        self::assertSame([[42, 'Донесение']], $api->sent());
        self::assertEquals(new Keyboard([[['Торг', 'i:1']]]), $api->lastKeyboard());
        self::assertSame('sent', $this->rowStatus($id));
    }

    #[TestDox('Бота заблокировали — строка помечена неудачной, письмо не повторяется')]
    public function testPermanentFailureIsMarked(): void
    {
        $id = $this->row();

        $this->handle(new RecordingBotApi(failure: BotApiException::refused('sendMessage', 403, 'bot was blocked')), $id);

        self::assertSame('failed', $this->rowStatus($id));
    }

    #[TestDox('Telegram недоступен — отказ уходит в очередь на повтор, строка ждёт')]
    public function testTemporaryFailureIsRetried(): void
    {
        $id = $this->row();

        try {
            $this->handle(new RecordingBotApi(failure: BotApiException::unreachable('sendMessage')), $id);
            self::fail('Ждали отказа.');
        } catch (BotApiException) {
            self::assertSame('new', $this->rowStatus($id));
            self::assertSame(1, $this->em->getConnection()->fetchOne('SELECT attempts FROM outbox_message WHERE id = ?', [$id]));
        }
    }

    private function row(?Keyboard $keyboard = null): int
    {
        $row = new OutboxMessage(42, 'Донесение', $keyboard?->toArray(), new \DateTimeImmutable());
        $this->em->persist($row);
        $this->em->flush();
        $this->em->clear();

        return $row->id() ?? throw new \LogicException('Строка без номера.');
    }

    private function handle(BotApi $api, int $id): void
    {
        (new SendTelegramHandler($this->em, $api, new NullLogger()))(new SendTelegram($id));
        $this->em->clear();
    }

    private function rowStatus(int $id): mixed
    {
        return $this->em->getConnection()->fetchOne('SELECT status FROM outbox_message WHERE id = ?', [$id]);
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

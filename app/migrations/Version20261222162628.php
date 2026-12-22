<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261222162628 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Черновик наказа: номер правки вместо номера сообщения, к каким суткам, нрав, замыслы и собираемый шаг.';
    }

    public function up(Schema $schema): void
    {
        // Черновиков до диалога наказа никто не писал: таблица пуста, и обязательные колонки встают без значений по умолчанию.
        $this->addSql('DELETE FROM order_draft');
        $this->addSql('ALTER TABLE order_draft ADD revision INT NOT NULL');
        $this->addSql('ALTER TABLE order_draft ADD nrav VARCHAR(16) NOT NULL');
        $this->addSql('ALTER TABLE order_draft ADD ideas JSONB NOT NULL');
        $this->addSql('ALTER TABLE order_draft ADD cards TEXT NOT NULL');
        $this->addSql('ALTER TABLE order_draft ADD wip JSONB DEFAULT NULL');
        $this->addSql('ALTER TABLE order_draft ADD day SMALLINT NOT NULL');
        $this->addSql('ALTER TABLE order_draft DROP message_id');
        $this->addSql('ALTER TABLE order_draft ALTER stage TYPE VARCHAR(16)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE order_draft ADD message_id BIGINT DEFAULT NULL');
        $this->addSql('ALTER TABLE order_draft DROP revision');
        $this->addSql('ALTER TABLE order_draft DROP nrav');
        $this->addSql('ALTER TABLE order_draft DROP ideas');
        $this->addSql('ALTER TABLE order_draft DROP cards');
        $this->addSql('ALTER TABLE order_draft DROP wip');
        $this->addSql('ALTER TABLE order_draft DROP day');
        $this->addSql('ALTER TABLE order_draft ALTER stage TYPE VARCHAR(32)');
    }
}

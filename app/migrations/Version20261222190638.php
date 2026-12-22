<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261222190638 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Прогоны сезонов, заказанные через API.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE simulation (status VARCHAR(16) NOT NULL, result JSONB DEFAULT NULL, finished_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL, id UUID NOT NULL, params JSONB NOT NULL, created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX simulation_status ON simulation (status)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE simulation');
    }
}

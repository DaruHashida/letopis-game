<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261222161257 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Набор в сезон: у записавшегося нет места до старта, имя князя и игрок в сезоне не повторяются.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE band ALTER number DROP NOT NULL');
        $this->addSql('CREATE UNIQUE INDEX band_prince ON band (game_id, prince_name)');
        $this->addSql('CREATE UNIQUE INDEX band_player ON band (game_id, player_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX band_prince');
        $this->addSql('DROP INDEX band_player');
        // Записи без места — из наборов, которые не начались: без них колонку можно снова сделать обязательной.
        $this->addSql('DELETE FROM band WHERE number IS NULL');
        $this->addSql('ALTER TABLE band ALTER number SET NOT NULL');
    }
}

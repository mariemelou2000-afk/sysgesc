<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228210000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'US-092 : colonnes choisies';
    }

    /** MariaDB valide chaque instruction de structure immédiatement. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE preference_colonnes (id INT AUTO_INCREMENT NOT NULL, vue VARCHAR(30) NOT NULL, colonnes JSON NOT NULL, utilisateur_id INT NOT NULL, UNIQUE INDEX UNIQ_770D4E95FB88E14FC0ADD594 (utilisateur_id, vue), INDEX IDX_770D4E95FB88E14F (utilisateur_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE preference_colonnes ADD CONSTRAINT FK_770D4E95FB88E14F FOREIGN KEY (utilisateur_id) REFERENCES utilisateur (id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE preference_colonnes DROP FOREIGN KEY FK_770D4E95FB88E14F');
        $this->addSql('DROP TABLE preference_colonnes');
    }
}

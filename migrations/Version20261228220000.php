<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228220000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'US-093 : filtres enregistrés';
    }

    /** MariaDB valide chaque instruction de structure immédiatement. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE filtre_enregistre (id INT AUTO_INCREMENT NOT NULL, nom VARCHAR(100) NOT NULL, definition JSON NOT NULL, portee VARCHAR(10) NOT NULL, cree_le DATETIME NOT NULL, utilisateur_id INT NOT NULL, INDEX IDX_93F7B2A0161EEE50 (portee), UNIQUE INDEX UNIQ_93F7B2A0FB88E14F6C6E55B5 (utilisateur_id, nom), INDEX IDX_93F7B2A0FB88E14F (utilisateur_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE filtre_enregistre ADD CONSTRAINT FK_93F7B2A0FB88E14F FOREIGN KEY (utilisateur_id) REFERENCES utilisateur (id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE filtre_enregistre DROP FOREIGN KEY FK_93F7B2A0FB88E14F');
        $this->addSql('DROP TABLE filtre_enregistre');
    }
}

<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228230000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'US-098 : exports demandés';
    }

    /** MariaDB valide chaque instruction de structure immédiatement. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE export_demande (id INT AUTO_INCREMENT NOT NULL, nombre_lignes INT DEFAULT NULL, statut VARCHAR(10) NOT NULL, fichier VARCHAR(255) DEFAULT NULL, format VARCHAR(4) NOT NULL, filtres JSON NOT NULL, colonnes JSON NOT NULL, langue VARCHAR(2) NOT NULL, droits VARCHAR(64) NOT NULL, cree_le DATETIME NOT NULL, expire_le DATETIME NOT NULL, utilisateur_id INT NOT NULL, INDEX IDX_B659FAAD5041B8B6 (expire_le), INDEX IDX_B659FAADFB88E14F (utilisateur_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE export_demande ADD CONSTRAINT FK_B659FAADFB88E14F FOREIGN KEY (utilisateur_id) REFERENCES utilisateur (id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE export_demande DROP FOREIGN KEY FK_B659FAADFB88E14F');
        $this->addSql('DROP TABLE export_demande');
    }
}

<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return "US-050 : fichiers d'import et correspondance de leurs colonnes";
    }

    /** MariaDB valide chaque instruction de structure immédiatement. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE import_lot (id INT AUTO_INCREMENT NOT NULL, fichier VARCHAR(255) NOT NULL, nom_original VARCHAR(255) NOT NULL, empreinte VARCHAR(64) NOT NULL, statut VARCHAR(10) NOT NULL, simulation TINYINT DEFAULT 1 NOT NULL, nombre_lignes INT DEFAULT 0 NOT NULL, position INT DEFAULT 0 NOT NULL, compteurs JSON NOT NULL, avertissements JSON DEFAULT NULL, termine_le DATETIME DEFAULT NULL, version_modele SMALLINT DEFAULT NULL, feuille SMALLINT NOT NULL, ligne_entetes SMALLINT NOT NULL, correspondance JSON NOT NULL, cree_le DATETIME NOT NULL, cree_par_id INT NOT NULL, INDEX IDX_9FEC899BFC29C013 (cree_par_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE import_lot ADD CONSTRAINT FK_9FEC899BFC29C013 FOREIGN KEY (cree_par_id) REFERENCES utilisateur (id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE import_lot');
    }
}

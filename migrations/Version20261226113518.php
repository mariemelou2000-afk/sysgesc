<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261226113518 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'US-002 : comptes et demandes de réinitialisation du mot de passe.';
    }

    /** MariaDB valide chaque instruction de structure immédiatement. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE demande_reinitialisation (id INT AUTO_INCREMENT NOT NULL, selector VARCHAR(20) NOT NULL, hashed_token VARCHAR(100) NOT NULL, requested_at DATETIME NOT NULL, expires_at DATETIME NOT NULL, utilisateur_id INT NOT NULL, INDEX IDX_C028A840FB88E14F (utilisateur_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE utilisateur (id INT AUTO_INCREMENT NOT NULL, email VARCHAR(180) NOT NULL, mot_de_passe VARCHAR(255) NOT NULL, langue VARCHAR(2) NOT NULL, actif TINYINT NOT NULL, echecs_connexion SMALLINT NOT NULL, verrouille_jusqu_a DATETIME DEFAULT NULL, derniere_connexion_le DATETIME DEFAULT NULL, cree_le DATETIME NOT NULL, UNIQUE INDEX UNIQ_1D1C63B3E7927C74 (email), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE demande_reinitialisation ADD CONSTRAINT FK_C028A840FB88E14F FOREIGN KEY (utilisateur_id) REFERENCES utilisateur (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE demande_reinitialisation DROP FOREIGN KEY FK_C028A840FB88E14F');
        $this->addSql('DROP TABLE demande_reinitialisation');
        $this->addSql('DROP TABLE utilisateur');
    }
}

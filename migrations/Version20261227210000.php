<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227210000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Fondateur (US-033)';
    }

    /** MariaDB valide chaque instruction de structure immédiatement. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE fondateur (id INT AUTO_INCREMENT NOT NULL, type_personne VARCHAR(10) NOT NULL, nom VARCHAR(200) DEFAULT NULL, sexe VARCHAR(1) DEFAULT NULL, profession VARCHAR(150) DEFAULT NULL, raison_sociale VARCHAR(255) DEFAULT NULL, representant_legal VARCHAR(200) DEFAULT NULL, telephone VARCHAR(30) DEFAULT NULL, email VARCHAR(180) DEFAULT NULL, adresse VARCHAR(500) DEFAULT NULL, etablissement_id INT NOT NULL, UNIQUE INDEX UNIQ_6A07D93DFF631228 (etablissement_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE fondateur ADD CONSTRAINT FK_6A07D93DFF631228 FOREIGN KEY (etablissement_id) REFERENCES etablissement (id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE fondateur DROP FOREIGN KEY FK_6A07D93DFF631228');
        $this->addSql('DROP TABLE fondateur');
    }
}

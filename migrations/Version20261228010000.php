<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228010000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return "US-030 : suppression logique d'une fiche sans matricule";
    }

    /** MariaDB valide chaque instruction de structure immédiatement. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE etablissement ADD supprime_le DATETIME DEFAULT NULL');
        $this->addSql('ALTER TABLE etablissement ADD CONSTRAINT chk_etablissement_suppression CHECK (supprime_le IS NULL OR (matricule IS NULL AND numero_ordre IS NULL))');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE etablissement DROP CONSTRAINT chk_etablissement_suppression');
        $this->addSql('ALTER TABLE etablissement DROP supprime_le');
    }
}

<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'US-068 : accès du compte établissement conditionné au statut';
    }

    /** MariaDB valide chaque instruction de structure immédiatement. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE utilisateur ADD version_session INT DEFAULT 0 NOT NULL, ADD email_verifie_le DATETIME DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE utilisateur DROP version_session, DROP email_verifie_le');
    }
}

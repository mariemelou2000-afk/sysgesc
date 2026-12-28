<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228080000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return "US-052 : graphies reconnues à l'import (remplies par app:referentiels:charger)";
    }

    /** MariaDB valide chaque instruction de structure immédiatement. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE alias_import (id INT AUTO_INCREMENT NOT NULL, liste VARCHAR(64) NOT NULL, alias_normalise VARCHAR(190) NOT NULL, cible_code VARCHAR(64) NOT NULL, note VARCHAR(500) DEFAULT NULL, UNIQUE INDEX uniq_alias_import (liste, alias_normalise), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE alias_import');
    }
}

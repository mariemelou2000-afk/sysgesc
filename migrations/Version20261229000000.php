<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261229000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Statuts écartés de la recherche de proximité, réglables dans l\'administration (RG-109)';
    }

    /** MariaDB valide chaque instruction de structure immédiatement. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE statut_etablissement ADD exclu_proximite TINYINT DEFAULT 0 NOT NULL');
        $this->addSql("UPDATE statut_etablissement SET exclu_proximite = 1 WHERE code IN ('FERME', 'CLANDESTIN')");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE statut_etablissement DROP exclu_proximite');
    }
}

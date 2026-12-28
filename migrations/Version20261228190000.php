<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228190000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'US-063 : photos validées dont l\'auteur n\'est pas encore prévenu';
    }

    /** MariaDB valide chaque instruction de structure immédiatement. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE media ADD auteur_prevenu TINYINT NOT NULL');
        // Les photos déjà examinées ne s'annoncent pas après coup.
        $this->addSql("UPDATE media SET auteur_prevenu = 1 WHERE statut <> 'EN_ATTENTE'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE media DROP auteur_prevenu');
    }
}

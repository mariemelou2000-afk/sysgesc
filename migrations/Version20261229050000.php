<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** US-080 : contenu d'un import et justificatif d'une demande effacés après leur durée de conservation. */
final class Version20261229050000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'US-080 : durées de conservation des imports et des justificatifs';
    }

    /** MariaDB valide chaque instruction de structure immédiatement. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE import_lot ADD efface_le DATETIME DEFAULT NULL');
        $this->addSql('ALTER TABLE demande_compte_etablissement ADD justificatif_efface_le DATETIME DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE import_lot DROP efface_le');
        $this->addSql('ALTER TABLE demande_compte_etablissement DROP justificatif_efface_le');
    }
}

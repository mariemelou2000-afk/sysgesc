<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228060000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return "US-046 : données imprimées de chaque version d'attestation ; US-040 : demande d'immatriculation facultative";
    }

    /** MariaDB valide chaque instruction de structure immédiatement. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE attestation_version ADD donnees JSON DEFAULT NULL');
        // Données inconnues : le document ne sera pas dit conforme.
        $this->addSql("UPDATE attestation_version SET donnees = '{}'");
        $this->addSql('ALTER TABLE attestation_version MODIFY donnees JSON NOT NULL');
        // Le chargement des listes n'ajoute que ce qui manque : il ne corrige pas une ligne déjà présente.
        $this->addSql("UPDATE type_piece SET obligatoire_validation = 0 WHERE code = 'DEMANDE_IMMATRICULATION'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("UPDATE type_piece SET obligatoire_validation = 1 WHERE code = 'DEMANDE_IMMATRICULATION'");
        $this->addSql('ALTER TABLE attestation_version DROP donnees');
    }
}

<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228020000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return "US-040 : dossier d'immatriculation";
    }

    /** MariaDB valide chaque instruction de structure immédiatement. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE dossier_immatriculation (id INT AUTO_INCREMENT NOT NULL, statut VARCHAR(20) NOT NULL, soumis_le DATETIME DEFAULT NULL, valide_le DATETIME DEFAULT NULL, motif_rejet LONGTEXT DEFAULT NULL, commentaire_interne LONGTEXT DEFAULT NULL, annee_ouverture_proposee SMALLINT DEFAULT NULL, source VARCHAR(10) NOT NULL, soumis_par_id INT DEFAULT NULL, valide_par_id INT DEFAULT NULL, etablissement_id INT NOT NULL, UNIQUE INDEX UNIQ_F145C99AFF631228 (etablissement_id), INDEX IDX_F145C99A924CB1B (soumis_par_id), INDEX IDX_F145C99A6AF12ED9 (valide_par_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE dossier_immatriculation ADD CONSTRAINT FK_F145C99A924CB1B FOREIGN KEY (soumis_par_id) REFERENCES utilisateur (id)');
        $this->addSql('ALTER TABLE dossier_immatriculation ADD CONSTRAINT FK_F145C99A6AF12ED9 FOREIGN KEY (valide_par_id) REFERENCES utilisateur (id)');
        $this->addSql('ALTER TABLE dossier_immatriculation ADD CONSTRAINT FK_F145C99AFF631228 FOREIGN KEY (etablissement_id) REFERENCES etablissement (id)');
        // Les fiches déjà créées reçoivent leur dossier.
        $this->addSql("INSERT INTO dossier_immatriculation (etablissement_id, statut, source) SELECT id, statut_dossier, 'SAISIE' FROM etablissement");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE dossier_immatriculation');
    }
}

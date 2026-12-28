<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228050000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'US-045 : attestations, versions générées et gabarits';
    }

    /** MariaDB valide chaque instruction de structure immédiatement. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE attestation (id INT AUTO_INCREMENT NOT NULL, statut VARCHAR(10) NOT NULL, numero_attestation VARCHAR(150) NOT NULL, date_attestation DATE DEFAULT NULL, ville_emission VARCHAR(100) NOT NULL, remise_le DATE DEFAULT NULL, remise_a VARCHAR(200) DEFAULT NULL, motif_annulation LONGTEXT DEFAULT NULL, annulee_le DATETIME DEFAULT NULL, jeton_verification VARCHAR(32) NOT NULL, unite_id INT DEFAULT NULL, piece_signee_id INT DEFAULT NULL, annulee_par_id INT DEFAULT NULL, etablissement_id INT NOT NULL, UNIQUE INDEX UNIQ_326EC63F40673B79 (jeton_verification), INDEX IDX_326EC63FEC4A74AB (unite_id), INDEX IDX_326EC63F68C722C7 (piece_signee_id), INDEX IDX_326EC63F1D95B04C (annulee_par_id), INDEX IDX_326EC63FFF631228 (etablissement_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE attestation_version (id INT AUTO_INCREMENT NOT NULL, fichier_docx VARCHAR(255) NOT NULL, nom VARCHAR(255) NOT NULL, empreinte VARCHAR(64) NOT NULL, numero_attestation VARCHAR(150) NOT NULL, date_attestation DATE DEFAULT NULL, numero INT NOT NULL, matricule VARCHAR(20) NOT NULL, genere_le DATETIME NOT NULL, attestation_id INT NOT NULL, gabarit_id INT DEFAULT NULL, genere_par_id INT NOT NULL, UNIQUE INDEX uniq_attestation_version (attestation_id, numero), INDEX IDX_D16B5C127EDC5B38 (attestation_id), INDEX IDX_D16B5C128B339010 (gabarit_id), INDEX IDX_D16B5C129DEC084D (genere_par_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE gabarit_attestation (id INT AUTO_INCREMENT NOT NULL, actif TINYINT NOT NULL, fichier_docx VARCHAR(255) NOT NULL, nom_original VARCHAR(255) NOT NULL, empreinte VARCHAR(64) NOT NULL, secteur VARCHAR(10) NOT NULL, version INT NOT NULL, cree_le DATETIME NOT NULL, direction_id INT NOT NULL, cree_par_id INT NOT NULL, UNIQUE INDEX uniq_gabarit_version (direction_id, secteur, version), INDEX IDX_22C9C29EAF73D997 (direction_id), INDEX IDX_22C9C29EFC29C013 (cree_par_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE attestation ADD CONSTRAINT FK_326EC63FEC4A74AB FOREIGN KEY (unite_id) REFERENCES unite_organisationnelle (id)');
        $this->addSql('ALTER TABLE attestation ADD CONSTRAINT FK_326EC63F68C722C7 FOREIGN KEY (piece_signee_id) REFERENCES piece_jointe (id)');
        $this->addSql('ALTER TABLE attestation ADD CONSTRAINT FK_326EC63F1D95B04C FOREIGN KEY (annulee_par_id) REFERENCES utilisateur (id)');
        $this->addSql('ALTER TABLE attestation ADD CONSTRAINT FK_326EC63FFF631228 FOREIGN KEY (etablissement_id) REFERENCES etablissement (id)');
        $this->addSql('ALTER TABLE attestation_version ADD CONSTRAINT FK_D16B5C127EDC5B38 FOREIGN KEY (attestation_id) REFERENCES attestation (id)');
        $this->addSql('ALTER TABLE attestation_version ADD CONSTRAINT FK_D16B5C128B339010 FOREIGN KEY (gabarit_id) REFERENCES gabarit_attestation (id)');
        $this->addSql('ALTER TABLE attestation_version ADD CONSTRAINT FK_D16B5C129DEC084D FOREIGN KEY (genere_par_id) REFERENCES utilisateur (id)');
        $this->addSql('ALTER TABLE gabarit_attestation ADD CONSTRAINT FK_22C9C29EAF73D997 FOREIGN KEY (direction_id) REFERENCES direction (id)');
        $this->addSql('ALTER TABLE gabarit_attestation ADD CONSTRAINT FK_22C9C29EFC29C013 FOREIGN KEY (cree_par_id) REFERENCES utilisateur (id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE attestation_version');
        $this->addSql('DROP TABLE attestation');
        $this->addSql('DROP TABLE gabarit_attestation');
    }
}

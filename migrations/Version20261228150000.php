<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'US-067 : demandes manuelles de compte';
    }

    /** MariaDB valide chaque instruction de structure immédiatement. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE demande_compte_etablissement (id INT AUTO_INCREMENT NOT NULL, statut VARCHAR(20) NOT NULL, matricule_saisi VARCHAR(60) NOT NULL, nom_saisi VARCHAR(200) NOT NULL, chef_saisi VARCHAR(200) NOT NULL, reference_ouverture_saisie VARCHAR(150) NOT NULL, demandeur_nom VARCHAR(100) NOT NULL, demandeur_prenom VARCHAR(100) DEFAULT NULL, demandeur_email VARCHAR(180) NOT NULL, demandeur_telephone VARCHAR(30) NOT NULL, langue VARCHAR(2) NOT NULL, fichier VARCHAR(255) NOT NULL, nom_original VARCHAR(255) NOT NULL, taille INT NOT NULL, mime VARCHAR(100) NOT NULL, empreinte VARCHAR(64) NOT NULL, traite_le DATETIME DEFAULT NULL, motif VARCHAR(500) DEFAULT NULL, ip VARCHAR(45) DEFAULT NULL, cree_le DATETIME NOT NULL, traite_par_id INT DEFAULT NULL, etablissement_id INT NOT NULL, INDEX IDX_A5431B9E564F0BFAF820231 (statut, cree_le), INDEX IDX_A5431B9167FABE8 (traite_par_id), INDEX IDX_A5431B9FF631228 (etablissement_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE demande_compte_etablissement ADD CONSTRAINT FK_A5431B9167FABE8 FOREIGN KEY (traite_par_id) REFERENCES utilisateur (id)');
        $this->addSql('ALTER TABLE demande_compte_etablissement ADD CONSTRAINT FK_A5431B9FF631228 FOREIGN KEY (etablissement_id) REFERENCES etablissement (id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE demande_compte_etablissement DROP FOREIGN KEY FK_A5431B9167FABE8');
        $this->addSql('ALTER TABLE demande_compte_etablissement DROP FOREIGN KEY FK_A5431B9FF631228');
        $this->addSql('DROP TABLE demande_compte_etablissement');
    }
}

<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'US-030 : fiche établissement et natures techniques.';
    }

    /** MariaDB valide chaque instruction de structure immédiatement. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE etablissement (id INT AUTO_INCREMENT NOT NULL, ville VARCHAR(150) DEFAULT NULL, chefferie VARCHAR(150) DEFAULT NULL, adresse VARCHAR(500) DEFAULT NULL, telephone VARCHAR(30) DEFAULT NULL, email VARCHAR(180) DEFAULT NULL, site_web VARCHAR(255) DEFAULT NULL, titre_propriete VARCHAR(255) DEFAULT NULL, superficie_m2 INT DEFAULT NULL, statut_depuis DATE NOT NULL, raison_autre VARCHAR(500) DEFAULT NULL, matricule VARCHAR(20) DEFAULT NULL, numero_ordre SMALLINT DEFAULT NULL, statut_dossier VARCHAR(20) NOT NULL, modifie_le DATETIME NOT NULL, nom VARCHAR(255) NOT NULL, cree_le DATETIME NOT NULL, branche_id INT DEFAULT NULL, direction_creation_id INT NOT NULL, direction_courante_id INT NOT NULL, sous_systeme_id INT DEFAULT NULL, cycle_id INT DEFAULT NULL, mode_fonctionnement_id INT DEFAULT NULL, regime_id INT DEFAULT NULL, arrondissement_id INT DEFAULT NULL, zone_id INT DEFAULT NULL, statut_id INT NOT NULL, raison_non_fonctionnel_id INT DEFAULT NULL, modifie_par_id INT DEFAULT NULL, type_enseignement_id INT NOT NULL, ordre_id INT NOT NULL, cree_par_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_20FD592C12B2DC9C (matricule), UNIQUE INDEX UNIQ_20FD592CDC26B9F4 (numero_ordre), INDEX IDX_20FD592CACFEF8809291498C9DDF9A9E (direction_courante_id, ordre_id, branche_id), INDEX IDX_20FD592C51F9FA7B (statut_dossier), INDEX IDX_20FD592C6C6E55B5 (nom), INDEX IDX_20FD592C9DDF9A9E (branche_id), INDEX IDX_20FD592CC8882422 (direction_creation_id), INDEX IDX_20FD592CACFEF880 (direction_courante_id), INDEX IDX_20FD592CD21722C4 (sous_systeme_id), INDEX IDX_20FD592C5EC1162 (cycle_id), INDEX IDX_20FD592C7B22FC78 (mode_fonctionnement_id), INDEX IDX_20FD592C35E7D534 (regime_id), INDEX IDX_20FD592C407DBC11 (arrondissement_id), INDEX IDX_20FD592C9F2C3FAB (zone_id), INDEX IDX_20FD592CF6203804 (statut_id), INDEX IDX_20FD592CB25A7FD9 (raison_non_fonctionnel_id), INDEX IDX_20FD592C553B2554 (modifie_par_id), INDEX IDX_20FD592C5CD8AF54 (type_enseignement_id), INDEX IDX_20FD592C9291498C (ordre_id), INDEX IDX_20FD592CFC29C013 (cree_par_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE etablissement_nature (etablissement_id INT NOT NULL, nature_technique_id INT NOT NULL, INDEX IDX_7BE15421FF631228 (etablissement_id), INDEX IDX_7BE1542173E2D9B3 (nature_technique_id), PRIMARY KEY (etablissement_id, nature_technique_id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE etablissement ADD CONSTRAINT FK_20FD592C9DDF9A9E FOREIGN KEY (branche_id) REFERENCES branche (id)');
        $this->addSql('ALTER TABLE etablissement ADD CONSTRAINT FK_20FD592CC8882422 FOREIGN KEY (direction_creation_id) REFERENCES direction (id)');
        $this->addSql('ALTER TABLE etablissement ADD CONSTRAINT FK_20FD592CACFEF880 FOREIGN KEY (direction_courante_id) REFERENCES direction (id)');
        $this->addSql('ALTER TABLE etablissement ADD CONSTRAINT FK_20FD592CD21722C4 FOREIGN KEY (sous_systeme_id) REFERENCES sous_systeme (id)');
        $this->addSql('ALTER TABLE etablissement ADD CONSTRAINT FK_20FD592C5EC1162 FOREIGN KEY (cycle_id) REFERENCES cycle (id)');
        $this->addSql('ALTER TABLE etablissement ADD CONSTRAINT FK_20FD592C7B22FC78 FOREIGN KEY (mode_fonctionnement_id) REFERENCES mode_fonctionnement (id)');
        $this->addSql('ALTER TABLE etablissement ADD CONSTRAINT FK_20FD592C35E7D534 FOREIGN KEY (regime_id) REFERENCES regime (id)');
        $this->addSql('ALTER TABLE etablissement ADD CONSTRAINT FK_20FD592C407DBC11 FOREIGN KEY (arrondissement_id) REFERENCES arrondissement (id)');
        $this->addSql('ALTER TABLE etablissement ADD CONSTRAINT FK_20FD592C9F2C3FAB FOREIGN KEY (zone_id) REFERENCES zone (id)');
        $this->addSql('ALTER TABLE etablissement ADD CONSTRAINT FK_20FD592CF6203804 FOREIGN KEY (statut_id) REFERENCES statut_etablissement (id)');
        $this->addSql('ALTER TABLE etablissement ADD CONSTRAINT FK_20FD592CB25A7FD9 FOREIGN KEY (raison_non_fonctionnel_id) REFERENCES raison_non_fonctionnel (id)');
        $this->addSql('ALTER TABLE etablissement ADD CONSTRAINT FK_20FD592C553B2554 FOREIGN KEY (modifie_par_id) REFERENCES utilisateur (id)');
        $this->addSql('ALTER TABLE etablissement ADD CONSTRAINT FK_20FD592C5CD8AF54 FOREIGN KEY (type_enseignement_id) REFERENCES type_enseignement (id)');
        $this->addSql('ALTER TABLE etablissement ADD CONSTRAINT FK_20FD592C9291498C FOREIGN KEY (ordre_id) REFERENCES ordre (id)');
        $this->addSql('ALTER TABLE etablissement ADD CONSTRAINT FK_20FD592CFC29C013 FOREIGN KEY (cree_par_id) REFERENCES utilisateur (id)');
        $this->addSql('ALTER TABLE etablissement_nature ADD CONSTRAINT FK_7BE15421FF631228 FOREIGN KEY (etablissement_id) REFERENCES etablissement (id)');
        $this->addSql('ALTER TABLE etablissement_nature ADD CONSTRAINT FK_7BE1542173E2D9B3 FOREIGN KEY (nature_technique_id) REFERENCES nature_technique (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE utilisateur ADD CONSTRAINT FK_1D1C63B3FF631228 FOREIGN KEY (etablissement_id) REFERENCES etablissement (id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE etablissement DROP FOREIGN KEY FK_20FD592C9DDF9A9E');
        $this->addSql('ALTER TABLE etablissement DROP FOREIGN KEY FK_20FD592CC8882422');
        $this->addSql('ALTER TABLE etablissement DROP FOREIGN KEY FK_20FD592CACFEF880');
        $this->addSql('ALTER TABLE etablissement DROP FOREIGN KEY FK_20FD592CD21722C4');
        $this->addSql('ALTER TABLE etablissement DROP FOREIGN KEY FK_20FD592C5EC1162');
        $this->addSql('ALTER TABLE etablissement DROP FOREIGN KEY FK_20FD592C7B22FC78');
        $this->addSql('ALTER TABLE etablissement DROP FOREIGN KEY FK_20FD592C35E7D534');
        $this->addSql('ALTER TABLE etablissement DROP FOREIGN KEY FK_20FD592C407DBC11');
        $this->addSql('ALTER TABLE etablissement DROP FOREIGN KEY FK_20FD592C9F2C3FAB');
        $this->addSql('ALTER TABLE etablissement DROP FOREIGN KEY FK_20FD592CF6203804');
        $this->addSql('ALTER TABLE etablissement DROP FOREIGN KEY FK_20FD592CB25A7FD9');
        $this->addSql('ALTER TABLE etablissement DROP FOREIGN KEY FK_20FD592C553B2554');
        $this->addSql('ALTER TABLE etablissement DROP FOREIGN KEY FK_20FD592C5CD8AF54');
        $this->addSql('ALTER TABLE etablissement DROP FOREIGN KEY FK_20FD592C9291498C');
        $this->addSql('ALTER TABLE etablissement DROP FOREIGN KEY FK_20FD592CFC29C013');
        $this->addSql('ALTER TABLE etablissement_nature DROP FOREIGN KEY FK_7BE15421FF631228');
        $this->addSql('ALTER TABLE etablissement_nature DROP FOREIGN KEY FK_7BE1542173E2D9B3');
        $this->addSql('ALTER TABLE utilisateur DROP FOREIGN KEY FK_1D1C63B3FF631228');
        $this->addSql('DROP TABLE etablissement');
        $this->addSql('DROP TABLE etablissement_nature');
    }
}

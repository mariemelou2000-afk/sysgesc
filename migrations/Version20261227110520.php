<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227110520 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'US-020 : identité, périmètres et unité des comptes.';
    }

    /** MariaDB valide chaque instruction de structure immédiatement. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE perimetre_utilisateur (id INT AUTO_INCREMENT NOT NULL, secteur VARCHAR(10) DEFAULT NULL, global_lecture TINYINT NOT NULL, utilisateur_id INT NOT NULL, direction_id INT DEFAULT NULL, branche_id INT DEFAULT NULL, INDEX IDX_F03FFAF3FB88E14F (utilisateur_id), INDEX IDX_F03FFAF3AF73D997 (direction_id), INDEX IDX_F03FFAF39DDF9A9E (branche_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE unite_organisationnelle (id INT AUTO_INCREMENT NOT NULL, code VARCHAR(64) NOT NULL, libelle_fr VARCHAR(255) NOT NULL, libelle_en VARCHAR(255) DEFAULT NULL, actif TINYINT DEFAULT 1 NOT NULL, rang INT DEFAULT 0 NOT NULL, initial TINYINT DEFAULT 0 NOT NULL, a_verifier TINYINT DEFAULT 0 NOT NULL, note LONGTEXT DEFAULT NULL, sigle VARCHAR(40) DEFAULT NULL, secteur VARCHAR(10) DEFAULT NULL, parent_id INT DEFAULT NULL, direction_id INT NOT NULL, UNIQUE INDEX UNIQ_86C3C7D377153098 (code), INDEX IDX_86C3C7D3727ACA70 (parent_id), INDEX IDX_86C3C7D3AF73D997 (direction_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE perimetre_utilisateur ADD CONSTRAINT FK_F03FFAF3FB88E14F FOREIGN KEY (utilisateur_id) REFERENCES utilisateur (id)');
        $this->addSql('ALTER TABLE perimetre_utilisateur ADD CONSTRAINT FK_F03FFAF3AF73D997 FOREIGN KEY (direction_id) REFERENCES direction (id)');
        $this->addSql('ALTER TABLE perimetre_utilisateur ADD CONSTRAINT FK_F03FFAF39DDF9A9E FOREIGN KEY (branche_id) REFERENCES branche (id)');
        $this->addSql('ALTER TABLE unite_organisationnelle ADD CONSTRAINT FK_86C3C7D3727ACA70 FOREIGN KEY (parent_id) REFERENCES unite_organisationnelle (id)');
        $this->addSql('ALTER TABLE unite_organisationnelle ADD CONSTRAINT FK_86C3C7D3AF73D997 FOREIGN KEY (direction_id) REFERENCES direction (id)');
        $this->addSql('ALTER TABLE utilisateur ADD nom VARCHAR(100) NOT NULL DEFAULT \'\', ADD prenom VARCHAR(100) DEFAULT NULL, ADD telephone VARCHAR(30) DEFAULT NULL, ADD suspendu_manuellement TINYINT NOT NULL, ADD motif_suspension VARCHAR(500) DEFAULT NULL, ADD peut_deleguer TINYINT NOT NULL, ADD peut_gerer_referentiels TINYINT NOT NULL, ADD etablissement_id INT DEFAULT NULL, ADD unite_id INT DEFAULT NULL, ADD cree_par_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE utilisateur ADD CONSTRAINT FK_1D1C63B3EC4A74AB FOREIGN KEY (unite_id) REFERENCES unite_organisationnelle (id)');
        $this->addSql('ALTER TABLE utilisateur ADD CONSTRAINT FK_1D1C63B3FC29C013 FOREIGN KEY (cree_par_id) REFERENCES utilisateur (id)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_1D1C63B3FF631228 ON utilisateur (etablissement_id)');
        $this->addSql('CREATE INDEX IDX_1D1C63B3EC4A74AB ON utilisateur (unite_id)');
        $this->addSql('CREATE INDEX IDX_1D1C63B3FC29C013 ON utilisateur (cree_par_id)');
        // Le nom devient obligatoire : les comptes existants reçoivent leur adresse, à corriger à l'écran.
        $this->addSql('UPDATE utilisateur SET nom = LEFT(email, 100)');
        $this->addSql('ALTER TABLE utilisateur MODIFY nom VARCHAR(100) NOT NULL');
        $this->addSql("ALTER TABLE utilisateur ADD CONSTRAINT chk_utilisateur_etablissement CHECK ((role = 'ETABLISSEMENT') = (etablissement_id IS NOT NULL))");
        // Global lecture : sur tout, donc sans direction. Sinon la direction est obligatoire.
        $this->addSql('ALTER TABLE perimetre_utilisateur ADD CONSTRAINT chk_perimetre_utilisateur CHECK (global_lecture = (direction_id IS NULL) AND (global_lecture = 0 OR (secteur IS NULL AND branche_id IS NULL)))');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE utilisateur DROP FOREIGN KEY FK_1D1C63B3EC4A74AB');
        $this->addSql('ALTER TABLE perimetre_utilisateur DROP FOREIGN KEY FK_F03FFAF3FB88E14F');
        $this->addSql('ALTER TABLE perimetre_utilisateur DROP FOREIGN KEY FK_F03FFAF3AF73D997');
        $this->addSql('ALTER TABLE perimetre_utilisateur DROP FOREIGN KEY FK_F03FFAF39DDF9A9E');
        $this->addSql('ALTER TABLE unite_organisationnelle DROP FOREIGN KEY FK_86C3C7D3727ACA70');
        $this->addSql('ALTER TABLE unite_organisationnelle DROP FOREIGN KEY FK_86C3C7D3AF73D997');
        $this->addSql('DROP TABLE perimetre_utilisateur');
        $this->addSql('DROP TABLE unite_organisationnelle');
        $this->addSql('ALTER TABLE utilisateur DROP FOREIGN KEY FK_1D1C63B3FC29C013');
        $this->addSql('DROP INDEX UNIQ_1D1C63B3FF631228 ON utilisateur');
        $this->addSql('DROP INDEX IDX_1D1C63B3EC4A74AB ON utilisateur');
        $this->addSql('DROP INDEX IDX_1D1C63B3FC29C013 ON utilisateur');
        $this->addSql('ALTER TABLE utilisateur DROP CONSTRAINT chk_utilisateur_etablissement');
        $this->addSql('ALTER TABLE utilisateur DROP nom, DROP prenom, DROP telephone, DROP suspendu_manuellement, DROP motif_suspension, DROP peut_deleguer, DROP peut_gerer_referentiels, DROP etablissement_id, DROP unite_id, DROP cree_par_id');
    }
}

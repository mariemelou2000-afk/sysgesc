<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261226160000 extends AbstractMigration
{
    private const array TABLES = [
        'arrondissement',
        'branche',
        'categorie_media',
        'codification_version',
        'commodite',
        'cycle',
        'delegation_referentiel',
        'departement',
        'direction',
        'famille_niveau',
        'liste_diverse',
        'mode_fonctionnement',
        'nature_technique',
        'niveau',
        'option_niveau',
        'ordre',
        'raison_non_fonctionnel',
        'regime',
        'region',
        'regle_code_type',
        'sequence_matricule',
        'sous_systeme',
        'specialite',
        'specialite_nature',
        'statut_etablissement',
        'type_acte',
        'type_enseignement',
        'type_enseignement_famille',
        'type_extension',
        'type_local',
        'type_piece',
        'zone',
    ];

    public function getDescription(): string
    {
        return 'US-010 : référentiels, codes du matricule et séquence.';
    }

    /** MariaDB valide chaque instruction de structure immédiatement. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE codification_version (id INT AUTO_INCREMENT NOT NULL, numero INT NOT NULL, commentaire LONGTEXT DEFAULT NULL, cree_le DATETIME NOT NULL, cree_par_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_32F003C1F55AE19E (numero), INDEX IDX_32F003C1FC29C013 (cree_par_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE regle_code_type (id INT AUTO_INCREMENT NOT NULL, note LONGTEXT DEFAULT NULL, signature_natures VARCHAR(255) NOT NULL, code_matricule VARCHAR(2) NOT NULL, type_enseignement_id INT NOT NULL, UNIQUE INDEX UNIQ_1A0FBAE8BEF7A4A4 (code_matricule), UNIQUE INDEX uniq_regle_code_type (type_enseignement_id, signature_natures), INDEX IDX_1A0FBAE85CD8AF54 (type_enseignement_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE sequence_matricule (id INT NOT NULL, derniere_valeur SMALLINT NOT NULL, initialisee TINYINT DEFAULT 0 NOT NULL, initialisee_le DATETIME DEFAULT NULL, origine VARCHAR(10) DEFAULT NULL, motif LONGTEXT DEFAULT NULL, initialisee_par_id INT DEFAULT NULL, INDEX IDX_B9EBDD95647D9C80 (initialisee_par_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE arrondissement (id INT AUTO_INCREMENT NOT NULL, code VARCHAR(64) NOT NULL, libelle_fr VARCHAR(255) NOT NULL, libelle_en VARCHAR(255) DEFAULT NULL, actif TINYINT DEFAULT 1 NOT NULL, rang INT DEFAULT 0 NOT NULL, initial TINYINT DEFAULT 0 NOT NULL, a_verifier TINYINT DEFAULT 0 NOT NULL, note LONGTEXT DEFAULT NULL, code_matricule VARCHAR(3) DEFAULT NULL, departement_id INT NOT NULL, UNIQUE INDEX UNIQ_3A3B64C477153098 (code), UNIQUE INDEX UNIQ_3A3B64C4BEF7A4A4 (code_matricule), INDEX IDX_3A3B64C4CCF9E01E (departement_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE branche (id INT AUTO_INCREMENT NOT NULL, code VARCHAR(64) NOT NULL, libelle_fr VARCHAR(255) NOT NULL, libelle_en VARCHAR(255) DEFAULT NULL, actif TINYINT DEFAULT 1 NOT NULL, rang INT DEFAULT 0 NOT NULL, initial TINYINT DEFAULT 0 NOT NULL, a_verifier TINYINT DEFAULT 0 NOT NULL, note LONGTEXT DEFAULT NULL, type_enseignement_id INT NOT NULL, UNIQUE INDEX UNIQ_6269F1B477153098 (code), INDEX IDX_6269F1B45CD8AF54 (type_enseignement_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE categorie_media (id INT AUTO_INCREMENT NOT NULL, code VARCHAR(64) NOT NULL, libelle_fr VARCHAR(255) NOT NULL, libelle_en VARCHAR(255) DEFAULT NULL, actif TINYINT DEFAULT 1 NOT NULL, rang INT DEFAULT 0 NOT NULL, initial TINYINT DEFAULT 0 NOT NULL, a_verifier TINYINT DEFAULT 0 NOT NULL, note LONGTEXT DEFAULT NULL, `unique` TINYINT DEFAULT 0 NOT NULL, UNIQUE INDEX UNIQ_9F544CDC77153098 (code), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE commodite (id INT AUTO_INCREMENT NOT NULL, code VARCHAR(64) NOT NULL, libelle_fr VARCHAR(255) NOT NULL, libelle_en VARCHAR(255) DEFAULT NULL, actif TINYINT DEFAULT 1 NOT NULL, rang INT DEFAULT 0 NOT NULL, initial TINYINT DEFAULT 0 NOT NULL, a_verifier TINYINT DEFAULT 0 NOT NULL, note LONGTEXT DEFAULT NULL, liste VARCHAR(64) DEFAULT NULL, type_valeur VARCHAR(10) NOT NULL, UNIQUE INDEX UNIQ_4A8C733B77153098 (code), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE cycle (id INT AUTO_INCREMENT NOT NULL, code VARCHAR(64) NOT NULL, libelle_fr VARCHAR(255) NOT NULL, libelle_en VARCHAR(255) DEFAULT NULL, actif TINYINT DEFAULT 1 NOT NULL, rang INT DEFAULT 0 NOT NULL, initial TINYINT DEFAULT 0 NOT NULL, a_verifier TINYINT DEFAULT 0 NOT NULL, note LONGTEXT DEFAULT NULL, code_matricule VARCHAR(2) NOT NULL, UNIQUE INDEX UNIQ_B086D19377153098 (code), UNIQUE INDEX UNIQ_B086D193BEF7A4A4 (code_matricule), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE delegation_referentiel (id INT AUTO_INCREMENT NOT NULL, actif TINYINT DEFAULT 0 NOT NULL, direction_id INT NOT NULL, famille_niveau_id INT NOT NULL, UNIQUE INDEX uniq_delegation_referentiel (direction_id, famille_niveau_id), INDEX IDX_8082EC7AAF73D997 (direction_id), INDEX IDX_8082EC7A2B166797 (famille_niveau_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE departement (id INT AUTO_INCREMENT NOT NULL, code VARCHAR(64) NOT NULL, libelle_fr VARCHAR(255) NOT NULL, libelle_en VARCHAR(255) DEFAULT NULL, actif TINYINT DEFAULT 1 NOT NULL, rang INT DEFAULT 0 NOT NULL, initial TINYINT DEFAULT 0 NOT NULL, a_verifier TINYINT DEFAULT 0 NOT NULL, note LONGTEXT DEFAULT NULL, code_matricule VARCHAR(2) DEFAULT NULL, region_id INT NOT NULL, UNIQUE INDEX UNIQ_C1765B6377153098 (code), UNIQUE INDEX UNIQ_C1765B63BEF7A4A4 (code_matricule), INDEX IDX_C1765B6398260155 (region_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE direction (id INT AUTO_INCREMENT NOT NULL, code VARCHAR(64) NOT NULL, libelle_fr VARCHAR(255) NOT NULL, libelle_en VARCHAR(255) DEFAULT NULL, actif TINYINT DEFAULT 1 NOT NULL, rang INT DEFAULT 0 NOT NULL, initial TINYINT DEFAULT 0 NOT NULL, a_verifier TINYINT DEFAULT 0 NOT NULL, note LONGTEXT DEFAULT NULL, UNIQUE INDEX UNIQ_3E4AD1B377153098 (code), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE famille_niveau (id INT AUTO_INCREMENT NOT NULL, code VARCHAR(64) NOT NULL, libelle_fr VARCHAR(255) NOT NULL, libelle_en VARCHAR(255) DEFAULT NULL, actif TINYINT DEFAULT 1 NOT NULL, rang INT DEFAULT 0 NOT NULL, initial TINYINT DEFAULT 0 NOT NULL, a_verifier TINYINT DEFAULT 0 NOT NULL, note LONGTEXT DEFAULT NULL, UNIQUE INDEX UNIQ_2DA288DF77153098 (code), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE liste_diverse (id INT AUTO_INCREMENT NOT NULL, libelle_fr VARCHAR(255) NOT NULL, libelle_en VARCHAR(255) DEFAULT NULL, actif TINYINT DEFAULT 1 NOT NULL, rang INT DEFAULT 0 NOT NULL, initial TINYINT DEFAULT 0 NOT NULL, a_verifier TINYINT DEFAULT 0 NOT NULL, note LONGTEXT DEFAULT NULL, liste VARCHAR(64) NOT NULL, code VARCHAR(64) NOT NULL, UNIQUE INDEX uniq_liste_diverse_code (liste, code), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE mode_fonctionnement (id INT AUTO_INCREMENT NOT NULL, code VARCHAR(64) NOT NULL, libelle_fr VARCHAR(255) NOT NULL, libelle_en VARCHAR(255) DEFAULT NULL, actif TINYINT DEFAULT 1 NOT NULL, rang INT DEFAULT 0 NOT NULL, initial TINYINT DEFAULT 0 NOT NULL, a_verifier TINYINT DEFAULT 0 NOT NULL, note LONGTEXT DEFAULT NULL, code_matricule VARCHAR(1) NOT NULL, UNIQUE INDEX UNIQ_CE7CF8CC77153098 (code), UNIQUE INDEX UNIQ_CE7CF8CCBEF7A4A4 (code_matricule), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE nature_technique (id INT AUTO_INCREMENT NOT NULL, code VARCHAR(64) NOT NULL, libelle_fr VARCHAR(255) NOT NULL, libelle_en VARCHAR(255) DEFAULT NULL, actif TINYINT DEFAULT 1 NOT NULL, rang INT DEFAULT 0 NOT NULL, initial TINYINT DEFAULT 0 NOT NULL, a_verifier TINYINT DEFAULT 0 NOT NULL, note LONGTEXT DEFAULT NULL, UNIQUE INDEX UNIQ_CA7A298077153098 (code), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE niveau (id INT AUTO_INCREMENT NOT NULL, code VARCHAR(64) NOT NULL, libelle_fr VARCHAR(255) NOT NULL, libelle_en VARCHAR(255) DEFAULT NULL, actif TINYINT DEFAULT 1 NOT NULL, rang INT DEFAULT 0 NOT NULL, initial TINYINT DEFAULT 0 NOT NULL, a_verifier TINYINT DEFAULT 0 NOT NULL, note LONGTEXT DEFAULT NULL, cycle_numero SMALLINT DEFAULT NULL, sous_systeme_id INT DEFAULT NULL, famille_niveau_id INT NOT NULL, UNIQUE INDEX UNIQ_4BDFF36B77153098 (code), INDEX IDX_4BDFF36BD21722C4 (sous_systeme_id), INDEX IDX_4BDFF36B2B166797 (famille_niveau_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE option_niveau (id INT AUTO_INCREMENT NOT NULL, code VARCHAR(64) NOT NULL, libelle_fr VARCHAR(255) NOT NULL, libelle_en VARCHAR(255) DEFAULT NULL, actif TINYINT DEFAULT 1 NOT NULL, rang INT DEFAULT 0 NOT NULL, initial TINYINT DEFAULT 0 NOT NULL, a_verifier TINYINT DEFAULT 0 NOT NULL, note LONGTEXT DEFAULT NULL, niveau_id INT DEFAULT NULL, famille_niveau_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_88FF1BC77153098 (code), INDEX IDX_88FF1BCB3E9C81 (niveau_id), INDEX IDX_88FF1BC2B166797 (famille_niveau_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE ordre (id INT AUTO_INCREMENT NOT NULL, code VARCHAR(64) NOT NULL, libelle_fr VARCHAR(255) NOT NULL, libelle_en VARCHAR(255) DEFAULT NULL, actif TINYINT DEFAULT 1 NOT NULL, rang INT DEFAULT 0 NOT NULL, initial TINYINT DEFAULT 0 NOT NULL, a_verifier TINYINT DEFAULT 0 NOT NULL, note LONGTEXT DEFAULT NULL, secteur VARCHAR(10) NOT NULL, code_matricule VARCHAR(1) NOT NULL, UNIQUE INDEX UNIQ_737992C977153098 (code), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE raison_non_fonctionnel (id INT AUTO_INCREMENT NOT NULL, code VARCHAR(64) NOT NULL, libelle_fr VARCHAR(255) NOT NULL, libelle_en VARCHAR(255) DEFAULT NULL, actif TINYINT DEFAULT 1 NOT NULL, rang INT DEFAULT 0 NOT NULL, initial TINYINT DEFAULT 0 NOT NULL, a_verifier TINYINT DEFAULT 0 NOT NULL, note LONGTEXT DEFAULT NULL, UNIQUE INDEX UNIQ_8C7C2B9577153098 (code), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE regime (id INT AUTO_INCREMENT NOT NULL, code VARCHAR(64) NOT NULL, libelle_fr VARCHAR(255) NOT NULL, libelle_en VARCHAR(255) DEFAULT NULL, actif TINYINT DEFAULT 1 NOT NULL, rang INT DEFAULT 0 NOT NULL, initial TINYINT DEFAULT 0 NOT NULL, a_verifier TINYINT DEFAULT 0 NOT NULL, note LONGTEXT DEFAULT NULL, UNIQUE INDEX UNIQ_AA864A7C77153098 (code), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE region (id INT AUTO_INCREMENT NOT NULL, code VARCHAR(64) NOT NULL, libelle_fr VARCHAR(255) NOT NULL, libelle_en VARCHAR(255) DEFAULT NULL, actif TINYINT DEFAULT 1 NOT NULL, rang INT DEFAULT 0 NOT NULL, initial TINYINT DEFAULT 0 NOT NULL, a_verifier TINYINT DEFAULT 0 NOT NULL, note LONGTEXT DEFAULT NULL, code_stat_excel VARCHAR(10) DEFAULT NULL, code_matricule VARCHAR(1) NOT NULL, UNIQUE INDEX UNIQ_F62F17677153098 (code), UNIQUE INDEX UNIQ_F62F176BEF7A4A4 (code_matricule), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE sous_systeme (id INT AUTO_INCREMENT NOT NULL, code VARCHAR(64) NOT NULL, libelle_fr VARCHAR(255) NOT NULL, libelle_en VARCHAR(255) DEFAULT NULL, actif TINYINT DEFAULT 1 NOT NULL, rang INT DEFAULT 0 NOT NULL, initial TINYINT DEFAULT 0 NOT NULL, a_verifier TINYINT DEFAULT 0 NOT NULL, note LONGTEXT DEFAULT NULL, code_matricule VARCHAR(1) NOT NULL, UNIQUE INDEX UNIQ_B67015AE77153098 (code), UNIQUE INDEX UNIQ_B67015AEBEF7A4A4 (code_matricule), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE specialite (id INT AUTO_INCREMENT NOT NULL, code VARCHAR(64) NOT NULL, libelle_fr VARCHAR(255) NOT NULL, libelle_en VARCHAR(255) DEFAULT NULL, actif TINYINT DEFAULT 1 NOT NULL, rang INT DEFAULT 0 NOT NULL, initial TINYINT DEFAULT 0 NOT NULL, a_verifier TINYINT DEFAULT 0 NOT NULL, note LONGTEXT DEFAULT NULL, acronyme_en VARCHAR(30) DEFAULT NULL, famille_excel VARCHAR(30) DEFAULT NULL, acronyme_fr VARCHAR(30) NOT NULL, UNIQUE INDEX UNIQ_E7D6FCC177153098 (code), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE specialite_nature (specialite_id INT NOT NULL, nature_technique_id INT NOT NULL, INDEX IDX_DCCDB012195E0F0 (specialite_id), INDEX IDX_DCCDB0173E2D9B3 (nature_technique_id), PRIMARY KEY (specialite_id, nature_technique_id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE statut_etablissement (id INT AUTO_INCREMENT NOT NULL, code VARCHAR(64) NOT NULL, libelle_fr VARCHAR(255) NOT NULL, libelle_en VARCHAR(255) DEFAULT NULL, actif TINYINT DEFAULT 1 NOT NULL, rang INT DEFAULT 0 NOT NULL, initial TINYINT DEFAULT 0 NOT NULL, a_verifier TINYINT DEFAULT 0 NOT NULL, note LONGTEXT DEFAULT NULL, defaut_creation TINYINT DEFAULT 0 NOT NULL, selectionnable_creation TINYINT DEFAULT 0 NOT NULL, raison_requise TINYINT DEFAULT 0 NOT NULL, UNIQUE INDEX UNIQ_963407A377153098 (code), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE type_acte (id INT AUTO_INCREMENT NOT NULL, code VARCHAR(64) NOT NULL, libelle_fr VARCHAR(255) NOT NULL, libelle_en VARCHAR(255) DEFAULT NULL, actif TINYINT DEFAULT 1 NOT NULL, rang INT DEFAULT 0 NOT NULL, initial TINYINT DEFAULT 0 NOT NULL, a_verifier TINYINT DEFAULT 0 NOT NULL, note LONGTEXT DEFAULT NULL, obligatoire_immatriculation TINYINT DEFAULT 0 NOT NULL, UNIQUE INDEX UNIQ_49CBD62E77153098 (code), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE type_enseignement (id INT AUTO_INCREMENT NOT NULL, code VARCHAR(64) NOT NULL, libelle_fr VARCHAR(255) NOT NULL, libelle_en VARCHAR(255) DEFAULT NULL, actif TINYINT DEFAULT 1 NOT NULL, rang INT DEFAULT 0 NOT NULL, initial TINYINT DEFAULT 0 NOT NULL, a_verifier TINYINT DEFAULT 0 NOT NULL, note LONGTEXT DEFAULT NULL, necessite_natures TINYINT DEFAULT 0 NOT NULL, necessite_branche TINYINT DEFAULT 0 NOT NULL, direction_id INT NOT NULL, UNIQUE INDEX UNIQ_8C90AAC977153098 (code), INDEX IDX_8C90AAC9AF73D997 (direction_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE type_enseignement_famille (type_enseignement_id INT NOT NULL, famille_niveau_id INT NOT NULL, INDEX IDX_BF7988825CD8AF54 (type_enseignement_id), INDEX IDX_BF7988822B166797 (famille_niveau_id), PRIMARY KEY (type_enseignement_id, famille_niveau_id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE type_extension (id INT AUTO_INCREMENT NOT NULL, code VARCHAR(64) NOT NULL, libelle_fr VARCHAR(255) NOT NULL, libelle_en VARCHAR(255) DEFAULT NULL, actif TINYINT DEFAULT 1 NOT NULL, rang INT DEFAULT 0 NOT NULL, initial TINYINT DEFAULT 0 NOT NULL, a_verifier TINYINT DEFAULT 0 NOT NULL, note LONGTEXT DEFAULT NULL, effet VARCHAR(30) NOT NULL, UNIQUE INDEX UNIQ_2B717C6777153098 (code), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE type_local (id INT AUTO_INCREMENT NOT NULL, code VARCHAR(64) NOT NULL, libelle_fr VARCHAR(255) NOT NULL, libelle_en VARCHAR(255) DEFAULT NULL, actif TINYINT DEFAULT 1 NOT NULL, rang INT DEFAULT 0 NOT NULL, initial TINYINT DEFAULT 0 NOT NULL, a_verifier TINYINT DEFAULT 0 NOT NULL, note LONGTEXT DEFAULT NULL, groupe VARCHAR(64) DEFAULT NULL, UNIQUE INDEX UNIQ_85DA0F1F77153098 (code), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE type_piece (id INT AUTO_INCREMENT NOT NULL, code VARCHAR(64) NOT NULL, libelle_fr VARCHAR(255) NOT NULL, libelle_en VARCHAR(255) DEFAULT NULL, actif TINYINT DEFAULT 1 NOT NULL, rang INT DEFAULT 0 NOT NULL, initial TINYINT DEFAULT 0 NOT NULL, a_verifier TINYINT DEFAULT 0 NOT NULL, note LONGTEXT DEFAULT NULL, obligatoire_validation TINYINT DEFAULT 0 NOT NULL, UNIQUE INDEX UNIQ_4AC68CD477153098 (code), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE zone (id INT AUTO_INCREMENT NOT NULL, code VARCHAR(64) NOT NULL, libelle_fr VARCHAR(255) NOT NULL, libelle_en VARCHAR(255) DEFAULT NULL, actif TINYINT DEFAULT 1 NOT NULL, rang INT DEFAULT 0 NOT NULL, initial TINYINT DEFAULT 0 NOT NULL, a_verifier TINYINT DEFAULT 0 NOT NULL, note LONGTEXT DEFAULT NULL, UNIQUE INDEX UNIQ_A0EBC00777153098 (code), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE codification_version ADD CONSTRAINT FK_32F003C1FC29C013 FOREIGN KEY (cree_par_id) REFERENCES utilisateur (id)');
        $this->addSql('ALTER TABLE regle_code_type ADD CONSTRAINT FK_1A0FBAE85CD8AF54 FOREIGN KEY (type_enseignement_id) REFERENCES type_enseignement (id)');
        $this->addSql('ALTER TABLE sequence_matricule ADD CONSTRAINT FK_B9EBDD95647D9C80 FOREIGN KEY (initialisee_par_id) REFERENCES utilisateur (id)');
        $this->addSql('ALTER TABLE arrondissement ADD CONSTRAINT FK_3A3B64C4CCF9E01E FOREIGN KEY (departement_id) REFERENCES departement (id)');
        $this->addSql('ALTER TABLE branche ADD CONSTRAINT FK_6269F1B45CD8AF54 FOREIGN KEY (type_enseignement_id) REFERENCES type_enseignement (id)');
        $this->addSql('ALTER TABLE delegation_referentiel ADD CONSTRAINT FK_8082EC7AAF73D997 FOREIGN KEY (direction_id) REFERENCES direction (id)');
        $this->addSql('ALTER TABLE delegation_referentiel ADD CONSTRAINT FK_8082EC7A2B166797 FOREIGN KEY (famille_niveau_id) REFERENCES famille_niveau (id)');
        $this->addSql('ALTER TABLE departement ADD CONSTRAINT FK_C1765B6398260155 FOREIGN KEY (region_id) REFERENCES region (id)');
        $this->addSql('ALTER TABLE niveau ADD CONSTRAINT FK_4BDFF36BD21722C4 FOREIGN KEY (sous_systeme_id) REFERENCES sous_systeme (id)');
        $this->addSql('ALTER TABLE niveau ADD CONSTRAINT FK_4BDFF36B2B166797 FOREIGN KEY (famille_niveau_id) REFERENCES famille_niveau (id)');
        $this->addSql('ALTER TABLE option_niveau ADD CONSTRAINT FK_88FF1BCB3E9C81 FOREIGN KEY (niveau_id) REFERENCES niveau (id)');
        $this->addSql('ALTER TABLE option_niveau ADD CONSTRAINT FK_88FF1BC2B166797 FOREIGN KEY (famille_niveau_id) REFERENCES famille_niveau (id)');
        $this->addSql('ALTER TABLE specialite_nature ADD CONSTRAINT FK_DCCDB012195E0F0 FOREIGN KEY (specialite_id) REFERENCES specialite (id)');
        $this->addSql('ALTER TABLE specialite_nature ADD CONSTRAINT FK_DCCDB0173E2D9B3 FOREIGN KEY (nature_technique_id) REFERENCES nature_technique (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE type_enseignement ADD CONSTRAINT FK_8C90AAC9AF73D997 FOREIGN KEY (direction_id) REFERENCES direction (id)');
        $this->addSql('ALTER TABLE type_enseignement_famille ADD CONSTRAINT FK_BF7988825CD8AF54 FOREIGN KEY (type_enseignement_id) REFERENCES type_enseignement (id)');
        $this->addSql('ALTER TABLE type_enseignement_famille ADD CONSTRAINT FK_BF7988822B166797 FOREIGN KEY (famille_niveau_id) REFERENCES famille_niveau (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE option_niveau ADD CONSTRAINT chk_option_niveau_portee CHECK ((niveau_id IS NULL) <> (famille_niveau_id IS NULL))');
        $this->addSql('ALTER TABLE sequence_matricule ADD CONSTRAINT chk_sequence_matricule CHECK (id = 1 AND derniere_valeur BETWEEN 0 AND 9999)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('SET FOREIGN_KEY_CHECKS = 0');
        foreach (self::TABLES as $table) {
            $this->addSql("DROP TABLE $table");
        }
        $this->addSql('SET FOREIGN_KEY_CHECKS = 1');
    }
}

<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228040000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'US-042 : matricule immuable et historique des corrections exceptionnelles';
    }

    /** MariaDB valide chaque instruction de structure immédiatement. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE matricule_historique (id INT AUTO_INCREMENT NOT NULL, ancien_matricule VARCHAR(20) NOT NULL, nouveau_matricule VARCHAR(20) NOT NULL, motif LONGTEXT NOT NULL, cree_le DATETIME NOT NULL, etablissement_id INT NOT NULL, cree_par_id INT NOT NULL, INDEX IDX_40D8F78DFF631228 (etablissement_id), INDEX IDX_40D8F78DFC29C013 (cree_par_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE matricule_historique ADD CONSTRAINT FK_40D8F78DFF631228 FOREIGN KEY (etablissement_id) REFERENCES etablissement (id)');
        $this->addSql('ALTER TABLE matricule_historique ADD CONSTRAINT FK_40D8F78DFC29C013 FOREIGN KEY (cree_par_id) REFERENCES utilisateur (id)');
        $this->addSql("CREATE TRIGGER matricule_historique_non_modifiable BEFORE UPDATE ON matricule_historique FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'L''historique du matricule est non modifiable'");
        $this->addSql("CREATE TRIGGER matricule_historique_non_supprimable BEFORE DELETE ON matricule_historique FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'L''historique du matricule est non supprimable'");
        // Seule exception : la dernière correction inscrite annonce exactement ce changement (docs/12, 27/12/2026).
        // Une correction appliquée ne sert plus : l'ancien matricule n'est alors plus celui de la fiche.
        // BINARY : la comparaison ordinaire ignore les majuscules et les espaces de fin.
        $this->addSql(<<<'SQL'
            CREATE TRIGGER etablissement_matricule_immuable BEFORE UPDATE ON etablissement FOR EACH ROW
            IF OLD.matricule IS NOT NULL
                AND (NOT (BINARY NEW.matricule <=> BINARY OLD.matricule)
                    OR NOT (NEW.numero_ordre <=> OLD.numero_ordre)
                    OR NOT (NEW.annee_ouverture_matricule <=> OLD.annee_ouverture_matricule)
                    OR NOT (NEW.matricule_instantane <=> OLD.matricule_instantane)
                    OR NOT (NEW.codification_version_id <=> OLD.codification_version_id))
                AND (NOT (NEW.numero_ordre <=> OLD.numero_ordre)
                    OR NOT EXISTS (
                        SELECT 1 FROM matricule_historique h
                        WHERE h.id = (SELECT MAX(d.id) FROM matricule_historique d WHERE d.etablissement_id = OLD.id)
                            AND BINARY h.ancien_matricule = BINARY OLD.matricule AND BINARY h.nouveau_matricule = BINARY NEW.matricule))
            THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Le matricule est immuable';
            END IF
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TRIGGER etablissement_matricule_non_supprimable BEFORE DELETE ON etablissement FOR EACH ROW
            IF OLD.matricule IS NOT NULL
            THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Un établissement immatriculé ne peut pas être supprimé';
            END IF
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException("L'historique du matricule ne doit pas être perdu.");
    }
}

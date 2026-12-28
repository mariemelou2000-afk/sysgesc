<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228070000 extends AbstractMigration
{
    /** Vrai si un des champs figés à l'attribution change. BINARY : la comparaison ordinaire ignore les majuscules et les espaces de fin. */
    private const string CHANGEMENT = <<<'SQL'
        (NOT (BINARY NEW.matricule <=> BINARY OLD.matricule)
            OR NOT (NEW.numero_ordre <=> OLD.numero_ordre)
            OR NOT (NEW.annee_ouverture_matricule <=> OLD.annee_ouverture_matricule)
            OR NOT (NEW.matricule_instantane <=> OLD.matricule_instantane)
            OR NOT (NEW.codification_version_id <=> OLD.codification_version_id))
        SQL;
    /** La dernière correction inscrite annonce exactement ce changement (docs/12, 27/12/2026). */
    private const string CORRECTION = <<<'SQL'
        ((NEW.numero_ordre <=> OLD.numero_ordre) AND EXISTS (
            SELECT 1 FROM matricule_historique h
            WHERE h.id = (SELECT MAX(d.id) FROM matricule_historique d WHERE d.etablissement_id = OLD.id)
                AND BINARY h.ancien_matricule = BINARY OLD.matricule AND BINARY h.nouveau_matricule = BINARY NEW.matricule))
        SQL;
    /** Matricule importé non conforme, lisible depuis la correction d'un code : une seule fois (docs/12, 28/12/2026). */
    private const string RELECTURE = <<<'SQL'
        (OLD.matricule_importe = 1 AND OLD.matricule_conforme = 0 AND NEW.matricule_conforme = 1 AND OLD.numero_ordre IS NULL
            AND BINARY NEW.matricule <=> BINARY OLD.matricule AND NEW.codification_version_id <=> OLD.codification_version_id)
        SQL;

    public function getDescription(): string
    {
        return "US-051 : matricules hérités, conformes ou non ; US-042 : exception de relecture du trigger d'immuabilité";
    }

    /** MariaDB valide chaque instruction de structure immédiatement. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE etablissement ADD matricule_importe TINYINT DEFAULT 0 NOT NULL, ADD matricule_conforme TINYINT DEFAULT NULL');
        $this->addSql('UPDATE etablissement SET matricule_conforme = 1 WHERE matricule IS NOT NULL');
        // OR REPLACE : la protection ne tombe à aucun moment.
        $this->trigger('NOT (NEW.matricule_importe <=> OLD.matricule_importe)
                OR (NOT (NEW.matricule_conforme <=> OLD.matricule_conforme) AND NOT '.self::RELECTURE.')
                OR ('.self::CHANGEMENT.' AND NOT '.self::CORRECTION.' AND NOT '.self::RELECTURE.')');
    }

    public function down(Schema $schema): void
    {
        $this->trigger(self::CHANGEMENT.' AND NOT '.self::CORRECTION);
        $this->addSql('ALTER TABLE etablissement DROP matricule_importe, DROP matricule_conforme');
    }

    private function trigger(string $refus): void
    {
        $this->addSql(<<<SQL
            CREATE OR REPLACE TRIGGER etablissement_matricule_immuable BEFORE UPDATE ON etablissement FOR EACH ROW
            IF OLD.matricule IS NOT NULL AND ($refus)
            THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Le matricule est immuable';
            END IF
            SQL);
    }
}

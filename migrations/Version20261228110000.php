<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228110000 extends AbstractMigration
{
    /** Vrai si un des champs figés à l'attribution change. BINARY : la comparaison ordinaire ignore les majuscules et les espaces de fin. */
    private const string CHANGEMENT = <<<'SQL'
        (NOT (BINARY NEW.matricule <=> BINARY OLD.matricule)
            OR NOT (NEW.numero_ordre <=> OLD.numero_ordre)
            OR NOT (NEW.annee_ouverture_matricule <=> OLD.annee_ouverture_matricule)
            OR NOT (NEW.matricule_instantane <=> OLD.matricule_instantane)
            OR NOT (NEW.codification_version_id <=> OLD.codification_version_id))
        SQL;
    /** La dernière correction inscrite annonce exactement ce changement ; le numéro d'ordre ne bouge que pour un matricule importé. */
    private const string CORRECTION = <<<'SQL'
        (((NEW.numero_ordre <=> OLD.numero_ordre) OR %s) AND EXISTS (
            SELECT 1 FROM matricule_historique h
            WHERE h.id = (SELECT MAX(d.id) FROM matricule_historique d WHERE d.etablissement_id = OLD.id)
                AND BINARY h.ancien_matricule = BINARY OLD.matricule AND BINARY h.nouveau_matricule = BINARY NEW.matricule))
        SQL;
    /** Matricule importé non conforme, lisible depuis la correction d'un code : une seule fois. */
    private const string RELECTURE = <<<'SQL'
        (OLD.matricule_importe = 1 AND OLD.matricule_conforme = 0 AND NEW.matricule_conforme = 1 AND OLD.numero_ordre IS NULL
            AND BINARY NEW.matricule <=> BINARY OLD.matricule AND NEW.codification_version_id <=> OLD.codification_version_id)
        SQL;

    public function getDescription(): string
    {
        return "US-042 : correction d'un matricule importé mal recopié, numéro d'ordre compris";
    }

    /** MariaDB valide chaque instruction de structure immédiatement. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $importe = \sprintf(self::CORRECTION, 'OLD.matricule_importe = 1');
        $this->trigger("AND NOT (OLD.matricule_importe = 1 AND $importe)", $importe);
    }

    public function down(Schema $schema): void
    {
        $this->trigger('', \sprintf(self::CORRECTION, 'FALSE'));
    }

    /** OR REPLACE : la protection ne tombe à aucun moment. */
    private function trigger(string $conformite, string $correction): void
    {
        $this->addSql(\sprintf(<<<'SQL'
            CREATE OR REPLACE TRIGGER etablissement_matricule_immuable BEFORE UPDATE ON etablissement FOR EACH ROW
            IF OLD.matricule IS NOT NULL AND (
                NOT (NEW.matricule_importe <=> OLD.matricule_importe)
                OR (NOT (NEW.matricule_conforme <=> OLD.matricule_conforme) AND NOT %1$s %2$s)
                OR (%3$s AND NOT %4$s AND NOT %1$s))
            THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Le matricule est immuable';
            END IF
            SQL, self::RELECTURE, $conformite, self::CHANGEMENT, $correction));
    }
}

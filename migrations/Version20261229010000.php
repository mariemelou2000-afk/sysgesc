<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261229010000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'RG-10 : matricule définitif dès le dépôt d\'une attestation signée, même par correction exceptionnelle';
    }

    /** MariaDB valide chaque instruction de structure immédiatement. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        // S'ajoute à etablissement_matricule_immuable, qui laisse passer une correction inscrite dans l'historique.
        $this->addSql(<<<'SQL'
            CREATE OR REPLACE TRIGGER etablissement_matricule_signe BEFORE UPDATE ON etablissement FOR EACH ROW
            IF OLD.matricule IS NOT NULL AND NOT (BINARY NEW.matricule <=> BINARY OLD.matricule)
                AND EXISTS (SELECT 1 FROM attestation a WHERE a.etablissement_id = OLD.id AND a.piece_signee_id IS NOT NULL)
            THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Le matricule est immuable : attestation signee';
            END IF
            SQL);
        // Retirer le scan rouvrirait la correction ; en déposer un meilleur reste possible.
        $this->addSql(<<<'SQL'
            CREATE OR REPLACE TRIGGER attestation_scan_conserve BEFORE UPDATE ON attestation FOR EACH ROW
            IF OLD.piece_signee_id IS NOT NULL AND NEW.piece_signee_id IS NULL
            THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Le scan signe ne se retire pas';
            END IF
            SQL);
        $this->addSql(<<<'SQL'
            CREATE OR REPLACE TRIGGER attestation_signee_non_supprimable BEFORE DELETE ON attestation FOR EACH ROW
            IF OLD.piece_signee_id IS NOT NULL
            THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Une attestation signee ne se supprime pas';
            END IF
            SQL);
    }

    public function down(Schema $schema): void
    {
        foreach (['etablissement_matricule_signe', 'attestation_scan_conserve', 'attestation_signee_non_supprimable'] as $trigger) {
            $this->addSql("DROP TRIGGER $trigger");
        }
    }
}

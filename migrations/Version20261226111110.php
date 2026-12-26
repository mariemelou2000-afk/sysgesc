<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261226111110 extends AbstractMigration
{
    public function getDescription(): string
    {
        return "US-003 : journal d'audit, protégé contre la modification et la suppression.";
    }

    /** MariaDB valide chaque instruction de structure immédiatement. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE journal_audit (id BIGINT AUTO_INCREMENT NOT NULL, action VARCHAR(20) NOT NULL, entite VARCHAR(64) NOT NULL, entite_id VARCHAR(64) NOT NULL, avant JSON DEFAULT NULL, apres JSON DEFAULT NULL, utilisateur_id INT DEFAULT NULL, ip VARCHAR(45) DEFAULT NULL, cree_le DATETIME NOT NULL, INDEX idx_journal_audit_entite (entite, entite_id), INDEX idx_journal_audit_cree_le (cree_le), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql("CREATE TRIGGER journal_audit_non_modifiable BEFORE UPDATE ON journal_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Le journal d''audit est non modifiable'");
        $this->addSql("CREATE TRIGGER journal_audit_non_supprimable BEFORE DELETE ON journal_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Le journal d''audit est non supprimable'");
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException("Le journal d'audit ne doit pas être détruit.");
    }
}

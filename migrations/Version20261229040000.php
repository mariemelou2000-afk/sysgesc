<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** US-070, US-071 : l'historique des extensions et des transferts ne se réécrit pas, même hors de l'application. */
final class Version20261229040000 extends AbstractMigration
{
    private const array NATURES = ['INSERT' => 'NEW', 'UPDATE' => 'OLD', 'DELETE' => 'OLD'];

    public function getDescription(): string
    {
        return 'Extensions appliquées et transferts de direction définitifs en base';
    }

    /** MariaDB valide chaque instruction de structure immédiatement. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        foreach (['UPDATE' => 'modifiable', 'DELETE' => 'supprimable'] as $action => $suffixe) {
            $this->addSql("CREATE OR REPLACE TRIGGER acte_applique_non_$suffixe BEFORE $action ON acte FOR EACH ROW IF OLD.applique = 1 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Une extension appliquee est definitive'; END IF");
            $this->addSql("CREATE OR REPLACE TRIGGER transfert_direction_non_$suffixe BEFORE $action ON transfert_direction FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Un transfert de direction est definitif'");
        }
        // Les natures ajoutées font partie de l'acte.
        foreach (self::NATURES as $action => $ligne) {
            $this->addSql('CREATE OR REPLACE TRIGGER acte_nature_definitive_'.strtolower($action)." BEFORE $action ON acte_nature FOR EACH ROW IF EXISTS (SELECT 1 FROM acte a WHERE a.id = $ligne.acte_id AND a.applique = 1) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Une extension appliquee est definitive'; END IF");
        }
    }

    public function down(Schema $schema): void
    {
        foreach (['modifiable', 'supprimable'] as $suffixe) {
            $this->addSql("DROP TRIGGER acte_applique_non_$suffixe");
            $this->addSql("DROP TRIGGER transfert_direction_non_$suffixe");
        }
        foreach (array_keys(self::NATURES) as $action) {
            $this->addSql('DROP TRIGGER acte_nature_definitive_'.strtolower($action));
        }
    }
}

<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261226190000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'US-017 : séquence du matricule non initialisée, que la base empêche de redescendre.';
    }

    /** MariaDB valide chaque instruction de structure immédiatement. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('INSERT INTO sequence_matricule (id, derniere_valeur, initialisee) VALUES (1, 0, 0)');
        $this->addSql(<<<'SQL'
            CREATE TRIGGER sequence_matricule_croissante BEFORE UPDATE ON sequence_matricule FOR EACH ROW
            IF NEW.derniere_valeur < OLD.derniere_valeur
                OR NEW.initialisee < OLD.initialisee
                OR (NEW.derniere_valeur > OLD.derniere_valeur AND NEW.initialisee = 0)
            THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'La séquence du matricule ne peut que monter, une fois initialisée';
            END IF
            SQL);
        $this->addSql("CREATE TRIGGER sequence_matricule_non_supprimable BEFORE DELETE ON sequence_matricule FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'La séquence du matricule est non supprimable'");
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('La séquence du matricule ne doit pas être perdue.');
    }
}

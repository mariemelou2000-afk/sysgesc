<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return "US-053 : lignes d'import et leur résultat ; origine d'une écriture dans le journal d'audit";
    }

    /** MariaDB valide chaque instruction de structure immédiatement. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE import_ligne (id INT AUTO_INCREMENT NOT NULL, matricule VARCHAR(100) DEFAULT NULL, resultat VARCHAR(12) DEFAULT NULL, erreurs JSON DEFAULT NULL, avertissements JSON DEFAULT NULL, changements JSON DEFAULT NULL, homonyme VARCHAR(32) DEFAULT NULL, numero_ordre SMALLINT DEFAULT NULL, creer_quand_meme TINYINT DEFAULT 0 NOT NULL, rang INT NOT NULL, numero_ligne INT NOT NULL, donnees JSON NOT NULL, etablissement_id INT DEFAULT NULL, lot_id INT NOT NULL, INDEX idx_import_ligne_matricule (lot_id, matricule), INDEX idx_import_ligne_homonyme (lot_id, homonyme), INDEX idx_import_ligne_numero (lot_id, numero_ordre), UNIQUE INDEX uniq_import_ligne (lot_id, rang), INDEX IDX_BAA5744DFF631228 (etablissement_id), INDEX IDX_BAA5744DA8CBA5F7 (lot_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE import_ligne ADD CONSTRAINT FK_BAA5744DFF631228 FOREIGN KEY (etablissement_id) REFERENCES etablissement (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE import_ligne ADD CONSTRAINT FK_BAA5744DA8CBA5F7 FOREIGN KEY (lot_id) REFERENCES import_lot (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE journal_audit ADD origine VARCHAR(40) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE journal_audit DROP origine');
        $this->addSql('DROP TABLE import_ligne');
    }
}

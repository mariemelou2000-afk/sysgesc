<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'US-036 : positions GPS';
    }

    /** MariaDB valide chaque instruction de structure immédiatement. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE position_gps (id INT AUTO_INCREMENT NOT NULL, statut VARCHAR(10) NOT NULL, valide_le DATETIME DEFAULT NULL, motif_rejet VARCHAR(500) DEFAULT NULL, latitude NUMERIC(9, 6) NOT NULL, longitude NUMERIC(9, 6) NOT NULL, source VARCHAR(15) NOT NULL, propose_le DATETIME NOT NULL, valide_par_id INT DEFAULT NULL, etablissement_id INT NOT NULL, propose_par_id INT NOT NULL, INDEX IDX_A05C55DF6AF12ED9 (valide_par_id), INDEX IDX_A05C55DFFF631228 (etablissement_id), INDEX IDX_A05C55DF168A12A2 (propose_par_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE position_gps ADD CONSTRAINT FK_A05C55DF6AF12ED9 FOREIGN KEY (valide_par_id) REFERENCES utilisateur (id)');
        $this->addSql('ALTER TABLE position_gps ADD CONSTRAINT FK_A05C55DFFF631228 FOREIGN KEY (etablissement_id) REFERENCES etablissement (id)');
        $this->addSql('ALTER TABLE position_gps ADD CONSTRAINT FK_A05C55DF168A12A2 FOREIGN KEY (propose_par_id) REFERENCES utilisateur (id)');
        $this->addSql('ALTER TABLE etablissement ADD latitude_courante NUMERIC(9, 6) DEFAULT NULL, ADD longitude_courante NUMERIC(9, 6) DEFAULT NULL');
        $this->addSql('CREATE INDEX IDX_20FD592CE623B26D ON etablissement (latitude_courante)');
        $this->addSql('CREATE INDEX IDX_20FD592C3B8AF44F ON etablissement (longitude_courante)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE position_gps DROP FOREIGN KEY FK_A05C55DF6AF12ED9');
        $this->addSql('ALTER TABLE position_gps DROP FOREIGN KEY FK_A05C55DFFF631228');
        $this->addSql('ALTER TABLE position_gps DROP FOREIGN KEY FK_A05C55DF168A12A2');
        $this->addSql('DROP TABLE position_gps');
        $this->addSql('DROP INDEX IDX_20FD592CE623B26D ON etablissement');
        $this->addSql('DROP INDEX IDX_20FD592C3B8AF44F ON etablissement');
        $this->addSql('ALTER TABLE etablissement DROP latitude_courante, DROP longitude_courante');
    }
}

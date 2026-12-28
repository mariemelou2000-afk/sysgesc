<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228030000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'US-041 : année, instantané et version de codification du matricule, RN';
    }

    /** MariaDB valide chaque instruction de structure immédiatement. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE etablissement ADD annee_ouverture_matricule SMALLINT DEFAULT NULL, ADD matricule_instantane JSON DEFAULT NULL, ADD numero_rn VARCHAR(20) DEFAULT NULL, ADD date_rn DATE DEFAULT NULL, ADD codification_version_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE etablissement ADD CONSTRAINT FK_20FD592C60BC98AA FOREIGN KEY (codification_version_id) REFERENCES codification_version (id)');
        $this->addSql('CREATE INDEX IDX_20FD592C60BC98AA ON etablissement (codification_version_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE etablissement DROP FOREIGN KEY FK_20FD592C60BC98AA');
        $this->addSql('DROP INDEX IDX_20FD592C60BC98AA ON etablissement');
        $this->addSql('ALTER TABLE etablissement DROP annee_ouverture_matricule, DROP matricule_instantane, DROP numero_rn, DROP date_rn, DROP codification_version_id');
    }
}

<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227200000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Actes (US-032)';
    }

    /** MariaDB valide chaque instruction de structure immédiatement. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE acte (id INT AUTO_INCREMENT NOT NULL, unicite VARCHAR(20) DEFAULT NULL, reference VARCHAR(150) NOT NULL, date_acte DATE NOT NULL, objet VARCHAR(1000) DEFAULT NULL, applique TINYINT DEFAULT 0 NOT NULL, applique_le DATETIME DEFAULT NULL, piece_jointe_id INT DEFAULT NULL, applique_par_id INT DEFAULT NULL, etablissement_id INT NOT NULL, type_acte_id INT NOT NULL, type_extension_id INT DEFAULT NULL, direction_saisie_id INT NOT NULL, UNIQUE INDEX uniq_acte_unique (etablissement_id, unicite), INDEX IDX_9EC41326A3741A05 (piece_jointe_id), INDEX IDX_9EC413266323A3AD (applique_par_id), INDEX IDX_9EC41326FF631228 (etablissement_id), INDEX IDX_9EC413268F46D732 (type_acte_id), INDEX IDX_9EC413268F516FEE (type_extension_id), INDEX IDX_9EC41326CA04F79A (direction_saisie_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE acte ADD CONSTRAINT FK_9EC41326A3741A05 FOREIGN KEY (piece_jointe_id) REFERENCES piece_jointe (id)');
        $this->addSql('ALTER TABLE acte ADD CONSTRAINT FK_9EC413266323A3AD FOREIGN KEY (applique_par_id) REFERENCES utilisateur (id)');
        $this->addSql('ALTER TABLE acte ADD CONSTRAINT FK_9EC41326FF631228 FOREIGN KEY (etablissement_id) REFERENCES etablissement (id)');
        $this->addSql('ALTER TABLE acte ADD CONSTRAINT FK_9EC413268F46D732 FOREIGN KEY (type_acte_id) REFERENCES type_acte (id)');
        $this->addSql('ALTER TABLE acte ADD CONSTRAINT FK_9EC413268F516FEE FOREIGN KEY (type_extension_id) REFERENCES type_extension (id)');
        $this->addSql('ALTER TABLE acte ADD CONSTRAINT FK_9EC41326CA04F79A FOREIGN KEY (direction_saisie_id) REFERENCES direction (id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE acte DROP FOREIGN KEY FK_9EC41326A3741A05');
        $this->addSql('ALTER TABLE acte DROP FOREIGN KEY FK_9EC413266323A3AD');
        $this->addSql('ALTER TABLE acte DROP FOREIGN KEY FK_9EC41326FF631228');
        $this->addSql('ALTER TABLE acte DROP FOREIGN KEY FK_9EC413268F46D732');
        $this->addSql('ALTER TABLE acte DROP FOREIGN KEY FK_9EC413268F516FEE');
        $this->addSql('ALTER TABLE acte DROP FOREIGN KEY FK_9EC41326CA04F79A');
        $this->addSql('DROP TABLE acte');
    }
}

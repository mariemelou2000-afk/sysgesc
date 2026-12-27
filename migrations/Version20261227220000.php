<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227220000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'US-034 : chefs d\'établissement';
    }

    /** MariaDB valide chaque instruction de structure immédiatement. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE chef_etablissement (id INT AUTO_INCREMENT NOT NULL, nom VARCHAR(200) NOT NULL, date_prise_fonction DATE NOT NULL, telephone VARCHAR(30) DEFAULT NULL, email VARCHAR(180) DEFAULT NULL, etablissement_id INT NOT NULL, UNIQUE INDEX uniq_chef_prise_fonction (etablissement_id, date_prise_fonction), INDEX IDX_826963AAFF631228 (etablissement_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE chef_etablissement ADD CONSTRAINT FK_826963AAFF631228 FOREIGN KEY (etablissement_id) REFERENCES etablissement (id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE chef_etablissement DROP FOREIGN KEY FK_826963AAFF631228');
        $this->addSql('DROP TABLE chef_etablissement');
    }
}

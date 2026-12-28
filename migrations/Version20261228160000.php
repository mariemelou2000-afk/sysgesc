<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228160000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'US-061 : classes ouvertes';
    }

    /** MariaDB valide chaque instruction de structure immédiatement. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE classe_ouverte (id INT AUTO_INCREMENT NOT NULL, etablissement_id INT NOT NULL, niveau_id INT NOT NULL, option_niveau_id INT DEFAULT NULL, specialite_id INT DEFAULT NULL, UNIQUE INDEX uniq_classe_ouverte (etablissement_id, niveau_id, option_niveau_id, specialite_id), INDEX IDX_9B709824FF631228 (etablissement_id), INDEX IDX_9B709824B3E9C81 (niveau_id), INDEX IDX_9B709824DAA58C01 (option_niveau_id), INDEX IDX_9B7098242195E0F0 (specialite_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE classe_ouverte ADD CONSTRAINT FK_9B709824FF631228 FOREIGN KEY (etablissement_id) REFERENCES etablissement (id)');
        $this->addSql('ALTER TABLE classe_ouverte ADD CONSTRAINT FK_9B709824B3E9C81 FOREIGN KEY (niveau_id) REFERENCES niveau (id)');
        $this->addSql('ALTER TABLE classe_ouverte ADD CONSTRAINT FK_9B709824DAA58C01 FOREIGN KEY (option_niveau_id) REFERENCES option_niveau (id)');
        $this->addSql('ALTER TABLE classe_ouverte ADD CONSTRAINT FK_9B7098242195E0F0 FOREIGN KEY (specialite_id) REFERENCES specialite (id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE classe_ouverte DROP FOREIGN KEY FK_9B709824FF631228');
        $this->addSql('ALTER TABLE classe_ouverte DROP FOREIGN KEY FK_9B709824B3E9C81');
        $this->addSql('ALTER TABLE classe_ouverte DROP FOREIGN KEY FK_9B709824DAA58C01');
        $this->addSql('ALTER TABLE classe_ouverte DROP FOREIGN KEY FK_9B7098242195E0F0');
        $this->addSql('DROP TABLE classe_ouverte');
    }
}

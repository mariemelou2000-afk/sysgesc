<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227180000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Pièces jointes (US-037)';
    }

    /** MariaDB valide chaque instruction de structure immédiatement. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE piece_jointe (id INT AUTO_INCREMENT NOT NULL, fichier VARCHAR(255) NOT NULL, nom_original VARCHAR(255) NOT NULL, taille INT NOT NULL, mime VARCHAR(100) NOT NULL, empreinte VARCHAR(64) NOT NULL, cree_le DATETIME NOT NULL, cree_par_id INT NOT NULL, etablissement_id INT NOT NULL, type_piece_id INT NOT NULL, INDEX IDX_AB5111D4FC29C013 (cree_par_id), INDEX IDX_AB5111D4FF631228 (etablissement_id), INDEX IDX_AB5111D49F0E854 (type_piece_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE piece_jointe ADD CONSTRAINT FK_AB5111D4FC29C013 FOREIGN KEY (cree_par_id) REFERENCES utilisateur (id)');
        $this->addSql('ALTER TABLE piece_jointe ADD CONSTRAINT FK_AB5111D4FF631228 FOREIGN KEY (etablissement_id) REFERENCES etablissement (id)');
        $this->addSql('ALTER TABLE piece_jointe ADD CONSTRAINT FK_AB5111D49F0E854 FOREIGN KEY (type_piece_id) REFERENCES type_piece (id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE piece_jointe DROP FOREIGN KEY FK_AB5111D4FC29C013');
        $this->addSql('ALTER TABLE piece_jointe DROP FOREIGN KEY FK_AB5111D4FF631228');
        $this->addSql('ALTER TABLE piece_jointe DROP FOREIGN KEY FK_AB5111D49F0E854');
        $this->addSql('DROP TABLE piece_jointe');
    }
}

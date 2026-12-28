<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228180000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'US-063 : photos d\'un établissement';
    }

    /** MariaDB valide chaque instruction de structure immédiatement. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE media (id INT AUTO_INCREMENT NOT NULL, fichier VARCHAR(255) NOT NULL, miniature VARCHAR(255) NOT NULL, taille INT NOT NULL, mime VARCHAR(100) NOT NULL, statut VARCHAR(10) NOT NULL, valide_le DATETIME DEFAULT NULL, motif_rejet VARCHAR(500) DEFAULT NULL, legende VARCHAR(200) DEFAULT NULL, cree_le DATETIME NOT NULL, valide_par_id INT DEFAULT NULL, etablissement_id INT NOT NULL, categorie_media_id INT NOT NULL, cree_par_id INT NOT NULL, INDEX IDX_6A2CA10CFF631228E564F0BF (etablissement_id, statut), INDEX IDX_6A2CA10C6AF12ED9 (valide_par_id), INDEX IDX_6A2CA10CFF631228 (etablissement_id), INDEX IDX_6A2CA10CD2189C1F (categorie_media_id), INDEX IDX_6A2CA10CFC29C013 (cree_par_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE media ADD CONSTRAINT FK_6A2CA10C6AF12ED9 FOREIGN KEY (valide_par_id) REFERENCES utilisateur (id)');
        $this->addSql('ALTER TABLE media ADD CONSTRAINT FK_6A2CA10CFF631228 FOREIGN KEY (etablissement_id) REFERENCES etablissement (id)');
        $this->addSql('ALTER TABLE media ADD CONSTRAINT FK_6A2CA10CD2189C1F FOREIGN KEY (categorie_media_id) REFERENCES categorie_media (id)');
        $this->addSql('ALTER TABLE media ADD CONSTRAINT FK_6A2CA10CFC29C013 FOREIGN KEY (cree_par_id) REFERENCES utilisateur (id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE media DROP FOREIGN KEY FK_6A2CA10C6AF12ED9');
        $this->addSql('ALTER TABLE media DROP FOREIGN KEY FK_6A2CA10CFF631228');
        $this->addSql('ALTER TABLE media DROP FOREIGN KEY FK_6A2CA10CD2189C1F');
        $this->addSql('ALTER TABLE media DROP FOREIGN KEY FK_6A2CA10CFC29C013');
        $this->addSql('DROP TABLE media');
    }
}

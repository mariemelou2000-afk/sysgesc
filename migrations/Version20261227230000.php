<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227230000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'US-035 : historique des statuts';
    }

    /** MariaDB valide chaque instruction de structure immédiatement. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE statut_historique (id INT AUTO_INCREMENT NOT NULL, depuis DATE NOT NULL, raison_autre VARCHAR(500) DEFAULT NULL, cree_le DATETIME NOT NULL, etablissement_id INT NOT NULL, statut_id INT NOT NULL, raison_non_fonctionnel_id INT DEFAULT NULL, cree_par_id INT DEFAULT NULL, INDEX IDX_9874D8E5FF631228 (etablissement_id), INDEX IDX_9874D8E5F6203804 (statut_id), INDEX IDX_9874D8E5B25A7FD9 (raison_non_fonctionnel_id), INDEX IDX_9874D8E5FC29C013 (cree_par_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE statut_historique ADD CONSTRAINT FK_9874D8E5FF631228 FOREIGN KEY (etablissement_id) REFERENCES etablissement (id)');
        $this->addSql('ALTER TABLE statut_historique ADD CONSTRAINT FK_9874D8E5F6203804 FOREIGN KEY (statut_id) REFERENCES statut_etablissement (id)');
        $this->addSql('ALTER TABLE statut_historique ADD CONSTRAINT FK_9874D8E5B25A7FD9 FOREIGN KEY (raison_non_fonctionnel_id) REFERENCES raison_non_fonctionnel (id)');
        $this->addSql('ALTER TABLE statut_historique ADD CONSTRAINT FK_9874D8E5FC29C013 FOREIGN KEY (cree_par_id) REFERENCES utilisateur (id)');
        // Le statut actuel des fiches déjà créées ouvre leur historique.
        $this->addSql('INSERT INTO statut_historique (etablissement_id, statut_id, depuis, raison_non_fonctionnel_id, raison_autre, cree_par_id, cree_le) SELECT id, statut_id, statut_depuis, raison_non_fonctionnel_id, raison_autre, cree_par_id, cree_le FROM etablissement');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE statut_historique DROP FOREIGN KEY FK_9874D8E5FF631228');
        $this->addSql('ALTER TABLE statut_historique DROP FOREIGN KEY FK_9874D8E5F6203804');
        $this->addSql('ALTER TABLE statut_historique DROP FOREIGN KEY FK_9874D8E5B25A7FD9');
        $this->addSql('ALTER TABLE statut_historique DROP FOREIGN KEY FK_9874D8E5FC29C013');
        $this->addSql('DROP TABLE statut_historique');
    }
}

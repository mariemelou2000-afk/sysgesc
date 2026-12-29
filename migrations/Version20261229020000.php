<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * US-070 : ce qu'un arrêté d'extension change (cycle, sous-système, natures), qui l'a saisi,
 * et l'état de l'établissement avant et après son application.
 */
final class Version20261229020000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return "US-070 : cible, auteur et effet des arrêtés d'extension";
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE acte_nature (acte_id INT NOT NULL, nature_technique_id INT NOT NULL, INDEX IDX_20CEC13BA767B8C7 (acte_id), INDEX IDX_20CEC13B73E2D9B3 (nature_technique_id), PRIMARY KEY (acte_id, nature_technique_id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE acte_nature ADD CONSTRAINT FK_20CEC13BA767B8C7 FOREIGN KEY (acte_id) REFERENCES acte (id)');
        $this->addSql('ALTER TABLE acte_nature ADD CONSTRAINT FK_20CEC13B73E2D9B3 FOREIGN KEY (nature_technique_id) REFERENCES nature_technique (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE acte ADD etat_avant JSON DEFAULT NULL, ADD etat_apres JSON DEFAULT NULL, ADD cycle_id INT DEFAULT NULL, ADD sous_systeme_id INT DEFAULT NULL, ADD saisi_par_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE acte ADD CONSTRAINT FK_9EC413265EC1162 FOREIGN KEY (cycle_id) REFERENCES cycle (id)');
        $this->addSql('ALTER TABLE acte ADD CONSTRAINT FK_9EC41326D21722C4 FOREIGN KEY (sous_systeme_id) REFERENCES sous_systeme (id)');
        $this->addSql('ALTER TABLE acte ADD CONSTRAINT FK_9EC41326B0F809FE FOREIGN KEY (saisi_par_id) REFERENCES utilisateur (id)');
        $this->addSql('CREATE INDEX IDX_9EC413265EC1162 ON acte (cycle_id)');
        $this->addSql('CREATE INDEX IDX_9EC41326D21722C4 ON acte (sous_systeme_id)');
        $this->addSql('CREATE INDEX IDX_9EC41326B0F809FE ON acte (saisi_par_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE acte_nature');
        $this->addSql('ALTER TABLE acte DROP FOREIGN KEY FK_9EC413265EC1162, DROP FOREIGN KEY FK_9EC41326D21722C4, DROP FOREIGN KEY FK_9EC41326B0F809FE');
        $this->addSql('DROP INDEX IDX_9EC413265EC1162 ON acte');
        $this->addSql('DROP INDEX IDX_9EC41326D21722C4 ON acte');
        $this->addSql('DROP INDEX IDX_9EC41326B0F809FE ON acte');
        $this->addSql('ALTER TABLE acte DROP etat_avant, DROP etat_apres, DROP cycle_id, DROP sous_systeme_id, DROP saisi_par_id');
    }
}

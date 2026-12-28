<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228170000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'US-062 : équipements et locaux, questions conditionnelles';
    }

    /** MariaDB valide chaque instruction de structure immédiatement. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE etablissement_commodite (id INT AUTO_INCREMENT NOT NULL, valeur_bool TINYINT DEFAULT NULL, valeur_nombre INT DEFAULT NULL, valeur_choix VARCHAR(64) DEFAULT NULL, valeur_precision VARCHAR(255) DEFAULT NULL, etablissement_id INT NOT NULL, commodite_id INT NOT NULL, UNIQUE INDEX uniq_etablissement_commodite (etablissement_id, commodite_id), INDEX IDX_2753FE52FF631228 (etablissement_id), INDEX IDX_2753FE52AE632A35 (commodite_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE etablissement_local (id INT AUTO_INCREMENT NOT NULL, nombre INT NOT NULL, etablissement_id INT NOT NULL, type_local_id INT NOT NULL, specialite_id INT DEFAULT NULL, UNIQUE INDEX uniq_etablissement_local (etablissement_id, type_local_id, specialite_id), INDEX IDX_8C28419FF631228 (etablissement_id), INDEX IDX_8C2841990A506FD (type_local_id), INDEX IDX_8C284192195E0F0 (specialite_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE etablissement_commodite ADD CONSTRAINT FK_2753FE52FF631228 FOREIGN KEY (etablissement_id) REFERENCES etablissement (id)');
        $this->addSql('ALTER TABLE etablissement_commodite ADD CONSTRAINT FK_2753FE52AE632A35 FOREIGN KEY (commodite_id) REFERENCES commodite (id)');
        $this->addSql('ALTER TABLE etablissement_local ADD CONSTRAINT FK_8C28419FF631228 FOREIGN KEY (etablissement_id) REFERENCES etablissement (id)');
        $this->addSql('ALTER TABLE etablissement_local ADD CONSTRAINT FK_8C2841990A506FD FOREIGN KEY (type_local_id) REFERENCES type_local (id)');
        $this->addSql('ALTER TABLE etablissement_local ADD CONSTRAINT FK_8C284192195E0F0 FOREIGN KEY (specialite_id) REFERENCES specialite (id)');
        $this->addSql('ALTER TABLE commodite ADD si_internat TINYINT DEFAULT 0 NOT NULL, ADD si_commodite_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE commodite ADD CONSTRAINT FK_4A8C733B1935CD45 FOREIGN KEY (si_commodite_id) REFERENCES commodite (id)');
        $this->addSql('CREATE INDEX IDX_4A8C733B1935CD45 ON commodite (si_commodite_id)');
        $this->addSql('ALTER TABLE regime ADD internat TINYINT DEFAULT 0 NOT NULL');
        // Éléments déjà chargés : la condition n'était qu'une note (docs/12, 28/12/2026).
        foreach (['SOURCE_ELECTRICITE' => 'ELECTRICITE', 'SOURCE_EAU' => 'EAU_POTABLE', 'GESTION_CANTINE' => 'CANTINE_FONCTIONNELLE'] as $question => $condition) {
            $this->addSql('UPDATE commodite c JOIN commodite p ON p.code = ? SET c.si_commodite_id = p.id, c.note = NULLIF(c.note, ?) WHERE c.code = ?', [$condition, "Si $condition = oui", $question]);
        }
        $this->addSql("UPDATE commodite SET si_internat = 1, note = NULLIF(note, 'Si régime internat/mixte') WHERE code IN ('INTERNAT_PLACES_FILLES', 'INTERNAT_PLACES_GARCONS')");
        $this->addSql("UPDATE regime SET internat = 1 WHERE code IN ('INTERNAT', 'MIXTE')");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE etablissement_commodite DROP FOREIGN KEY FK_2753FE52FF631228');
        $this->addSql('ALTER TABLE etablissement_commodite DROP FOREIGN KEY FK_2753FE52AE632A35');
        $this->addSql('ALTER TABLE etablissement_local DROP FOREIGN KEY FK_8C28419FF631228');
        $this->addSql('ALTER TABLE etablissement_local DROP FOREIGN KEY FK_8C2841990A506FD');
        $this->addSql('ALTER TABLE etablissement_local DROP FOREIGN KEY FK_8C284192195E0F0');
        $this->addSql('DROP TABLE etablissement_commodite');
        $this->addSql('DROP TABLE etablissement_local');
        $this->addSql('ALTER TABLE commodite DROP FOREIGN KEY FK_4A8C733B1935CD45');
        $this->addSql('DROP INDEX IDX_4A8C733B1935CD45 ON commodite');
        $this->addSql('ALTER TABLE commodite DROP si_internat, DROP si_commodite_id');
        $this->addSql('ALTER TABLE regime DROP internat');
    }
}

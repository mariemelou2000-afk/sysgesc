<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228140000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'US-066 : inscription du compte établissement';
    }

    /** MariaDB valide chaque instruction de structure immédiatement. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE code_verification_inscription (id INT AUTO_INCREMENT NOT NULL, essais SMALLINT NOT NULL, utilise_le DATETIME DEFAULT NULL, canal VARCHAR(10) NOT NULL, destinataire_masque VARCHAR(180) NOT NULL, code_hash VARCHAR(64) NOT NULL, expire_le DATETIME NOT NULL, cree_le DATETIME NOT NULL, etablissement_id INT NOT NULL, INDEX IDX_BEF5575FFF631228 (etablissement_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE tentative_inscription (id INT AUTO_INCREMENT NOT NULL, matricule_saisi VARCHAR(60) NOT NULL, ip VARCHAR(45) DEFAULT NULL, resultat VARCHAR(30) NOT NULL, cause VARCHAR(100) DEFAULT NULL, cree_le DATETIME NOT NULL, INDEX IDX_F35E76B588F0A7F1AF820231 (matricule_saisi, cree_le), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE code_verification_inscription ADD CONSTRAINT FK_BEF5575FFF631228 FOREIGN KEY (etablissement_id) REFERENCES etablissement (id)');
        $this->addSql('ALTER TABLE utilisateur ADD identite_verifiee_mode VARCHAR(10) DEFAULT NULL, ADD identite_verifiee_le DATETIME DEFAULT NULL, ADD conditions_version VARCHAR(30) DEFAULT NULL, ADD conditions_acceptees_le DATETIME DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE code_verification_inscription DROP FOREIGN KEY FK_BEF5575FFF631228');
        $this->addSql('DROP TABLE code_verification_inscription');
        $this->addSql('DROP TABLE tentative_inscription');
        $this->addSql('ALTER TABLE utilisateur DROP identite_verifiee_mode, DROP identite_verifiee_le, DROP conditions_version, DROP conditions_acceptees_le');
    }
}

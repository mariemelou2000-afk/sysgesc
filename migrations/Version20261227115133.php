<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227115133 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'US-024 : notifications, préférences et file des courriels.';
    }

    /** MariaDB valide chaque instruction de structure immédiatement. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE notification (id INT AUTO_INCREMENT NOT NULL, type VARCHAR(60) NOT NULL, cle_message VARCHAR(150) NOT NULL, parametres JSON NOT NULL, lien VARCHAR(255) DEFAULT NULL, entite_type VARCHAR(60) DEFAULT NULL, entite_id INT DEFAULT NULL, affichee TINYINT NOT NULL, lu_le DATETIME DEFAULT NULL, courriel_envoye_le DATETIME DEFAULT NULL, courriel_tentatives SMALLINT NOT NULL, courriel_erreur VARCHAR(500) DEFAULT NULL, cree_le DATETIME NOT NULL, destinataire_utilisateur_id INT NOT NULL, INDEX IDX_BF5476CA8327D3F4918F37A85571E50E (destinataire_utilisateur_id, affichee, lu_le), INDEX IDX_BF5476CA8327D3F4 (destinataire_utilisateur_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE preference_notification (id INT AUTO_INCREMENT NOT NULL, type VARCHAR(60) NOT NULL, canal VARCHAR(20) NOT NULL, actif TINYINT NOT NULL, utilisateur_id INT NOT NULL, UNIQUE INDEX UNIQ_42D2B37DFB88E14F8CDE5729E181FB59 (utilisateur_id, type, canal), INDEX IDX_42D2B37DFB88E14F (utilisateur_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE messenger_messages (id BIGINT AUTO_INCREMENT NOT NULL, body LONGTEXT NOT NULL, headers LONGTEXT NOT NULL, queue_name VARCHAR(190) NOT NULL, created_at DATETIME NOT NULL, available_at DATETIME NOT NULL, delivered_at DATETIME DEFAULT NULL, INDEX IDX_75EA56E0FB7336F0E3BD61CE16BA31DBBF396750 (queue_name, available_at, delivered_at, id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE notification ADD CONSTRAINT FK_BF5476CA8327D3F4 FOREIGN KEY (destinataire_utilisateur_id) REFERENCES utilisateur (id)');
        $this->addSql('ALTER TABLE preference_notification ADD CONSTRAINT FK_42D2B37DFB88E14F FOREIGN KEY (utilisateur_id) REFERENCES utilisateur (id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE notification DROP FOREIGN KEY FK_BF5476CA8327D3F4');
        $this->addSql('ALTER TABLE preference_notification DROP FOREIGN KEY FK_42D2B37DFB88E14F');
        $this->addSql('DROP TABLE notification');
        $this->addSql('DROP TABLE preference_notification');
        $this->addSql('DROP TABLE messenger_messages');
    }
}

<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228240000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Vérification de proximité gardée avec le dossier (US-099)';
    }

    /** MariaDB valide chaque instruction de structure immédiatement. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE verification_proximite (id INT AUTO_INCREMENT NOT NULL, type_centre VARCHAR(15) NOT NULL, latitude_centre NUMERIC(9, 6) NOT NULL, longitude_centre NUMERIC(9, 6) NOT NULL, rayon_m INT NOT NULL, resultats JSON NOT NULL, nombre_trouves INT NOT NULL, sans_position JSON DEFAULT NULL, commentaire LONGTEXT DEFAULT NULL, cree_le DATETIME NOT NULL, dossier_id INT NOT NULL, utilisateur_id INT NOT NULL, INDEX IDX_FDFBAF9E611C0C56 (dossier_id), INDEX IDX_FDFBAF9EFB88E14F (utilisateur_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE verification_proximite ADD CONSTRAINT FK_FDFBAF9E611C0C56 FOREIGN KEY (dossier_id) REFERENCES dossier_immatriculation (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE verification_proximite ADD CONSTRAINT FK_FDFBAF9EFB88E14F FOREIGN KEY (utilisateur_id) REFERENCES utilisateur (id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE verification_proximite DROP FOREIGN KEY FK_FDFBAF9E611C0C56');
        $this->addSql('ALTER TABLE verification_proximite DROP FOREIGN KEY FK_FDFBAF9EFB88E14F');
        $this->addSql('DROP TABLE verification_proximite');
    }
}

<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** US-071 : historique des transferts d'une direction à une autre (RG-45). */
final class Version20261229030000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'US-071 : transferts de direction';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE transfert_direction (id INT AUTO_INCREMENT NOT NULL, date_transfert DATETIME NOT NULL, etablissement_id INT NOT NULL, de_direction_id INT NOT NULL, vers_direction_id INT NOT NULL, acte_id INT NOT NULL, initie_par_id INT NOT NULL, UNIQUE INDEX UNIQ_CA646D4A767B8C7 (acte_id), INDEX IDX_CA646D4FF631228 (etablissement_id), INDEX IDX_CA646D4EDB33F9F (de_direction_id), INDEX IDX_CA646D48BFFD848 (vers_direction_id), INDEX IDX_CA646D4D95A830A (initie_par_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE transfert_direction ADD CONSTRAINT FK_CA646D4FF631228 FOREIGN KEY (etablissement_id) REFERENCES etablissement (id)');
        $this->addSql('ALTER TABLE transfert_direction ADD CONSTRAINT FK_CA646D4EDB33F9F FOREIGN KEY (de_direction_id) REFERENCES direction (id)');
        $this->addSql('ALTER TABLE transfert_direction ADD CONSTRAINT FK_CA646D48BFFD848 FOREIGN KEY (vers_direction_id) REFERENCES direction (id)');
        $this->addSql('ALTER TABLE transfert_direction ADD CONSTRAINT FK_CA646D4A767B8C7 FOREIGN KEY (acte_id) REFERENCES acte (id)');
        $this->addSql('ALTER TABLE transfert_direction ADD CONSTRAINT FK_CA646D4D95A830A FOREIGN KEY (initie_par_id) REFERENCES utilisateur (id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE transfert_direction');
    }
}

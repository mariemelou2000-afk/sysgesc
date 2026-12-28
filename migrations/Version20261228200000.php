<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228200000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'US-090 : filtres du répertoire';
    }

    /** MariaDB valide chaque instruction de structure immédiatement. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE champ_filtrable (id INT AUTO_INCREMENT NOT NULL, code VARCHAR(64) NOT NULL, libelle_fr VARCHAR(255) NOT NULL, libelle_en VARCHAR(255) DEFAULT NULL, actif TINYINT DEFAULT 1 NOT NULL, rang INT DEFAULT 0 NOT NULL, initial TINYINT DEFAULT 0 NOT NULL, a_verifier TINYINT DEFAULT 0 NOT NULL, note LONGTEXT DEFAULT NULL, groupe VARCHAR(30) NOT NULL, type VARCHAR(10) NOT NULL, source VARCHAR(100) NOT NULL, operateurs JSON NOT NULL, permission_requise VARCHAR(64) DEFAULT NULL, UNIQUE INDEX UNIQ_6B82FB6A77153098 (code), UNIQUE INDEX uniq_champ_filtrable_source (source, code), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        // Filtres des commodités et des locaux déjà en base ; les suivants se créent avec l'élément.
        $code = static fn (string $prefixe): string => 'IF(CHAR_LENGTH(code) + '.(\strlen($prefixe) + 1).' <= 64, CONCAT(\''.$prefixe."_', code), CONCAT(LEFT(CONCAT('{$prefixe}_', code), 55), '_', LPAD(HEX(CRC32(CONCAT('{$prefixe}_', code))), 8, '0')))";
        $texte = '\'["parmi","hors","vide","rempli"]\'';
        $nombre = '\'["minimum","maximum","entre","egal","different","vide","rempli"]\'';
        $this->addSql("INSERT INTO champ_filtrable (code, libelle_fr, libelle_en, actif, rang, initial, groupe, type, source, operateurs)
            SELECT {$code('COMMODITE')}, libelle_fr, libelle_en, actif, rang, 1, 'equipements', CASE type_valeur WHEN 'BOOLEEN' THEN 'BOOLEEN' WHEN 'NOMBRE' THEN 'NOMBRE' ELSE 'LISTE' END,
                CONCAT('commodite:', code), CASE type_valeur WHEN 'BOOLEEN' THEN '[\"oui\",\"non\",\"vide\"]' WHEN 'NOMBRE' THEN $nombre ELSE $texte END FROM commodite");
        $this->addSql("INSERT INTO champ_filtrable (code, libelle_fr, libelle_en, actif, rang, initial, groupe, type, source, operateurs)
            SELECT {$code('LOCAL')}, libelle_fr, libelle_en, actif, rang, 1, 'equipements', 'NOMBRE', CONCAT('type_local:', code), '[\"oui\",\"non\",\"vide\",\"minimum\",\"maximum\",\"entre\",\"egal\"]' FROM type_local");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE champ_filtrable');
    }
}

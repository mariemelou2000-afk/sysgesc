<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** US-062 : une réponse peut citer plusieurs éléments de sa liste, un par ligne. Les réponses déjà données restent. */
final class Version20261231100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return "US-062 : plusieurs sources d'électricité et d'eau";
    }

    /** MariaDB valide chaque instruction de structure immédiatement. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        // Vide et non nul : une valeur nulle échapperait à l'unicité.
        $this->addSql("UPDATE etablissement_commodite SET valeur_choix = '' WHERE valeur_choix IS NULL");
        $this->addSql("ALTER TABLE etablissement_commodite CHANGE valeur_choix valeur_choix VARCHAR(64) DEFAULT '' NOT NULL, DROP INDEX uniq_etablissement_commodite, ADD UNIQUE INDEX uniq_etablissement_commodite (etablissement_id, commodite_id, valeur_choix)");
        $this->addSql("UPDATE commodite SET type_valeur = 'MULTIPLE' WHERE code IN ('SOURCE_ELECTRICITE', 'SOURCE_EAU') AND type_valeur = 'CHOIX'");
        $this->addSql("UPDATE champ_filtrable SET type = 'MULTI', operateurs = '[\"un\",\"tous\",\"aucun\",\"vide\",\"rempli\"]' WHERE source IN ('commodite:SOURCE_ELECTRICITE', 'commodite:SOURCE_EAU') AND type = 'LISTE'");
    }

    /** Une seule réponse par question : la première donnée est gardée. */
    public function down(Schema $schema): void
    {
        $this->addSql('DELETE r FROM etablissement_commodite r JOIN etablissement_commodite p ON p.etablissement_id = r.etablissement_id AND p.commodite_id = r.commodite_id AND p.id < r.id');
        $this->addSql('ALTER TABLE etablissement_commodite CHANGE valeur_choix valeur_choix VARCHAR(64) DEFAULT NULL, DROP INDEX uniq_etablissement_commodite, ADD UNIQUE INDEX uniq_etablissement_commodite (etablissement_id, commodite_id)');
        $this->addSql("UPDATE etablissement_commodite SET valeur_choix = NULL WHERE valeur_choix = ''");
        $this->addSql("UPDATE commodite SET type_valeur = 'CHOIX' WHERE type_valeur = 'MULTIPLE'");
        $this->addSql("UPDATE champ_filtrable SET type = 'LISTE', operateurs = '[\"parmi\",\"hors\",\"vide\",\"rempli\"]' WHERE source LIKE 'commodite:%' AND type = 'MULTI'");
    }
}

<?php

declare(strict_types=1);

namespace App\Sauvegarde;

use App\Codification\Entity\SequenceMatricule;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;

/**
 * Copie de la base dans un fichier SQL compressé, et retour. En PHP seulement : un hébergement mutualisé interdit
 * souvent de lancer mariadb-dump. Le fichier se lit aussi avec phpMyAdmin ou le client mariadb.
 *
 * Une instruction se termine toujours par la ligne FIN ; une valeur ne peut pas la contenir, ses retours à la ligne étant codés.
 */
final class CopieBase
{
    private const string FIN = '-- fin';
    private const int PAQUET_OCTETS = 500_000;

    private ?Connection $connexion = null;

    public function __construct(private readonly Connection $modele)
    {
    }

    /** @return array<string, int> lignes par table */
    public function ecrire(string $chemin): array
    {
        $pdo = $this->pdo();
        $sortie = gzopen($chemin, 'wb6') ?: throw new \RuntimeException("Écriture impossible : $chemin");
        try {
            // Toutes les tables sont lues telles qu'elles étaient à cet instant, sans bloquer personne.
            $this->base()->executeStatement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            $this->base()->executeStatement('START TRANSACTION WITH CONSISTENT SNAPSHOT');
            foreach (['SET NAMES utf8mb4', "SET time_zone = '+00:00'", 'SET @mode = @@SESSION.sql_mode', "SET SESSION sql_mode = CONCAT(@mode, ',NO_AUTO_VALUE_ON_ZERO')", 'SET FOREIGN_KEY_CHECKS = 0'] as $reglage) {
                self::noter($sortie, "$reglage;");
            }
            $nombres = [];
            foreach ($this->tables() as $table) {
                self::noter($sortie, $this->texte("SHOW CREATE TABLE `$table`", 1).';');
                $nombres[$table] = $this->lignes($pdo, $sortie, $table);
            }
            // Un déclencheur garde le mode en vigueur à sa création.
            self::noter($sortie, 'SET SESSION sql_mode = @mode;');
            // Après les données : ils refuseraient certaines écritures.
            foreach ($this->declencheurs() as $nom) {
                // Le compte qui l'a créé n'existe pas forcément là où la base sera remise.
                $creation = preg_replace('/^CREATE DEFINER=\S+ /', 'CREATE ', $this->texte("SHOW CREATE TRIGGER `$nom`", 2));
                self::noter($sortie, "DELIMITER ;;\n$creation\n;;\nDELIMITER ;");
            }
            self::noter($sortie, 'SET FOREIGN_KEY_CHECKS = 1;');
            $this->base()->executeStatement('COMMIT');
        } finally {
            if (!gzclose($sortie)) {
                throw new \RuntimeException("Écriture incomplète : $chemin");
            }
        }

        return $nombres;
    }

    /**
     * Remplit une base vide. La séquence du matricule revient non initialisée : des numéros ont pu être attribués depuis
     * la copie, et une personne doit confirmer le dernier avant toute nouvelle immatriculation (E07).
     */
    public function remettre(string $chemin): void
    {
        if ([] !== $this->tables()) {
            throw new \LogicException('La base doit être vide.');
        }
        $entree = gzopen($chemin, 'rb') ?: throw new \RuntimeException("Lecture impossible : $chemin");
        $sequenceVue = false;
        try {
            $instruction = '';
            while (false !== $ligne = gzgets($entree)) {
                if (self::FIN !== rtrim($ligne, "\n")) {
                    $instruction .= $ligne;
                    continue;
                }
                $declencheur = str_starts_with($instruction, 'DELIMITER');
                if ($declencheur && !$sequenceVue) {
                    $this->base()->executeStatement('UPDATE sequence_matricule SET initialisee = 0 WHERE id = '.SequenceMatricule::ID);
                    $sequenceVue = true;
                }
                $this->pdo()->exec($declencheur ? (string) preg_replace(['/^DELIMITER ;;\n/', '/\n;;\nDELIMITER ;\n$/D'], '', $instruction) : $instruction);
                $instruction = '';
            }
            if ('' !== $instruction || !$sequenceVue) {
                throw new SauvegardeInvalide('incomplete');
            }
        } finally {
            gzclose($entree);
        }
    }

    public function estVide(): bool
    {
        return [] === $this->tables();
    }

    /** @return array<string, int> */
    public function compter(): array
    {
        $nombres = [];
        foreach ($this->tables() as $table) {
            $nombres[$table] = (int) $this->texte("SELECT COUNT(*) FROM `$table`");
        }

        return $nombres;
    }

    /** @return list<string> */
    public function declencheurs(): array
    {
        // Dans l'ordre de création : plusieurs peuvent porter sur la même action d'une table.
        return array_map(self::enTexte(...), $this->base()->fetchFirstColumn('SELECT trigger_name FROM information_schema.triggers WHERE trigger_schema = DATABASE() ORDER BY event_object_table, event_manipulation, action_order'));
    }

    public function derniereValeur(): int
    {
        return (int) $this->texte('SELECT derniere_valeur FROM sequence_matricule WHERE id = '.SequenceMatricule::ID);
    }

    /** @return list<string> */
    private function tables(): array
    {
        return array_map(self::enTexte(...), $this->base()->fetchFirstColumn("SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE' ORDER BY table_name"));
    }

    /** @param resource $sortie */
    private function lignes(\PDO $pdo, $sortie, string $table): int
    {
        $colonnes = $lues = [];
        foreach ($this->base()->fetchAllAssociative("SHOW COLUMNS FROM `$table`") as $colonne) {
            // Une colonne calculée ne s'écrit pas.
            if (!str_contains(self::enTexte($colonne['Extra']), 'GENERATED')) {
                $nom = '`'.self::enTexte($colonne['Field']).'`';
                $colonnes[] = $nom;
                $lues[] = 1 === preg_match('/binary|blob|^bit/', self::enTexte($colonne['Type'])) ? "CONCAT('0x', HEX($nom))" : $nom;
            }
        }
        $debut = "INSERT INTO `$table` (".implode(', ', $colonnes).') VALUES';
        // Ligne après ligne : le journal d'audit ne tient pas en mémoire.
        $pdo->setAttribute(\PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
        $resultat = $pdo->query('SELECT '.implode(', ', $lues)." FROM `$table`") ?: throw new \RuntimeException("Lecture impossible : $table");
        $nombre = 0;
        $paquet = '';
        while (\is_array($ligne = $resultat->fetch(\PDO::FETCH_NUM))) {
            $valeurs = [];
            foreach ($ligne as $rang => $valeur) {
                $texte = self::enTexte($valeur);
                $valeurs[] = match (true) {
                    null === $valeur => 'NULL',
                    $lues[$rang] !== $colonnes[$rang] => '0x' === $texte ? "''" : $texte,
                    default => $pdo->quote($texte),
                };
            }
            $paquet .= ('' === $paquet ? '' : ',')."\n(".implode(', ', $valeurs).')';
            ++$nombre;
            if (\strlen($paquet) > self::PAQUET_OCTETS) {
                self::noter($sortie, "$debut$paquet;");
                $paquet = '';
            }
        }
        $resultat->closeCursor();
        $pdo->setAttribute(\PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
        if ('' !== $paquet) {
            self::noter($sortie, "$debut$paquet;");
        }

        return $nombre;
    }

    /** @param resource $sortie */
    private static function noter($sortie, string $instruction): void
    {
        $texte = "$instruction\n".self::FIN."\n";
        // Disque plein ou quota atteint : une copie tronquée ne doit pas passer pour bonne.
        if (gzwrite($sortie, $texte) !== \strlen($texte)) {
            throw new \RuntimeException('Écriture incomplète : espace disque insuffisant ?');
        }
    }

    private function texte(string $sql, int $colonne = 0): string
    {
        return self::enTexte(($this->base()->fetchNumeric($sql) ?: [])[$colonne] ?? null);
    }

    private static function enTexte(mixed $valeur): string
    {
        return \is_scalar($valeur) ? (string) $valeur : '';
    }

    /** Sa propre connexion : la lecture figée ne doit pas dépendre des transactions de l'application. */
    private function base(): Connection
    {
        return $this->connexion ??= self::connecter($this->modele, $this->modele->getDatabase() ?? '');
    }

    /** Nouvelle connexion au même serveur, sur la base indiquée. */
    public static function connecter(Connection $modele, string $base): Connection
    {
        $lus = $modele->getParams();
        $texte = static fn (string $cle): string => \is_string($lus[$cle] ?? null) ? $lus[$cle] : '';
        $parametres = [
            'driver' => 'pdo_mysql', 'dbname' => $base, 'charset' => 'utf8mb4', 'user' => $texte('user'), 'password' => $texte('password'),
            'driverOptions' => \is_array($lus['driverOptions'] ?? null) ? $lus['driverOptions'] : [],
        ];
        // Un hébergeur donne soit une adresse, soit un fichier socket.
        $parametres += '' === $texte('unix_socket')
            ? ['host' => $texte('host'), 'port' => is_numeric($lus['port'] ?? null) ? (int) $lus['port'] : 3306]
            : ['unix_socket' => $texte('unix_socket')];

        return DriverManager::getConnection($parametres);
    }

    private function pdo(): \PDO
    {
        $pdo = $this->base()->getNativeConnection();

        return $pdo instanceof \PDO ? $pdo : throw new \LogicException('Connexion PDO attendue.');
    }
}

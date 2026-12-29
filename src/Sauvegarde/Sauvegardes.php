<?php

declare(strict_types=1);

namespace App\Sauvegarde;

use App\Commun\Calendrier;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Finder\Finder;

/**
 * Sauvegardes de la base et des fichiers (US-080, docs/exploitation).
 *
 * Une sauvegarde = <nom>.sql.gz et <nom>.json, écrit en dernier : sans lui, elle est incomplète. Un fichier téléversé est
 * gardé une seule fois, dans « fichiers », sous l'empreinte de son contenu, tant qu'une sauvegarde le cite : s'il s'abîme
 * sur le site, la bonne copie reste à côté de la nouvelle.
 *
 * @phpstan-type Copie array{empreinte: string, taille: int, modifie: int}
 * @phpstan-type Fiche array{nom: string, empreinte: string, tables: array<string, int>, declencheurs: int, derniere_valeur: int, fichiers: array<string, Copie>}
 */
final readonly class Sauvegardes
{
    /** Gardés 48 heures seulement, et faciles à redemander. */
    private const string EXPORTS = 'exports';

    private Filesystem $systeme;

    public function __construct(
        private CopieBase $base,
        private Calendrier $calendrier,
        #[Autowire(param: 'app.fichiers.dossier')]
        private string $stockage,
        #[Autowire(param: 'app.sauvegarde.dossier')]
        private string $dossier,
        #[Autowire(param: 'app.sauvegarde.quotidiennes')]
        private int $quotidiennes,
        #[Autowire(param: 'app.sauvegarde.mensuelles')]
        private int $mensuelles,
    ) {
        $this->systeme = new Filesystem();
    }

    /**
     * @return Fiche
     *
     * @throws SauvegardeInvalide « stockage » : la base est sauvegardée, mais les fichiers du site ont disparu
     */
    public function creer(): array
    {
        $this->systeme->mkdir($this->dossier, 0o700);
        $verrou = fopen("$this->dossier/.verrou", 'c');
        if (false === $verrou || !flock($verrou, \LOCK_EX | \LOCK_NB)) {
            throw new SauvegardeInvalide('en_cours');
        }
        try {
            $disparus = $this->fichiersDisparus();
            $nom = $this->calendrier->maintenant()->format('Y-m-d_His');
            $tables = $this->base->ecrire("$this->dossier/$nom.sql.gz");
            $fiche = [
                'nom' => $nom,
                'empreinte' => (string) hash_file('sha256', "$this->dossier/$nom.sql.gz"),
                'tables' => $tables,
                'declencheurs' => \count($this->base->declencheurs()),
                'derniere_valeur' => $this->base->derniereValeur(),
                'fichiers' => $this->garderFichiers(),
            ];
            $this->systeme->dumpFile("$this->dossier/$nom.json", json_encode($fiche, \JSON_THROW_ON_ERROR | \JSON_PRETTY_PRINT));
            if ($disparus) {
                // Rien n'est oublié : les sauvegardes plus anciennes ont peut-être les seules copies.
                throw new SauvegardeInvalide('stockage', $this->stockage);
            }
            $this->oublier();

            return $fiche;
        } finally {
            flock($verrou, \LOCK_UN);
            fclose($verrou);
        }
    }

    /** @return list<string> sauvegardes complètes, la plus récente d'abord */
    public function lister(): array
    {
        $noms = array_map(static fn (string $chemin): string => basename($chemin, '.json'), glob("$this->dossier/*.json") ?: []);
        rsort($noms);

        return $noms;
    }

    /**
     * La base seulement : un fichier abîmé n'empêche pas de la remettre (voir abimes).
     *
     * @return Fiche
     *
     * @throws SauvegardeInvalide si la copie de la base est absente ou abîmée
     */
    public function verifier(string $nom): array
    {
        if (!\in_array($nom, $this->lister(), true)) {
            throw new SauvegardeInvalide('inconnue', $nom);
        }
        $fiche = $this->lire($nom);
        if (!is_file("$this->dossier/$nom.sql.gz") || hash_file('sha256', "$this->dossier/$nom.sql.gz") !== $fiche['empreinte']) {
            throw new SauvegardeInvalide('base', $nom);
        }

        return $fiche;
    }

    /**
     * Relit chaque copie en entier.
     *
     * @param Fiche $fiche
     *
     * @return list<string> fichiers dont la copie est absente ou abîmée
     */
    public function abimes(array $fiche): array
    {
        return array_keys(array_filter($fiche['fichiers'], fn (array $copie): bool => !$this->intact($this->cheminGarde($copie), $copie)));
    }

    /**
     * Dans la base configurée, qui doit être vide, et dans le stockage : aucun fichier déjà présent n'est remplacé.
     * Les fichiers perdus n'arrêtent rien : la base compte d'abord, et sans elle la séquence ne serait pas bloquée.
     *
     * @return array{Fiche, list<string>, list<string>} fiche, fichiers perdus, fichiers déjà présents mais différents
     */
    public function restaurer(string $nom): array
    {
        $fiche = $this->verifier($nom);
        if (!$this->base->estVide()) {
            throw new SauvegardeInvalide('base_pleine');
        }
        $this->base->remettre("$this->dossier/$nom.sql.gz");
        if ($this->base->compter() !== $fiche['tables'] || \count($this->base->declencheurs()) !== $fiche['declencheurs']) {
            throw new SauvegardeInvalide('difference');
        }
        $perdus = $differents = [];
        foreach ($fiche['fichiers'] as $fichier => $copie) {
            $cible = "$this->stockage/$fichier";
            if (is_file($cible)) {
                if (!$this->intact($cible, $copie)) {
                    $differents[] = $fichier;
                }
            } elseif (!$this->intact($this->cheminGarde($copie), $copie)) {
                $perdus[] = $fichier;
            } else {
                $this->systeme->copy($this->cheminGarde($copie), $cible);
            }
        }

        return [$fiche, $perdus, $differents];
    }

    /** @param Copie $copie */
    private function intact(string $chemin, array $copie): bool
    {
        return is_file($chemin) && filesize($chemin) === $copie['taille'] && hash_file('sha256', $chemin) === $copie['empreinte'];
    }

    /**
     * Un fichier de même taille et de même date qu'à la dernière sauvegarde n'est pas relu : il peut y en avoir des milliers.
     *
     * @return array<string, Copie>
     */
    private function garderFichiers(): array
    {
        $connus = [] === $this->lister() ? [] : $this->lire($this->lister()[0])['fichiers'];
        $gardes = [];
        if (!is_dir($this->stockage)) {
            return $gardes;
        }
        foreach ((new Finder())->files()->in($this->stockage)->exclude(self::EXPORTS)->sortByName() as $fichier) {
            $chemin = $fichier->getPathname();
            $relatif = str_replace('\\', '/', $fichier->getRelativePathname());
            try {
                $connu = $connus[$relatif] ?? null;
                if (null !== $connu && $connu['taille'] === $fichier->getSize() && $connu['modifie'] === $fichier->getMTime() && $this->tailleGardee($connu) === $connu['taille']) {
                    $gardes[$relatif] = $connu;
                    continue;
                }
                $modifie = $fichier->getMTime();
                // Copié sous un autre nom, puis renommé : une coupure ne laisse pas un fichier tronqué.
                $partiel = "$this->dossier/fichiers/en-cours.partiel";
                $this->systeme->copy($chemin, $partiel, true);
                $copie = ['empreinte' => (string) hash_file('sha256', $partiel), 'taille' => (int) filesize($partiel), 'modifie' => $modifie];
                $this->systeme->mkdir(\dirname($this->cheminGarde($copie)));
                // Ne remplace qu'un contenu identique, ou une copie abîmée depuis.
                $this->systeme->rename($partiel, $this->cheminGarde($copie), true);
                $gardes[$relatif] = $copie;
            } catch (\Throwable $erreur) {
                // Effacé par la purge ou par un utilisateur depuis le début de la sauvegarde.
                if (is_file($chemin)) {
                    throw $erreur;
                }
            }
        }

        return $gardes;
    }

    /** Vrai si le dossier des fichiers a disparu, ou s'est vidé alors qu'une sauvegarde gardée en contient. */
    private function fichiersDisparus(): bool
    {
        if (!is_dir($this->stockage)) {
            return true;
        }
        if ((new Finder())->files()->in($this->stockage)->exclude(self::EXPORTS)->hasResults()) {
            return false;
        }

        return array_any($this->lister(), fn (string $nom): bool => [] !== $this->lire($nom)['fichiers']);
    }

    /** @param Copie $copie */
    private function cheminGarde(array $copie): string
    {
        return "$this->dossier/fichiers/".substr($copie['empreinte'], 0, 2)."/$copie[empreinte]";
    }

    /** @param Copie $copie */
    private function tailleGardee(array $copie): ?int
    {
        $chemin = $this->cheminGarde($copie);

        return is_file($chemin) ? (int) filesize($chemin) : null;
    }

    /** @return Fiche */
    private function lire(string $nom): array
    {
        /** @var Fiche $fiche */
        $fiche = json_decode((string) file_get_contents("$this->dossier/$nom.json"), true, flags: \JSON_THROW_ON_ERROR);

        return $fiche;
    }

    /** Garde les dernières, et la première de chaque mois. */
    private function oublier(): void
    {
        $noms = $this->lister();
        $premieres = [];
        foreach (array_reverse($noms) as $nom) {
            $premieres[substr($nom, 0, 7)] ??= $nom;
        }
        $gardees = [...\array_slice($noms, 0, $this->quotidiennes), ...\array_slice(array_reverse(array_values($premieres)), 0, $this->mensuelles)];
        foreach (array_diff($noms, $gardees) as $nom) {
            $this->systeme->remove(["$this->dossier/$nom.json", "$this->dossier/$nom.sql.gz"]);
        }
        $cites = [];
        foreach ($this->lister() as $nom) {
            $cites += array_fill_keys(array_column($this->lire($nom)['fichiers'], 'empreinte'), true);
        }
        // Copies de base abandonnées par une panne : sans fiche, elles ne servent à rien.
        foreach (glob("$this->dossier/*.sql.gz") ?: [] as $copie) {
            if (!is_file(substr($copie, 0, -\strlen('.sql.gz')).'.json')) {
                $this->systeme->remove($copie);
            }
        }
        if (is_dir("$this->dossier/fichiers")) {
            foreach ((new Finder())->files()->in("$this->dossier/fichiers") as $fichier) {
                if (!isset($cites[$fichier->getFilename()])) {
                    $this->systeme->remove($fichier->getPathname());
                }
            }
        }
    }
}

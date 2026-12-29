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
 * Une sauvegarde = <nom>.sql.gz et <nom>.json, écrit en dernier : sans lui, elle est incomplète. Un fichier téléversé
 * n'est jamais modifié : il est gardé une seule fois, dans « fichiers », tant qu'une sauvegarde le cite.
 *
 * @phpstan-type Fiche array{nom: string, empreinte: string, tables: array<string, int>, declencheurs: int, derniere_valeur: int, fichiers: array<string, int>}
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

    /** @return Fiche */
    public function creer(): array
    {
        $this->systeme->mkdir($this->dossier, 0o700);
        $verrou = fopen("$this->dossier/.verrou", 'c');
        if (false === $verrou || !flock($verrou, \LOCK_EX | \LOCK_NB)) {
            throw new SauvegardeInvalide('en_cours');
        }
        try {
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
     * @return Fiche
     *
     * @throws SauvegardeInvalide si la sauvegarde est abîmée
     */
    public function verifier(string $nom): array
    {
        $chemin = "$this->dossier/$nom.json";
        if (!\in_array($nom, $this->lister(), true)) {
            throw new SauvegardeInvalide('inconnue', $nom);
        }
        /** @var Fiche $fiche */
        $fiche = json_decode((string) file_get_contents($chemin), true, flags: \JSON_THROW_ON_ERROR);
        if (!is_file("$this->dossier/$nom.sql.gz") || hash_file('sha256', "$this->dossier/$nom.sql.gz") !== $fiche['empreinte']) {
            throw new SauvegardeInvalide('base', $nom);
        }
        foreach ($fiche['fichiers'] as $fichier => $taille) {
            if (!is_file("$this->dossier/fichiers/$fichier") || filesize("$this->dossier/fichiers/$fichier") !== $taille) {
                throw new SauvegardeInvalide('fichier', $fichier);
            }
        }

        return $fiche;
    }

    /**
     * Dans la base configurée, qui doit être vide, et dans le stockage : aucun fichier déjà présent n'est remplacé.
     *
     * @return Fiche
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
        foreach (array_keys($fiche['fichiers']) as $fichier) {
            if (!is_file("$this->stockage/$fichier")) {
                $this->systeme->copy("$this->dossier/fichiers/$fichier", "$this->stockage/$fichier");
            }
        }

        return $fiche;
    }

    /** @return array<string, int> chemin => taille */
    private function garderFichiers(): array
    {
        $gardes = [];
        if (!is_dir($this->stockage)) {
            return $gardes;
        }
        foreach ((new Finder())->files()->in($this->stockage)->exclude(self::EXPORTS)->sortByName() as $fichier) {
            $relatif = str_replace('\\', '/', $fichier->getRelativePathname());
            $cible = "$this->dossier/fichiers/$relatif";
            try {
                if (!is_file($cible) || filesize($cible) !== $fichier->getSize()) {
                    // Copié sous un autre nom, puis renommé : une coupure ne laisse pas un fichier tronqué.
                    $this->systeme->copy($fichier->getPathname(), "$cible.partiel", true);
                    $this->systeme->rename("$cible.partiel", $cible, true);
                }
                $gardes[$relatif] = (int) filesize($cible);
            } catch (\Throwable $erreur) {
                // Effacé par la purge ou par un utilisateur depuis le début de la sauvegarde.
                if (is_file($fichier->getPathname())) {
                    throw $erreur;
                }
            }
        }

        return $gardes;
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
            /** @var Fiche $fiche */
            $fiche = json_decode((string) file_get_contents("$this->dossier/$nom.json"), true, flags: \JSON_THROW_ON_ERROR);
            $cites += $fiche['fichiers'];
        }
        // Copies de base abandonnées par une panne : sans fiche, elles ne servent à rien.
        foreach (glob("$this->dossier/*.sql.gz") ?: [] as $copie) {
            if (!is_file(substr($copie, 0, -\strlen('.sql.gz')).'.json')) {
                $this->systeme->remove($copie);
            }
        }
        if (is_dir("$this->dossier/fichiers")) {
            foreach ((new Finder())->files()->in("$this->dossier/fichiers") as $fichier) {
                if (!isset($cites[str_replace('\\', '/', $fichier->getRelativePathname())])) {
                    $this->systeme->remove($fichier->getPathname());
                }
            }
        }
    }
}

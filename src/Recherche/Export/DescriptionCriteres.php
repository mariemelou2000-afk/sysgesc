<?php

declare(strict_types=1);

namespace App\Recherche\Export;

use App\Recherche\CatalogueFiltres;
use App\Recherche\Dto\DemandeRecherche;
use App\Utilisateur\Entity\Utilisateur;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Recherche écrite en clair, dans la langue active : feuille « Critères » d'un export (docs/13 §4). */
final readonly class DescriptionCriteres
{
    public function __construct(private CatalogueFiltres $catalogue, private TranslatorInterface $traducteur)
    {
    }

    /** @return list<string> une ligne par condition */
    public function decrire(DemandeRecherche $demande, Utilisateur $compte): array
    {
        $lignes = [];
        if ('' !== trim($demande->recherche)) {
            $lignes[] = $this->texte('mots', ['%mots%' => trim($demande->recherche)]);
        }
        if ($demande->a_valider) {
            $lignes[] = $this->texte('a_valider');
        }
        if (null !== $demande->selection) {
            $lignes[] = $this->texte('selection', ['%nombre%' => (string) \count($demande->selection)]);
        }
        if (null !== $demande->filtre) {
            [$libelles, $listes] = $this->libelles($compte);
            $elements = 'ET' === ($demande->filtre['groupe'] ?? null) ? self::elements($demande->filtre) : [$demande->filtre];
            foreach ($elements as $element) {
                $lignes[] = $this->noeud($element, $libelles, $listes);
            }
        }

        return [] === $lignes ? [$this->texte('aucun')] : $lignes;
    }

    /**
     * @param array<array-key, mixed>              $noeud    déjà accepté par la recherche
     * @param array<string, array{string, string}> $libelles champ => libellé et liste
     * @param array<string, array<string, string>> $listes   liste => code => libellé
     */
    private function noeud(array $noeud, array $libelles, array $listes): string
    {
        $groupe = self::mot($noeud['groupe'] ?? null);
        if ('' !== $groupe) {
            return $this->texte("groupe.$groupe", ['%conditions%' => implode(' ; ', array_map(fn (array $e): string => $this->noeud($e, $libelles, $listes), self::elements($noeud)))]);
        }
        $champ = self::mot($noeud['champ'] ?? null);
        [$libelle, $liste] = $libelles[$champ] ?? [$champ, ''];
        $valeur = $noeud['valeur'] ?? null;
        $noms = $listes[$liste] ?? [];
        if (\is_array($valeur) && !array_is_list($valeur)) {
            $morceaux = [];
            foreach ($valeur as $cle => $partie) {
                $morceaux[] = $this->texte("partie.$cle", ['%valeur%' => self::mot($partie)]);
            }
            $valeurs = implode(', ', $morceaux);
        } else {
            $valeurs = implode(', ', array_map(static fn (mixed $v): string => $noms[self::mot($v)] ?? self::mot($v), (array) $valeur));
        }

        return trim($this->texte('filtre', ['%champ%' => $libelle, '%comparaison%' => $this->texte('operateur.'.self::mot($noeud['operateur'] ?? null)), '%valeur%' => $valeurs]));
    }

    /** @return array{array<string, array{string, string}>, array<string, array<string, string>>} */
    private function libelles(Utilisateur $compte): array
    {
        $catalogue = $this->catalogue->decrire($compte);
        $libelles = [];
        foreach ($catalogue['groupes'] as $groupe) {
            foreach ($groupe['champs'] as $champ) {
                $libelles[$champ['code']] = [$champ['libelle'], $champ['liste'] ?? ''];
            }
        }

        return [$libelles, array_map(static fn (array $liste): array => array_column($liste, 'libelle', 'code'), $catalogue['listes'])];
    }

    /**
     * @param array<array-key, mixed> $groupe
     *
     * @return list<array<array-key, mixed>>
     */
    private static function elements(array $groupe): array
    {
        return array_values(array_filter((array) ($groupe['elements'] ?? []), is_array(...)));
    }

    private static function mot(mixed $valeur): string
    {
        return \is_scalar($valeur) ? (string) $valeur : '';
    }

    /** @param array<string, string> $parametres */
    private function texte(string $cle, array $parametres = []): string
    {
        return $this->traducteur->trans("export.critere.$cle", $parametres);
    }
}

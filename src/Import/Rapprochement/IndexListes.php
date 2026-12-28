<?php

declare(strict_types=1);

namespace App\Import\Rapprochement;

use App\Commun\Normalisation;

/**
 * Reconnaît une valeur du fichier dans une liste : code, libellé français ou anglais, puis graphies de
 * alias_import, numéros (« 3e » pour « III ») et caractères perdus. Deux éléments possibles : aucun n'est choisi.
 */
final class IndexListes
{
    /** Au plus ce nombre d'éléments : tous sont proposés. */
    private const int LISTE_COURTE = 12;
    private const int PROPOSITIONS = 5;

    /** @var array<string, array<array-key, array<int, Element>>> liste => clé => éléments, par identifiant */
    private array $cles = [];
    /** @var array<string, array<array-key, array<int, Element>>> mêmes clés, numéros en chiffres romains */
    private array $numerotees = [];

    /**
     * @param array<string, list<Element>>            $elements par liste, éléments actifs
     * @param array<string, array<array-key, string>> $alias    par liste : graphie normalisée => code de l'élément
     */
    public function __construct(private readonly array $elements, private readonly array $alias)
    {
        foreach ($elements as $liste => $choix) {
            foreach ($choix as $element) {
                foreach ([$element->code, $element->libelleFr, $element->libelleEn] as $texte) {
                    // « Polyvalent (général et technique) » se reconnaît aussi à « Polyvalent ».
                    foreach ([$texte, (string) preg_replace('/\([^)]*\)/', '', $texte)] as $forme) {
                        $cle = Normalisation::cle($forme);
                        if ('' !== $cle) {
                            $this->cles[$liste][$cle][$element->id] = $element;
                            $this->numerotees[$liste][Normalisation::ordinaux($cle)][$element->id] = $element;
                        }
                    }
                }
            }
        }
    }

    public function trouver(string $liste, string $valeur): Resultat
    {
        $candidats = $this->candidats($liste, $valeur);

        return 1 === \count($candidats) ? new Resultat($candidats[0]) : new Resultat(null, [] === $candidats ? $this->proches($liste, $valeur) : $candidats);
    }

    /** Le département et la région lèvent les homonymes ; s'ils contredisent un nom unique, celui-ci l'emporte. */
    public function arrondissement(string $valeur, ?Element $departement, ?Element $region): Resultat
    {
        $candidats = $this->candidats('arrondissement', $valeur);
        $proches = [] === $candidats ? $this->proches('arrondissement', $valeur) : $candidats;
        foreach ([[$departement, static fn (Element $a): ?string => $a->departement], [$region, static fn (Element $a): ?string => $a->region]] as [$parent, $lien]) {
            $retenus = null === $parent ? [] : array_values(array_filter($candidats, static fn (Element $a): bool => $lien($a) === $parent->code));
            $candidats = [] === $retenus ? $candidats : $retenus;
        }

        return 1 === \count($candidats) ? new Resultat($candidats[0]) : new Resultat(null, $proches);
    }

    public function parCode(string $liste, string $code): ?Element
    {
        return array_find($this->elements[$liste] ?? [], static fn (Element $e): bool => $e->code === $code);
    }

    /** @return list<Element> */
    private function candidats(string $liste, string $valeur): array
    {
        $cle = Normalisation::cle($valeur);
        if ('' === $cle) {
            return [];
        }
        $trouves = $this->cles[$liste][$cle] ?? null;
        if (null === $trouves && isset($this->alias[$liste][$cle])) {
            $cible = $this->parCode($liste, $this->alias[$liste][$cle]);
            $trouves = null === $cible ? null : [$cible];
        }
        $trouves ??= $this->numerotees[$liste][Normalisation::ordinaux($cle)] ?? null;
        // Un joker seul, ou presque, conviendrait à tout.
        if (null === $trouves && str_contains($cle, Normalisation::JOKER) && \strlen(str_replace([Normalisation::JOKER, ' '], '', $cle)) >= 3) {
            $motif = '/^'.str_replace(preg_quote(Normalisation::JOKER, '/'), '[A-Z0-9 ]{0,3}', preg_quote($cle, '/')).'$/';
            $trouves = [];
            foreach ($this->cles[$liste] ?? [] as $connue => $elements) {
                $trouves += 1 === preg_match($motif, (string) $connue) ? $elements : [];
            }
        }

        return array_values($trouves ?? []);
    }

    /** @return list<Element> */
    private function proches(string $liste, string $valeur): array
    {
        $elements = $this->elements[$liste] ?? [];
        if (\count($elements) <= self::LISTE_COURTE) {
            return $elements;
        }
        $cle = substr(Normalisation::cle($valeur), 0, 100);
        $distances = $parId = [];
        foreach ($this->cles[$liste] ?? [] as $connue => $porteurs) {
            $distance = levenshtein($cle, (string) $connue);
            foreach ($porteurs as $id => $element) {
                $parId[$id] = $element;
                $distances[$id] = min($distances[$id] ?? \PHP_INT_MAX, $distance);
            }
        }
        $limite = max(2, intdiv(\strlen($cle), 2));
        $distances = array_filter($distances, static fn (int $d): bool => $d <= $limite);
        asort($distances);

        return array_map(static fn (int $id): Element => $parId[$id], \array_slice(array_keys($distances), 0, self::PROPOSITIONS));
    }
}

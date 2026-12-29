<?php

declare(strict_types=1);

namespace App\Extension;

use App\Codification\BlocMatricule;
use App\Commun\Langue\Langue;
use App\Etablissement\Entity\Acte;
use App\Etablissement\Entity\Etablissement;
use App\Referentiel\Entity\Referentiel;

/** Ce qu'une extension peut changer, figé avant et après son application : renommer une liste n'y touche pas. */
final class EtatEtablissement
{
    /** @return array<string, list<array{code: string, libelle_fr: string, libelle_en: string|null}>> */
    public static function figer(Etablissement $e): array
    {
        $figer = static fn (?Referentiel ...$elements): array => array_map(
            static fn (Referentiel $r): array => ['code' => $r->getCode(), 'libelle_fr' => $r->getLibelleFr(), 'libelle_en' => $r->getLibelleEn()],
            array_values(array_filter($elements)),
        );
        $natures = $e->getNatures();
        usort($natures, static fn (Referentiel $a, Referentiel $b): int => $a->getCode() <=> $b->getCode());

        return [
            'type_enseignement' => $figer($e->getTypeEnseignement()),
            'direction' => $figer($e->getDirectionCourante()),
            'sous_systeme' => $figer($e->sousSysteme),
            'cycle' => $figer($e->cycle),
            'natures' => $figer(...$natures),
        ];
    }

    /** @return list<array{champ: string, avant: list<array{code: string, libelle: string}>, apres: list<array{code: string, libelle: string}>}> */
    public static function changements(Acte $acte, Langue $langue): array
    {
        return array_map(static fn (string $champ): array => [
            'champ' => $champ,
            'avant' => self::traduire($acte->getEtatAvant()[$champ] ?? [], $langue),
            'apres' => self::traduire($acte->getEtatApres()[$champ] ?? [], $langue),
        ], $acte->champsChanges());
    }

    /**
     * @param list<array{code: string, libelle_fr: string, libelle_en: string|null}> $elements
     *
     * @return list<array{code: string, libelle: string}>
     */
    private static function traduire(array $elements, Langue $langue): array
    {
        return array_map(static fn (array $r): array => [
            'code' => $r['code'],
            'libelle' => Langue::Anglais === $langue && '' !== trim((string) $r['libelle_en']) ? (string) $r['libelle_en'] : $r['libelle_fr'],
        ], $elements);
    }

    /**
     * Parties du matricule que la fiche ne donne plus comme à l'attribution : elles ne se recalculent pas (RG-10).
     *
     * @param iterable<Acte> $actes
     *
     * @return list<BlocMatricule>
     */
    public static function blocs(iterable $actes): array
    {
        $blocs = [];
        foreach ($actes as $acte) {
            foreach ($acte->champsChanges() as $champ) {
                $bloc = match ($champ) {
                    'type_enseignement', 'natures' => BlocMatricule::Type,
                    'sous_systeme' => BlocMatricule::SousSysteme,
                    'cycle' => BlocMatricule::Cycles,
                    default => null,
                };
                if (null !== $bloc && !\in_array($bloc, $blocs, true)) {
                    $blocs[] = $bloc;
                }
            }
        }

        return $blocs;
    }
}

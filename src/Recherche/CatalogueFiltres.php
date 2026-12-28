<?php

declare(strict_types=1);

namespace App\Recherche;

use App\Acces\Droits;
use App\Commun\Langue\Libelleur;
use App\Recherche\Champ\Champ;
use App\Recherche\Champ\ChampsDerives;
use App\Recherche\Champ\ChampsFixes;
use App\Recherche\Champ\Valeurs;
use App\Recherche\Entity\ChampFiltrable;
use App\Referentiel\Entity\Commodite;
use App\Referentiel\Entity\TypeLocal;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Filtres ouverts à un compte (US-090, docs/13 §3.5). Tout ce qui n'y figure pas est refusé par la recherche. */
final readonly class CatalogueFiltres
{
    public const array GROUPES = ['identite', 'matricule', 'actes', 'statut', 'localisation', 'personnes', 'classes', 'equipements', 'foncier', 'medias', 'tracabilite'];

    public function __construct(
        private EntityManagerInterface $em,
        private Droits $droits,
        private Libelleur $libelleur,
        private Valeurs $valeurs,
        private SynchronisationFiltres $synchronisation,
        private TranslatorInterface $traducteur,
    ) {
    }

    /** @return array<string, Champ> par code, sans ceux que le compte n'a pas le droit d'employer ni ceux qui sont désactivés */
    public function champs(Utilisateur $compte): array
    {
        $champs = [];
        foreach ($this->actifs() as [$champ]) {
            if (null === $champ->permission || $this->droits->possede($compte, $champ->permission)) {
                $champs[$champ->code] = $champ;
            }
        }

        return $champs;
    }

    /** @return array{groupes: list<array{code: string, libelle: string, champs: list<array{code: string, libelle: string, type: string, operateurs: list<string>, liste: string|null}>}>, listes: array<string, list<array{code: string, libelle: string, groupe: string|null}>>} dans la langue de l'utilisateur */
    public function decrire(Utilisateur $compte): array
    {
        $permis = $this->champs($compte);
        $groupes = array_fill_keys(self::GROUPES, []);
        $listes = [];
        foreach ($this->actifs() as [$champ, $ligne]) {
            if (!isset($permis[$champ->code])) {
                continue;
            }
            $groupes[$champ->groupe][] = [
                'code' => $champ->code,
                'libelle' => null === $ligne ? $this->synchronisation->libelle($champ->code) : $this->libelleur->libelle($ligne),
                'type' => $champ->type->value,
                'operateurs' => array_map(static fn (Operateur $o): string => $o->value, $champ->operateurs),
                'liste' => $champ->liste,
            ];
            if (null !== $champ->liste) {
                $listes[$champ->liste] ??= $this->valeurs->proposer($champ->liste);
            }
        }
        $presents = array_filter($groupes);

        return [
            'groupes' => array_map(fn (string $g, array $c): array => ['code' => $g, 'libelle' => $this->traducteur->trans("filtre.groupe.$g"), 'champs' => $c], array_keys($presents), array_values($presents)),
            'listes' => $listes,
        ];
    }

    /** @return list<array{Champ, ChampFiltrable|null}> dans l'ordre choisi par l'administration */
    private function actifs(): array
    {
        $lignes = [];
        foreach ($this->em->getRepository(ChampFiltrable::class)->findAll() as $ligne) {
            $lignes[$ligne->getSource().'|'.(Champ::FIXE === $ligne->getSource() ? $ligne->getCode() : '')] = $ligne;
        }
        $champs = ChampsFixes::tous();
        foreach ([Commodite::class, TypeLocal::class] as $classe) {
            foreach ($this->em->getRepository($classe)->findBy([], ['rang' => 'ASC', 'id' => 'ASC']) as $element) {
                $champs[] = ChampsDerives::champ($element);
            }
        }
        $actifs = [];
        foreach ($champs as $rang => $champ) {
            $ligne = $lignes[$champ->source.'|'.(Champ::FIXE === $champ->source ? $champ->code : '')] ?? null;
            if (null === $ligne || $ligne->estActif()) {
                $actifs[] = [$ligne?->getRang() ?? $rang, $rang, $champ, $ligne];
            }
        }
        usort($actifs, static fn (array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

        return array_map(static fn (array $a): array => [$a[2], $a[3]], $actifs);
    }
}

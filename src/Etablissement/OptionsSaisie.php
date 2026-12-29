<?php

declare(strict_types=1);

namespace App\Etablissement;

use App\Referentiel\EffetExtension;
use App\Referentiel\Entity\Branche;
use App\Referentiel\Entity\Cycle;
use App\Referentiel\Entity\ModeFonctionnement;
use App\Referentiel\Entity\NatureTechnique;
use App\Referentiel\Entity\Ordre;
use App\Referentiel\Entity\RaisonNonFonctionnel;
use App\Referentiel\Entity\Referentiel;
use App\Referentiel\Entity\Regime;
use App\Referentiel\Entity\SousSysteme;
use App\Referentiel\Entity\StatutEtablissement;
use App\Referentiel\Entity\TypeEnseignement;
use App\Referentiel\Entity\TypeExtension;
use App\Referentiel\Entity\TypePiece;
use App\Referentiel\Entity\Zone;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;

/** Choix proposés par les formulaires de la fiche, limités au périmètre du compte (docs/03 §5). */
final readonly class OptionsSaisie
{
    public function __construct(
        private EntityManagerInterface $em,
        private Liens $liens,
        private ChoixPermis $choix,
    ) {
    }

    /** @return array<string, mixed> */
    public function pour(Utilisateur $compte): array
    {
        $types = $this->choix->types($compte);

        return [
            // Vide : aucune limite. Sinon, secteur et branche doivent tenir dans une ligne de la direction du type.
            'limites' => $this->choix->limites($compte),
            'types_enseignement' => array_map(fn (TypeEnseignement $t): array => [
                ...$this->liens->lien($t), 'direction' => $this->liens->lien($t->direction),
                'necessite_natures' => $t->necessiteNatures, 'necessite_branche' => $t->necessiteBranche,
            ], $types),
            'ordres' => array_map(fn (Ordre $o): array => [...$this->liens->lien($o), 'secteur' => $o->secteur->value], $this->actifs(Ordre::class)),
            'branches' => array_map(fn (Branche $b): array => [...$this->liens->lien($b), 'type_enseignement' => $b->typeEnseignement->getId()], $this->actifs(Branche::class)),
            'natures' => $this->simples(NatureTechnique::class),
            'statuts' => array_map(fn (StatutEtablissement $s): array => [
                ...$this->liens->lien($s), 'defaut_creation' => $s->defautCreation,
                'selectionnable_creation' => $s->selectionnableCreation, 'raison_requise' => $s->raisonRequise,
            ], $this->actifs(StatutEtablissement::class)),
            'raisons' => $this->simples(RaisonNonFonctionnel::class),
            'sous_systemes' => $this->simples(SousSysteme::class),
            'cycles' => $this->simples(Cycle::class),
            'modes_fonctionnement' => $this->simples(ModeFonctionnement::class),
            'zones' => $this->simples(Zone::class),
            'regimes' => $this->simples(Regime::class),
            // Le passage au polyvalent a son propre parcours (RG-45).
            'types_extension' => array_map(fn (TypeExtension $t): array => [...$this->liens->lien($t), 'effet' => $t->effet->value], array_values(array_filter(
                $this->actifs(TypeExtension::class), static fn (TypeExtension $t): bool => EffetExtension::PassagePolyvalent !== $t->effet,
            ))),
            'types_piece' => array_values(array_filter($this->simples(TypePiece::class), static fn (array $t): bool => TypePiece::ATTESTATION_SIGNEE !== $t['code'])),
        ];
    }

    /**
     * @param class-string<Referentiel> $classe
     *
     * @return list<array{id: int|null, code: string, libelle: string}>
     */
    private function simples(string $classe): array
    {
        return array_map($this->liens->lien(...), $this->actifs($classe));
    }

    /**
     * @template T of Referentiel
     *
     * @param class-string<T> $classe
     *
     * @return list<T>
     */
    private function actifs(string $classe): array
    {
        return $this->em->getRepository($classe)->findBy(['actif' => true], ['rang' => 'ASC', 'id' => 'ASC']);
    }
}

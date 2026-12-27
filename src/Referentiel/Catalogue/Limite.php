<?php

declare(strict_types=1);

namespace App\Referentiel\Catalogue;

use App\Referentiel\Entity\FamilleNiveau;
use App\Referentiel\Entity\Niveau;
use App\Referentiel\Entity\OptionNiveau;
use App\Referentiel\Entity\Referentiel;
use App\Referentiel\Entity\Specialite;
use Doctrine\ORM\QueryBuilder;

/** Restreint les listes déléguées à certaines familles (RG-111) ; les autres listes ne sont pas touchées. */
final readonly class Limite
{
    /** Une spécialité n'a pas de famille : elles relèvent toutes de celle-ci (docs/12, 27/12/2026). */
    private const string FAMILLE_DES_SPECIALITES = 'TECHNIQUE';
    /** Listes gérables, puis listes seulement proposées dans leurs formulaires. */
    private const array GEREES = ['niveau', 'option_niveau'];
    private const array PROPOSEES = ['niveau' => ['famille_niveau', 'sous_systeme'], 'option_niveau' => ['niveau', 'famille_niveau'], 'specialite' => ['nature_technique']];

    /** @param non-empty-list<FamilleNiveau> $familles */
    public function __construct(private array $familles)
    {
    }

    /** @return list<string> */
    public function listesGerees(): array
    {
        return $this->avecSpecialites() ? [...self::GEREES, 'specialite'] : self::GEREES;
    }

    public function propose(string $liste): bool
    {
        return array_any($this->listesGerees(), static fn (string $geree) => $liste === $geree || \in_array($liste, self::PROPOSEES[$geree], true));
    }

    public function contient(?Referentiel $element): bool
    {
        return match (true) {
            $element instanceof FamilleNiveau => array_any($this->familles, static fn (FamilleNiveau $f) => $f->getId() === $element->getId()),
            $element instanceof Niveau => $this->contient($element->familleNiveau),
            $element instanceof OptionNiveau => $this->contient($element->getNiveau() ?? $element->getFamilleNiveau()),
            $element instanceof Specialite => $this->avecSpecialites(),
            default => null !== $element,
        };
    }

    /** Même règle que contient(), pour la base. L'élément s'appelle « e » dans la requête. */
    public function filtrer(QueryBuilder $requete, string $classe): void
    {
        $condition = match ($classe) {
            FamilleNiveau::class => 'e IN (:limite_familles)',
            Niveau::class => 'e.familleNiveau IN (:limite_familles)',
            OptionNiveau::class => 'e.familleNiveau IN (:limite_familles) OR e.niveau IN (SELECT limite_niveau.id FROM '.Niveau::class.' limite_niveau WHERE limite_niveau.familleNiveau IN (:limite_familles))',
            Specialite::class => $this->avecSpecialites() ? null : '1 = 0',
            default => null,
        };
        if (null === $condition) {
            return;
        }
        $requete->andWhere($condition);
        if (str_contains($condition, ':limite_familles')) {
            $requete->setParameter('limite_familles', $this->familles);
        }
    }

    private function avecSpecialites(): bool
    {
        return array_any($this->familles, static fn (FamilleNiveau $f) => self::FAMILLE_DES_SPECIALITES === $f->getCode());
    }
}

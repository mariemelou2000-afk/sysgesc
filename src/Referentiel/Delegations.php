<?php

declare(strict_types=1);

namespace App\Referentiel;

use App\Acces\FamillesDeleguees;
use App\Commun\Langue\Libelleur;
use App\Referentiel\Entity\DelegationReferentiel;
use App\Referentiel\Entity\FamilleNiveau;
use App\Utilisateur\Entity\PerimetreUtilisateur;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Délégation des listes d'une famille à une direction (US-025, RG-111). */
final readonly class Delegations implements FamillesDeleguees
{
    public function __construct(private EntityManagerInterface $em, private Libelleur $libelleur)
    {
    }

    public function pour(Utilisateur $compte): array
    {
        // Le global lecture n'a pas de direction : il ne donne rien à gérer.
        $directions = array_filter(array_map(static fn (PerimetreUtilisateur $ligne) => $ligne->getDirection(), $compte->getPerimetres()));
        if ([] === $directions) {
            return [];
        }
        /** @var list<FamilleNiveau> $familles */
        $familles = $this->em->createQuery(
            'SELECT f FROM '.FamilleNiveau::class.' f WHERE f.id IN (
                SELECT IDENTITY(d.familleNiveau) FROM '.DelegationReferentiel::class.' d WHERE d.actif = TRUE AND d.direction IN (:directions)
             ) ORDER BY f.rang, f.id',
        )->setParameter('directions', $directions)->getResult();

        return $familles;
    }

    /** @return list<array{id: int|null, direction: string, famille: string, actif: bool}> */
    public function presenter(): array
    {
        return array_map(fn (DelegationReferentiel $d): array => [
            'id' => $d->getId(),
            'direction' => $this->libelleur->libelle($d->direction),
            'famille' => $this->libelleur->libelle($d->familleNiveau),
            'actif' => $d->actif,
        ], $this->em->getRepository(DelegationReferentiel::class)->findBy([], ['id' => 'ASC']));
    }

    public function activer(int $id, bool $actif): void
    {
        $delegation = $this->em->find(DelegationReferentiel::class, $id) ?? throw new NotFoundHttpException();
        $delegation->actif = $actif;
        $this->em->flush();
    }
}

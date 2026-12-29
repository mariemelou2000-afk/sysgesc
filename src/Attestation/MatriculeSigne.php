<?php

declare(strict_types=1);

namespace App\Attestation;

use App\Attestation\Entity\Attestation;
use App\Commun\Erreur\ErreurMetier;
use App\Etablissement\Entity\Etablissement;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Dès qu'un scan signé est déposé, le matricule ne change plus jamais, même faux, même si l'attestation est annulée
 * ensuite (RG-10). La base le garantit aussi.
 */
final readonly class MatriculeSigne
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function est(Etablissement $etablissement): bool
    {
        return (bool) $this->em->createQuery('SELECT COUNT(a.id) FROM '.Attestation::class.' a WHERE a.etablissement = :fiche AND a.pieceSignee IS NOT NULL')
            ->setParameter('fiche', $etablissement)->getSingleScalarResult();
    }

    /** À appeler fiche verrouillée : le dépôt d'un scan prend le même verrou. */
    public function interdire(Etablissement $etablissement): void
    {
        if ($this->est($etablissement)) {
            throw new ErreurMetier('matricule.signe', statut: 409);
        }
    }
}

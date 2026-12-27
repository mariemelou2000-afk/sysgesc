<?php

declare(strict_types=1);

namespace App\Codification;

use App\Codification\Entity\RegleCodeType;
use App\Referentiel\Entity\Ordre;
use App\Referentiel\Entity\Referentiel;
use App\Referentiel\Secteur;
use Doctrine\ORM\EntityManagerInterface;

/** Format et unicité d'un code du matricule porté par une liste (docs/06 §1 et §4 bis). */
final readonly class ValidateurCode
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    /**
     * @param class-string<Referentiel|RegleCodeType> $classe
     * @param int|null                                $id      élément modifié
     * @param Secteur|null                            $secteur pour un ordre : un code se partage au sein d'un secteur seulement
     *
     * @return string|null clé de traduction du refus
     */
    public function refus(string $classe, string $code, int $minimum, int $maximum, ?int $id = null, ?Secteur $secteur = null): ?string
    {
        if (1 !== preg_match('/^[A-Z0-9]{'.$minimum.','.$maximum.'}$/D', $code)) {
            return $minimum === $maximum ? 'code_matricule.format' : 'code_matricule.format_variable';
        }
        /** @var list<Referentiel|RegleCodeType> $homonymes */
        $homonymes = $this->em->createQuery("SELECT e FROM $classe e WHERE e.codeMatricule = :code")->setParameter('code', $code)->getResult();
        foreach ($homonymes as $autre) {
            if ($autre->getId() === $id) {
                continue;
            }
            if ($autre instanceof Ordre) {
                if ($autre->secteur !== $secteur) {
                    return 'code_matricule.autre_secteur';
                }
                continue;
            }

            return 'code_matricule.pris';
        }

        return null;
    }
}

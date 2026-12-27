<?php

declare(strict_types=1);

namespace App\Codification;

use App\Referentiel\Entity\Arrondissement;
use App\Referentiel\Entity\Departement;
use App\Referentiel\Entity\Region;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Le code d'un arrondissement commence normalement par celui de son département, et celui-ci par
 * celui de sa région. Avertissement seulement, jamais un refus (referentiels/README.md, point 5).
 */
final readonly class CoherenceGeographique
{
    public function __construct(
        private EntityManagerInterface $em,
        private TranslatorInterface $traducteur,
    ) {
    }

    /** @return list<string> messages dans la langue de la requête */
    public function avertissements(object $element): array
    {
        return array_values(array_filter(match (true) {
            $element instanceof Region => [
                $this->enfants($element, $this->em->getRepository(Departement::class)->findBy(['region' => $element]), 'departements'),
            ],
            $element instanceof Departement => [
                $this->parent($element, $element->region->codeMatricule, 'region'),
                $this->enfants($element, $this->em->getRepository(Arrondissement::class)->findBy(['departement' => $element]), 'arrondissements'),
            ],
            $element instanceof Arrondissement => [$this->parent($element, $element->departement->codeMatricule, 'departement')],
            default => [],
        }));
    }

    private function parent(Departement|Arrondissement $element, ?string $attendu, string $cle): ?string
    {
        if (null === $attendu || self::commence($element->codeMatricule, $attendu)) {
            return null;
        }

        return $this->traducteur->trans("codification.avertissement.$cle", ['%code%' => $attendu]);
    }

    /** @param array<Departement|Arrondissement> $enfants */
    private function enfants(Region|Departement $element, array $enfants, string $cle): ?string
    {
        $code = (string) $element->codeMatricule;
        $ecarts = array_filter($enfants, static fn (Departement|Arrondissement $e): bool => !self::commence($e->codeMatricule, $code));

        return [] === $ecarts ? null : $this->traducteur->trans("codification.avertissement.$cle", ['%nombre%' => (string) \count($ecarts), '%code%' => $code]);
    }

    private static function commence(?string $code, string $prefixe): bool
    {
        return null === $code || str_starts_with($code, $prefixe);
    }
}

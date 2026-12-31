<?php

declare(strict_types=1);

namespace App\Etablissement;

use App\Etablissement\Entity\ClasseOuverte;
use App\Etablissement\Entity\Etablissement;
use App\Etablissement\Entity\Fondateur;
use App\Etablissement\Entity\Media;
use App\Etablissement\Entity\PieceJointe;
use App\Etablissement\Entity\PositionGps;
use App\Referentiel\Entity\CategorieMedia;
use App\Referentiel\Entity\TypePiece;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** Complétude du profil (US-064, RG-53, RG-01, docs/12 du 28/12/2026). Indicatif : ne bloque jamais rien. */
final readonly class Completude
{
    public function __construct(
        private EntityManagerInterface $em,
        private Equipements $equipements,
        private Chefs $chefs,
        #[Autowire(param: 'app.profil.galerie_minimum')]
        private int $galerieMinimum,
        #[Autowire(param: 'app.permissions.chef_par_etablissement')]
        private bool $chefParEtablissement,
    ) {
    }

    /** @return array{pourcentage: int, elements: list<array{code: string, fait: bool}>, galerie_minimum: int} à poids égal ; 100 seulement si tout est fait */
    public function calculer(Etablissement $etablissement): array
    {
        $elements = $this->elements($etablissement);

        return [
            'pourcentage' => [] === $elements ? 100 : intdiv(100 * \count(array_filter($elements)), \count($elements)),
            'elements' => array_map(static fn (string $code, bool $fait): array => ['code' => $code, 'fait' => $fait], array_keys($elements), array_values($elements)),
            'galerie_minimum' => $this->galerieMinimum,
        ];
    }

    /**
     * Reste-t-il quelque chose que l'établissement peut compléter seul ? Une position déjà proposée attend un agent,
     * les classes attendent un sous-système et le diplôme se dépose au ministère.
     */
    public function dependDeLui(Etablissement $etablissement): bool
    {
        $manquants = array_filter($this->elements($etablissement), static fn (bool $fait): bool => !$fait);
        unset($manquants['DIPLOME']);
        if (!$this->chefParEtablissement) {
            unset($manquants['CHEF']);
        }
        if (null === $etablissement->sousSysteme) {
            unset($manquants['CLASSES']);
        }
        if (isset($manquants['POSITION']) && $this->existe(PositionGps::class, $etablissement, ['statut' => StatutPosition::EnAttente])) {
            unset($manquants['POSITION']);
        }

        return [] !== $manquants;
    }

    /** @return array<string, bool> élément qui concerne cet établissement => fait */
    private function elements(Etablissement $etablissement): array
    {
        $elements = [];
        $photos = $this->photos($etablissement);
        foreach ([CategorieMedia::LOGO => 1, CategorieMedia::COUVERTURE => 1, CategorieMedia::GALERIE => $this->galerieMinimum] as $code => $minimum) {
            // Une catégorie désactivée ne peut plus être complétée.
            if (isset($photos[$code])) {
                $elements[$code] = $photos[$code] >= $minimum;
            }
        }
        $elements['POSITION'] = null !== $etablissement->getPosition();
        $elements['CLASSES'] = $this->existe(ClasseOuverte::class, $etablissement);
        $elements['COMMODITES'] = $this->equipements->toutRepondu($etablissement);
        $elements['DEVISE'] = null !== $etablissement->devise;
        $elements['CHEF'] = null !== $this->chefs->actuel($etablissement);
        // Rien n'est demandé sur le fondateur d'un établissement public (RG-35).
        if ($etablissement->aUnFondateur() && TypePersonne::Physique === $this->em->getRepository(Fondateur::class)->findOneBy(['etablissement' => $etablissement])?->getTypePersonne()) {
            $diplome = $this->em->getRepository(TypePiece::class)->findOneBy(['code' => TypePiece::DIPLOME_FONDATEUR, 'actif' => true]);
            if (null !== $diplome) {
                $elements['DIPLOME'] = $this->existe(PieceJointe::class, $etablissement, ['typePiece' => $diplome]);
            }
        }

        return $elements;
    }

    /** @return array<string, int> photos non rejetées, par catégorie active */
    private function photos(Etablissement $etablissement): array
    {
        /** @var list<array{code: string, nombre: int}> $lignes */
        $lignes = $this->em->createQuery('SELECT c.code, COUNT(m.id) AS nombre FROM '.CategorieMedia::class.' c
                LEFT JOIN '.Media::class.' m WITH m.categorieMedia = c AND m.etablissement = :etablissement AND m.statut <> :rejete
                WHERE c.actif = true GROUP BY c.id, c.code')
            ->setParameter('etablissement', $etablissement)->setParameter('rejete', StatutMedia::Rejete->value)->getArrayResult();

        return array_map(intval(...), array_column($lignes, 'nombre', 'code'));
    }

    /**
     * @param class-string         $classe
     * @param array<string, mixed> $criteres
     */
    private function existe(string $classe, Etablissement $etablissement, array $criteres = []): bool
    {
        return $this->em->getRepository($classe)->count(['etablissement' => $etablissement, ...$criteres]) > 0;
    }
}

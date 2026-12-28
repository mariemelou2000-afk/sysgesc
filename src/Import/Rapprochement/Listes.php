<?php

declare(strict_types=1);

namespace App\Import\Rapprochement;

use App\Import\Entity\AliasImport;
use App\Referentiel\Entity\Arrondissement;
use App\Referentiel\Entity\Branche;
use App\Referentiel\Entity\Cycle;
use App\Referentiel\Entity\Departement;
use App\Referentiel\Entity\Direction;
use App\Referentiel\Entity\ModeFonctionnement;
use App\Referentiel\Entity\NatureTechnique;
use App\Referentiel\Entity\Ordre;
use App\Referentiel\Entity\RaisonNonFonctionnel;
use App\Referentiel\Entity\Referentiel;
use App\Referentiel\Entity\Regime;
use App\Referentiel\Entity\Region;
use App\Referentiel\Entity\SousSysteme;
use App\Referentiel\Entity\StatutEtablissement;
use App\Referentiel\Entity\TypeEnseignement;
use App\Referentiel\Entity\Zone;
use Doctrine\ORM\EntityManagerInterface;

/** Listes citées par le fichier d'import, sous le nom de leur table. */
final readonly class Listes
{
    /** @var array<string, class-string<Referentiel>> */
    public const array CLASSES = [
        'ordre' => Ordre::class, 'type_enseignement' => TypeEnseignement::class, 'branche' => Branche::class, 'nature_technique' => NatureTechnique::class,
        'sous_systeme' => SousSysteme::class, 'cycle' => Cycle::class, 'mode_fonctionnement' => ModeFonctionnement::class, 'regime' => Regime::class,
        'region' => Region::class, 'departement' => Departement::class, 'arrondissement' => Arrondissement::class, 'zone' => Zone::class,
        'statut_etablissement' => StatutEtablissement::class, 'raison_non_fonctionnel' => RaisonNonFonctionnel::class, 'direction' => Direction::class,
    ];

    public function __construct(private EntityManagerInterface $em)
    {
    }

    /** À garder pour tout un paquet : lit toutes les listes. */
    public function index(): IndexListes
    {
        $elements = $alias = [];
        foreach (self::CLASSES as $liste => $classe) {
            $elements[$liste] = array_map(self::reduire(...), $this->em->getRepository($classe)->findBy(['actif' => true], ['rang' => 'ASC', 'id' => 'ASC']));
        }
        foreach ($this->em->getRepository(AliasImport::class)->findAll() as $a) {
            $alias[$a->getListe()][$a->getAliasNormalise()] = $a->getCibleCode();
        }

        return new IndexListes($elements, $alias);
    }

    private static function reduire(Referentiel $e): Element
    {
        $departement = $e instanceof Arrondissement ? $e->departement : null;
        $region = $departement->region ?? ($e instanceof Departement ? $e->region : null);

        return new Element((int) $e->getId(), $e->getCode(), $e->getLibelleFr(), '' === trim((string) $e->getLibelleEn()) ? $e->getLibelleFr() : (string) $e->getLibelleEn(), $departement?->getCode(), $region?->getCode());
    }
}

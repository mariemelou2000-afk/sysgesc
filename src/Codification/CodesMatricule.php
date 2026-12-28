<?php

declare(strict_types=1);

namespace App\Codification;

use App\Codification\Entity\RegleCodeType;
use App\Referentiel\Entity\Arrondissement;
use App\Referentiel\Entity\Cycle;
use App\Referentiel\Entity\ModeFonctionnement;
use App\Referentiel\Entity\Ordre;
use App\Referentiel\Entity\Referentiel;
use App\Referentiel\Entity\SousSysteme;
use Doctrine\ORM\EntityManagerInterface;

/** Codes en vigueur, y compris ceux des éléments désactivés : un matricule ancien peut les porter. */
final readonly class CodesMatricule
{
    private const array LISTES = [
        BlocMatricule::Ordre->value => Ordre::class,
        BlocMatricule::SousSysteme->value => SousSysteme::class,
        BlocMatricule::Mode->value => ModeFonctionnement::class,
        BlocMatricule::Cycles->value => Cycle::class,
    ];

    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function decodeur(): DecodeurMatricule
    {
        $codes = [];
        /** @var list<Arrondissement> $arrondissements */
        $arrondissements = $this->em->createQuery('SELECT a, d, r FROM '.Arrondissement::class.' a JOIN a.departement d JOIN d.region r WHERE a.codeMatricule IS NOT NULL')->getResult();
        foreach ($arrondissements as $a) {
            $codes[BlocMatricule::Localisation->value][(string) $a->codeMatricule][] = [
                'region' => self::figer($a->departement->region, $a->departement->region->codeMatricule),
                'departement' => self::figer($a->departement, $a->departement->codeMatricule),
                'arrondissement' => self::figer($a, $a->codeMatricule),
            ];
        }
        foreach (self::LISTES as $bloc => $classe) {
            foreach ($this->em->getRepository($classe)->findAll() as $element) {
                $codes[$bloc][$element->codeMatricule][] = [$bloc => self::figer($element, $element->codeMatricule)];
            }
        }
        foreach ($this->em->getRepository(RegleCodeType::class)->findAll() as $regle) {
            $codes[BlocMatricule::Type->value][$regle->codeMatricule][] = [BlocMatricule::Type->value => [
                ...self::figer($regle->getTypeEnseignement(), $regle->codeMatricule),
                'regle' => $regle->getSignatureNatures(),
                'natures' => '' === $regle->getSignatureNatures() ? [] : explode('+', $regle->getSignatureNatures()),
            ]];
        }

        return new DecodeurMatricule($codes);
    }

    /** @return array{code: string, code_matricule: string|null, libelle_fr: string, libelle_en: string|null} */
    public static function figer(Referentiel $element, ?string $codeMatricule): array
    {
        return ['code' => $element->getCode(), 'code_matricule' => $codeMatricule, 'libelle_fr' => $element->getLibelleFr(), 'libelle_en' => $element->getLibelleEn()];
    }
}

<?php

declare(strict_types=1);

namespace App\Codification;

use App\Codification\Entity\RegleCodeType;
use App\Referentiel\Entity\Arrondissement;
use App\Referentiel\Entity\Cycle;
use App\Referentiel\Entity\Departement;
use App\Referentiel\Entity\ModeFonctionnement;
use App\Referentiel\Entity\Ordre;
use App\Referentiel\Entity\Referentiel;
use App\Referentiel\Entity\Region;
use App\Referentiel\Entity\SousSysteme;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

/** Compte sur l'instantané du matricule : la fiche a pu changer depuis (US-013, US-041). */
#[AsAlias(CompteurEtablissements::class)]
final readonly class CompteurImmatricules implements CompteurEtablissements
{
    public function __construct(private Connection $base)
    {
    }

    public function compter(Referentiel|RegleCodeType $element): int
    {
        if ($element instanceof RegleCodeType) {
            return $this->nombre([
                '$.type.code' => $element->getTypeEnseignement()->getCode(),
                '$.type.regle' => $element->getSignatureNatures(),
                '$.type.code_matricule' => $element->codeMatricule,
            ]);
        }
        [$bloc, $code] = match (true) {
            $element instanceof Region => ['region', $element->codeMatricule],
            $element instanceof Departement => ['departement', $element->codeMatricule],
            $element instanceof Arrondissement => ['arrondissement', $element->codeMatricule],
            $element instanceof Ordre => ['ordre', $element->codeMatricule],
            $element instanceof SousSysteme => ['sous_systeme', $element->codeMatricule],
            $element instanceof ModeFonctionnement => ['mode', $element->codeMatricule],
            $element instanceof Cycle => ['cycles', $element->codeMatricule],
            default => ['', null],
        };

        return null === $code ? 0 : $this->nombre(["$.$bloc.code" => $element->getCode(), "$.$bloc.code_matricule" => $code]);
    }

    /** @param array<string, string> $valeurs chemin dans l'instantané => valeur */
    private function nombre(array $valeurs): int
    {
        $conditions = implode('', array_fill(0, \count($valeurs), ' AND JSON_VALUE(matricule_instantane, ?) = ?'));
        $parametres = [];
        foreach ($valeurs as $chemin => $valeur) {
            array_push($parametres, $chemin, $valeur);
        }
        $nombre = $this->base->fetchOne("SELECT COUNT(*) FROM etablissement WHERE matricule IS NOT NULL$conditions", $parametres);

        return is_numeric($nombre) ? (int) $nombre : 0;
    }
}

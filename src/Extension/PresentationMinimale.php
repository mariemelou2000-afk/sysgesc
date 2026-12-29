<?php

declare(strict_types=1);

namespace App\Extension;

use App\Commun\Langue\Libelleur;
use App\Etablissement\Entity\Etablissement;
use App\Recherche\Champ\Valeurs;

/** Les huit champs de l'exception B (docs/03 §4), et aucun autre : pas même l'identifiant de la fiche. */
final readonly class PresentationMinimale
{
    public function __construct(private Libelleur $libelleur, private Valeurs $valeurs)
    {
    }

    /** @return array{nom: string, matricule: string|null, type: string, ordre: string, secteur: string, sous_systeme: string|null, arrondissement: string|null, statut: string} */
    public function presenter(Etablissement $e): array
    {
        $libelle = $this->libelleur->libelle(...);

        return [
            'nom' => $e->getNom(),
            'matricule' => $e->getMatricule(),
            'type' => $libelle($e->getTypeEnseignement()),
            'ordre' => $libelle($e->getOrdre()),
            'secteur' => array_column($this->valeurs->proposer('secteur'), 'libelle', 'code')[$e->getSecteur()->value] ?? '',
            'sous_systeme' => null === $e->sousSysteme ? null : $libelle($e->sousSysteme),
            'arrondissement' => null === $e->arrondissement ? null : $libelle($e->arrondissement),
            'statut' => $libelle($e->getStatut()),
        ];
    }
}

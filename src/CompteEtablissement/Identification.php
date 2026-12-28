<?php

declare(strict_types=1);

namespace App\CompteEtablissement;

use App\CompteEtablissement\Dto\SaisieIdentification;
use App\Etablissement\Chefs;
use App\Etablissement\Entity\Acte;
use App\Etablissement\Entity\Etablissement;
use App\Utilisateur\Entity\Utilisateur;
use App\Utilisateur\Repository\UtilisateurRepository;
use Doctrine\ORM\EntityManagerInterface;

/** Compare les quatre informations au dossier (RG-122). Tout est comparé dans tous les cas : la durée ne dit pas ce qui est faux. */
final readonly class Identification
{
    public function __construct(
        private EntityManagerInterface $em,
        private Rapprochement $rapprochement,
        private Chefs $chefs,
        private ParametresInscription $parametres,
        private UtilisateurRepository $comptes,
    ) {
    }

    public function comparer(SaisieIdentification $saisie): Concordance
    {
        $matricule = Rapprochement::matricule($saisie->matricule);
        $etablissement = '' === $matricule ? null : $this->em->getRepository(Etablissement::class)->findOneBy(['matricule' => $matricule]);
        $chef = null === $etablissement ? null : $this->chefs->actuel($etablissement);
        $ouverture = null === $etablissement ? null : $this->em->getRepository(Acte::class)->findOneBy(['etablissement' => $etablissement, 'unicite' => Acte::OUVERTURE]);
        $ecarts = array_keys(array_filter([
            'matricule' => null === $etablissement,
            'nom' => !$this->rapprochement->nom($saisie->nom, $etablissement?->getNom() ?? '-'),
            'chef' => !$this->rapprochement->personne($saisie->chef, $chef->nom ?? '-'),
            'reference' => $this->parametres->exigerReference && !$this->rapprochement->reference($saisie->reference, $ouverture?->getReference() ?? '-'),
        ]));

        return new Concordance(
            $matricule, $etablissement, $ecarts,
            null !== $etablissement && AccesCompte::estEligible($etablissement),
            null !== $etablissement && null !== $this->compteOuvert($etablissement),
        );
    }

    /** Compte qui empêche une nouvelle inscription ; pas celui qui attend encore son activation. */
    public function compteOuvert(Etablissement $etablissement): ?Utilisateur
    {
        $compte = $this->compte($etablissement);

        return true === $compte?->attendActivation() ? null : $compte;
    }

    public function compte(Etablissement $etablissement): ?Utilisateur
    {
        return $this->comptes->deLEtablissement((int) $etablissement->getId());
    }
}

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

/**
 * Compare les quatre informations au dossier (RG-122). Tout est lu et comparé dans tous les cas, même pour un matricule
 * inconnu : la durée ne dit pas ce qui est faux.
 */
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
        // Le statut, que l'éligibilité regarde, est lu avec l'établissement : pas de requête de plus quand il existe.
        $etablissement = $this->em->createQueryBuilder()->select('e', 's')->from(Etablissement::class, 'e')->join('e.statut', 's')
            ->where('e.matricule = :matricule')->setParameter('matricule', $matricule)->getQuery()->getOneOrNullResult();
        \assert(null === $etablissement || $etablissement instanceof Etablissement);
        // Zéro : aucun établissement, mais les mêmes requêtes.
        $id = (int) $etablissement?->getId();
        $chef = $this->chefs->actuel($id);
        $ouverture = $this->em->getRepository(Acte::class)->findOneBy(['etablissement' => $id, 'unicite' => Acte::OUVERTURE]);
        $compte = $this->comptes->deLEtablissement($id);
        $ecarts = array_keys(array_filter([
            'matricule' => null === $etablissement,
            'nom' => !$this->rapprochement->nom($saisie->nom, $etablissement?->getNom() ?? '-'),
            'chef' => !$this->rapprochement->personne($saisie->chef, $chef->nom ?? '-'),
            'reference' => $this->parametres->exigerReference && !$this->rapprochement->reference($saisie->reference, $ouverture?->getReference() ?? '-'),
        ]));

        return new Concordance(
            $matricule, $etablissement, $ecarts,
            null !== $etablissement && AccesCompte::estEligible($etablissement),
            null !== $etablissement && null !== self::ouvert($compte),
        );
    }

    /** Compte qui empêche une nouvelle inscription ; pas celui qui attend encore son activation. */
    public function compteOuvert(Etablissement $etablissement): ?Utilisateur
    {
        return self::ouvert($this->compte($etablissement));
    }

    public function compte(Etablissement $etablissement): ?Utilisateur
    {
        return $this->comptes->deLEtablissement((int) $etablissement->getId());
    }

    private static function ouvert(?Utilisateur $compte): ?Utilisateur
    {
        return true === $compte?->attendActivation() ? null : $compte;
    }
}

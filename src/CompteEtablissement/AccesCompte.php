<?php

declare(strict_types=1);

namespace App\CompteEtablissement;

use App\Etablissement\Entity\Etablissement;
use App\Etablissement\StatutDossier;
use App\Referentiel\Entity\StatutEtablissement;
use App\Utilisateur\Entity\Utilisateur;
use App\Utilisateur\Role;
use Doctrine\ORM\EntityManagerInterface;

/** Un compte établissement ne sert que si l'établissement est « ouvert et fonctionnel » (RG-121, RG-125). Les autres comptes ne sont pas concernés. */
final readonly class AccesCompte
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    /** Condition de toute connexion, session, notification ou envoi de lien ; lue en base à chaque appel. */
    public function estOuvert(Utilisateur $compte): bool
    {
        return $compte->peutSeConnecter() && $this->statutPermet($compte);
    }

    public function statutPermet(Utilisateur $compte): bool
    {
        if (Role::Etablissement !== $compte->getRole()) {
            return true;
        }
        $code = $this->em->createQueryBuilder()->select('s.code')->from(Etablissement::class, 'e')->join('e.statut', 's')
            ->where('e.id = :id')->setParameter('id', $compte->getEtablissementId())
            ->getQuery()->getOneOrNullResult();

        return \is_array($code) && StatutEtablissement::OUVERT_FONCTIONNEL === $code['code'];
    }

    /** Pour créer un compte, le dossier doit aussi être validé et porter un matricule (docs/14 §2). */
    public static function estEligible(Etablissement $etablissement): bool
    {
        return StatutEtablissement::OUVERT_FONCTIONNEL === $etablissement->getStatut()->getCode()
            && StatutDossier::Valide === $etablissement->getStatutDossier()
            && null !== $etablissement->getMatricule();
    }
}

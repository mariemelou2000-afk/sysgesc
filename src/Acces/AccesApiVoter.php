<?php

declare(strict_types=1);

namespace App\Acces;

use App\Utilisateur\Entity\Utilisateur;
use App\Utilisateur\Role;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Accès à l'API (config/packages/security.yaml) : tout compte connecté, sauf un compte ETABLISSEMENT,
 * limité aux routes listées ici (US-023). Une nouvelle adresse lui est donc fermée tant qu'on ne l'ajoute pas.
 * Le statut de l'établissement (RG-125) est vérifié avant, à la lecture du compte : FournisseurUtilisateurs.
 *
 * @extends Voter<string, Request>
 */
final class AccesApiVoter extends Voter
{
    public const string ACCES = 'API';

    /** Ces routes ne donnent que ce qui appartient au compte ou à son établissement. */
    private const array ROUTES_ETABLISSEMENT = [
        'api_session_langue', 'api_session_mot_de_passe',
        'api_notifications', 'api_notifications_nombre', 'api_notifications_lire', 'api_notifications_tout_lire',
        'api_notifications_preferences', 'api_notifications_regler',
        // Sa fiche : LectureEtablissements limite à son établissement, ChampsEtablissement à ses rubriques.
        'api_etablissements_lire', 'api_etablissements_pdf', 'api_etablissements_contacts', 'api_etablissements_devise', 'api_etablissements_chefs',
        'api_etablissements_classes_proposees', 'api_etablissements_classes',
        'api_etablissements_equipements_proposes', 'api_etablissements_equipements',
        'api_etablissements_medias_proposes', 'api_etablissements_medias_ajouter', 'api_etablissements_medias_legender',
        'api_etablissements_medias_supprimer', 'api_etablissements_medias_fichier', 'api_etablissements_medias_miniature',
        'api_etablissements_position', 'api_carte',
    ];

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::ACCES === $attribute && $subject instanceof Request;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $compte = $token->getUser();
        if (!$compte instanceof Utilisateur) {
            return false;
        }

        return Role::Etablissement !== $compte->getRole()
            || \in_array($subject->attributes->get('_route'), self::ROUTES_ETABLISSEMENT, true);
    }
}

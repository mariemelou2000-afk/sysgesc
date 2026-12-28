<?php

declare(strict_types=1);

namespace App\Utilisateur\Controller;

use App\Acces\Droits;
use App\Acces\Permission;
use App\Commun\Erreur\ErreurMetier;
use App\Commun\Langue\Langue;
use App\Commun\Langue\LangueListener;
use App\Commun\Saisie\Controles;
use App\Utilisateur\Dto\ChangementMotDePasse;
use App\Utilisateur\Dto\ChoixLangue;
use App\Utilisateur\Entity\Utilisateur;
use App\Utilisateur\Securite\JetonCsrfListener;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final readonly class SessionController
{
    public function __construct(private CsrfTokenManagerInterface $jetons, private Droits $droits)
    {
    }

    #[Route('/api/session', name: 'api_session', methods: ['GET'])]
    public function etat(#[CurrentUser] ?Utilisateur $utilisateur): JsonResponse
    {
        return new JsonResponse([
            'utilisateur' => null === $utilisateur ? null : [
                'email' => $utilisateur->getEmail(),
                'role' => $utilisateur->getRole()->value,
                'langue' => $utilisateur->getLangue()->value,
                'mot_de_passe_a_changer' => $utilisateur->doitChangerMotDePasse(),
                // Compte établissement : la seule fiche qu'il puisse ouvrir.
                'etablissement' => $utilisateur->getEtablissementId(),
                // Pour les menus seulement : chaque adresse vérifie elle-même le droit.
                'permissions' => array_column(array_filter(Permission::cases(), fn (Permission $p) => $this->droits->possede($utilisateur, $p)), 'value'),
            ],
            'jeton_csrf' => $this->jetons->getToken(JetonCsrfListener::IDENTIFIANT)->getValue(),
        ], headers: ['Cache-Control' => 'no-store']);
    }

    /** Atteint seulement après une connexion réussie (ConnexionAuthenticator). */
    #[Route('/api/connexion', name: 'api_connexion', methods: ['POST'])]
    public function connexion(Request $requete, #[CurrentUser] Utilisateur $utilisateur): JsonResponse
    {
        return $this->avecLangue($this->etat($utilisateur), $requete, $utilisateur->getLangue());
    }

    /** Traité par le pare-feu, voir DeconnexionListener. */
    #[Route('/api/deconnexion', name: 'api_deconnexion', methods: ['POST'])]
    public function deconnexion(): never
    {
        throw new \LogicException('La déconnexion est traitée par le pare-feu.');
    }

    #[Route('/api/session/langue', name: 'api_session_langue', methods: ['PUT'])]
    public function langue(
        Request $requete,
        #[CurrentUser] Utilisateur $utilisateur,
        #[MapRequestPayload] ChoixLangue $choix,
        EntityManagerInterface $em,
    ): JsonResponse {
        $utilisateur->setLangue($choix->langue);
        $em->flush();

        return $this->avecLangue($this->etat($utilisateur), $requete, $choix->langue);
    }

    /** Remplace un mot de passe provisoire (US-026) ; dans les autres cas, le lien « mot de passe oublié » convient. */
    #[Route('/api/session/mot-de-passe', name: 'api_session_mot_de_passe', methods: ['PUT'])]
    public function motDePasse(
        Request $requete,
        #[CurrentUser] Utilisateur $utilisateur,
        #[MapRequestPayload] ChangementMotDePasse $saisie,
        UserPasswordHasherInterface $hacheur,
        Controles $controles,
        EntityManagerInterface $em,
    ): JsonResponse {
        if (!$utilisateur->doitChangerMotDePasse()) {
            throw new ErreurMetier('erreur.conflit', statut: 409);
        }
        $controle = $controles->ouvrir();
        if ($hacheur->isPasswordValid($utilisateur, $saisie->motDePasse)) {
            $controle->refuser('mot_de_passe', 'mot_de_passe.identique');
        }
        $controle->terminer($saisie);
        $utilisateur->definirMotDePasse($hacheur->hashPassword($utilisateur, $saisie->motDePasse));
        $em->flush();
        // Cette session continue ; toute autre, ouverte avec le mot de passe provisoire, est coupée.
        $requete->getSession()->migrate(true);

        return $this->etat($utilisateur);
    }

    /** Aligne le cookie de langue sur la préférence du compte (RG-93). */
    private function avecLangue(JsonResponse $reponse, Request $requete, Langue $langue): JsonResponse
    {
        $reponse->headers->setCookie(new Cookie(
            LangueListener::COOKIE,
            $langue->value,
            new \DateTimeImmutable('+1 year'),
            secure: $requete->isSecure(),
            httpOnly: false, // L'interface le lit au démarrage.
            sameSite: Cookie::SAMESITE_LAX,
        ));

        return $reponse;
    }
}

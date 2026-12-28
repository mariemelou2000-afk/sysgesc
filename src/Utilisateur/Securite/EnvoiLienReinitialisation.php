<?php

declare(strict_types=1);

namespace App\Utilisateur\Securite;

use App\CompteEtablissement\AccesCompte;
use App\Utilisateur\Repository\UtilisateurRepository;
use App\Utilisateur\Role;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use SymfonyCasts\Bundle\ResetPassword\Exception\TooManyPasswordRequestsException;
use SymfonyCasts\Bundle\ResetPassword\ResetPasswordHelperInterface;

final readonly class EnvoiLienReinitialisation
{
    public function __construct(
        private UtilisateurRepository $utilisateurs,
        private ResetPasswordHelperInterface $liens,
        private CourrielLien $courriel,
        private AccesCompte $acces,
    ) {
    }

    /**
     * N'envoie rien, sans erreur, si le compte est inconnu, désactivé, suspendu ou vient déjà de recevoir un lien ;
     * pour un établissement, si son statut l'exclut ou si l'adresse n'est pas vérifiée (RG-127).
     */
    public function envoyer(string $email): void
    {
        $utilisateur = $this->utilisateurs->parEmail($email);
        if (null === $utilisateur || !$this->acces->estOuvert($utilisateur)
            || (Role::Etablissement === $utilisateur->getRole() && null === $utilisateur->getEmailVerifieLe())) {
            return;
        }

        try {
            $jeton = $this->liens->generateResetToken($utilisateur);
        } catch (TooManyPasswordRequestsException) {
            return;
        }

        try {
            $this->courriel->envoyer($utilisateur, 'reinitialisation', $jeton->getToken(), intdiv($this->liens->getTokenLifetime(), 60));
        } catch (TransportExceptionInterface $erreur) {
            // Sinon, l'utilisateur ne pourrait rien redemander avant plusieurs minutes.
            $this->liens->removeResetRequest($jeton->getToken());

            throw $erreur;
        }
    }
}

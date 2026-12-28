<?php

declare(strict_types=1);

namespace App\Utilisateur\Securite;

use App\CompteEtablissement\ModeVerification;
use App\Utilisateur\Entity\Utilisateur;
use App\Utilisateur\Message\EnvoyerInvitation;
use App\Utilisateur\Repository\DemandeReinitialisationRepository;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use SymfonyCasts\Bundle\ResetPassword\ResetPasswordHelper;

/** Lien envoyé par un administrateur : premier mot de passe, ou compte réinitialisé. */
final readonly class Invitation
{
    /** @param non-empty-list<int> $delais en minutes */
    public function __construct(
        // La classe, et non l'interface : elle seule déclare la durée de validité du lien.
        #[Autowire(service: 'symfonycasts.reset_password.helper')]
        private ResetPasswordHelper $liens,
        private DemandeReinitialisationRepository $demandes,
        private UserPasswordHasherInterface $hacheur,
        private CourrielLien $courriel,
        private LoggerInterface $logger,
        private MessageBusInterface $bus,
        #[Autowire(param: 'app.notifications.reprises')]
        private array $delais,
        #[Autowire(param: 'app.invitation.validite')]
        private int $validite,
        #[Autowire(param: 'app.inscription.lien_activation_heures')]
        private int $validiteEtablissement,
    ) {
    }

    /** Remplace le mot de passe par une valeur que personne ne connaît. */
    public function bloquerMotDePasse(Utilisateur $compte): void
    {
        $compte->definirMotDePasse($this->hacheur->hashPassword($compte, bin2hex(random_bytes(32))));
    }

    /** Annule les liens déjà envoyés, par exemple à une ancienne adresse. */
    public function annulerLiens(Utilisateur $compte): void
    {
        $this->demandes->removeRequests($compte);
    }

    /** Faux si le courriel n'a pas pu partir : l'envoi sera réessayé, et le lien peut être renvoyé. */
    public function envoyer(Utilisateur $compte): bool
    {
        try {
            $this->transmettre($compte);
        } catch (TransportExceptionInterface) {
            $this->bus->dispatch(new EnvoyerInvitation((int) $compte->getId(), self::empreinte($compte)), [new DelayStamp(60_000 * $this->delais[0])]);

            return false;
        }

        return true;
    }

    public static function empreinte(Utilisateur $compte): string
    {
        return hash('sha256', $compte->getPassword());
    }

    /** @throws TransportExceptionInterface */
    public function transmettre(Utilisateur $compte): void
    {
        $this->annulerLiens($compte);
        // Durées affichées : en heures pour un établissement, en jours pour les autres comptes.
        [$modele, $page, $validite, $unite] = match (true) {
            !$compte->attendActivation() => [null === $compte->getDerniereConnexionLe() ? 'invitation' : 'reinitialisation_admin', '/mot-de-passe/reinitialiser', $this->validite, 86400],
            ModeVerification::Manuel === $compte->getIdentiteVerifieeMode() => ['demande_approuvee', '/inscription/activer', 3600 * $this->validiteEtablissement, 3600],
            default => ['inscription', '/inscription/confirmer', 3600 * $this->validiteEtablissement, 3600],
        };
        $jeton = $this->liens->generateResetToken($compte, $validite)->getToken();
        try {
            $this->courriel->envoyer($compte, $modele, $jeton, intdiv($validite, $unite), $page);
        } catch (TransportExceptionInterface $erreur) {
            $this->annulerLiens($compte);
            $this->logger->error("Échec de l'envoi d'une invitation.", ['exception' => $erreur, 'utilisateur' => $compte->getId()]);

            throw $erreur;
        }
    }
}

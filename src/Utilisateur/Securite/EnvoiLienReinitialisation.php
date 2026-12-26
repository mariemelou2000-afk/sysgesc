<?php

declare(strict_types=1);

namespace App\Utilisateur\Securite;

use App\Utilisateur\Repository\UtilisateurRepository;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use SymfonyCasts\Bundle\ResetPassword\Exception\TooManyPasswordRequestsException;
use SymfonyCasts\Bundle\ResetPassword\ResetPasswordHelperInterface;

final readonly class EnvoiLienReinitialisation
{
    public function __construct(
        private UtilisateurRepository $utilisateurs,
        private ResetPasswordHelperInterface $liens,
        private MailerInterface $courriels,
        private TranslatorInterface $traducteur,
        #[Autowire(env: 'APP_URL')]
        private string $adressePublique,
    ) {
    }

    /** N'envoie rien, sans erreur, si le compte est inconnu, désactivé ou vient déjà de recevoir un lien. */
    public function envoyer(string $email): void
    {
        $utilisateur = $this->utilisateurs->parEmail($email);
        if (null === $utilisateur || !$utilisateur->estActif()) {
            return;
        }

        try {
            $jeton = $this->liens->generateResetToken($utilisateur);
        } catch (TooManyPasswordRequestsException) {
            return;
        }

        $langue = $utilisateur->getLangue()->value;
        $this->courriels->send((new TemplatedEmail())
            ->to($utilisateur->getEmail())
            ->locale($langue)
            ->subject($this->traducteur->trans('courriel.reinitialisation.objet', locale: $langue))
            ->htmlTemplate('courriels/reinitialisation.html.twig')
            ->textTemplate('courriels/reinitialisation.txt.twig')
            ->context([
                // Adresse fixée par la configuration, jamais par l'en-tête Host de la requête.
                // Après « # », le jeton n'est ni envoyé au serveur ni inscrit dans ses journaux.
                'lien' => rtrim($this->adressePublique, '/').'/mot-de-passe/reinitialiser#'.$jeton->getToken(),
                'minutes' => intdiv($this->liens->getTokenLifetime(), 60),
            ]));
    }
}

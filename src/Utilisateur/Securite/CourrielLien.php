<?php

declare(strict_types=1);

namespace App\Utilisateur\Securite;

use App\Utilisateur\Entity\Utilisateur;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Courriel portant un lien à usage unique pour choisir son mot de passe. */
final readonly class CourrielLien
{
    public function __construct(
        private MailerInterface $courriels,
        private TranslatorInterface $traducteur,
        #[Autowire(env: 'APP_URL')]
        private string $adressePublique,
    ) {
    }

    /**
     * @param string $modele textes « courriel.<modele>.* »
     * @param int    $duree  validité affichée, dans l'unité du texte
     *
     * @throws TransportExceptionInterface
     */
    public function envoyer(Utilisateur $utilisateur, string $modele, #[\SensitiveParameter] string $jeton, int $duree): void
    {
        $langue = $utilisateur->getLangue()->value;
        $this->courriels->send((new TemplatedEmail())
            ->to($utilisateur->getEmail())
            ->locale($langue)
            ->subject($this->traducteur->trans("courriel.$modele.objet", locale: $langue))
            ->htmlTemplate('courriels/lien.html.twig')
            ->textTemplate('courriels/lien.txt.twig')
            ->context([
                'modele' => $modele,
                // Adresse fixée par la configuration, jamais par l'en-tête Host de la requête.
                // Après « # », le jeton n'est ni envoyé au serveur ni inscrit dans ses journaux.
                'lien' => rtrim($this->adressePublique, '/').'/mot-de-passe/reinitialiser#'.$jeton,
                'duree' => $duree,
            ]));
    }
}

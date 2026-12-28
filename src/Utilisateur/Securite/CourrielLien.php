<?php

declare(strict_types=1);

namespace App\Utilisateur\Securite;

use App\Commun\Langue\Langue;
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
    public function envoyer(Utilisateur $utilisateur, string $modele, #[\SensitiveParameter] string $jeton, int $duree, string $page = '/mot-de-passe/reinitialiser'): void
    {
        // Après « # », le jeton n'est ni envoyé au serveur ni inscrit dans ses journaux.
        $this->adresser($utilisateur->getEmail(), $utilisateur->getLangue(), $modele, "$page#$jeton", $duree);
    }

    /**
     * À une personne qui n'a pas forcément de compte.
     *
     * @param array<string, string> $parametres du texte principal
     *
     * @throws TransportExceptionInterface
     */
    public function adresser(string $email, Langue $langue, string $modele, ?string $page, ?int $duree = null, #[\SensitiveParameter] ?string $code = null, array $parametres = []): void
    {
        $this->courriels->send((new TemplatedEmail())
            ->to($email)
            ->locale($langue->value)
            ->subject($this->traducteur->trans("courriel.$modele.objet", locale: $langue->value))
            ->htmlTemplate('courriels/lien.html.twig')
            ->textTemplate('courriels/lien.txt.twig')
            ->context([
                'modele' => $modele,
                // Adresse fixée par la configuration, jamais par l'en-tête Host de la requête.
                'lien' => null === $page ? null : rtrim($this->adressePublique, '/').$page,
                'duree' => $duree,
                'code' => $code,
                'parametres' => $parametres,
            ]));
    }
}

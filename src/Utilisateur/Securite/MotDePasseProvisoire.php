<?php

declare(strict_types=1);

namespace App\Utilisateur\Securite;

use App\Commun\Calendrier;
use App\Notification\Evenement;
use App\Notification\Notifier;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/** Mot de passe donné de vive voix quand le courriel n'arrive pas (US-026). Le droit est vérifié par l'appelant. */
final readonly class MotDePasseProvisoire
{
    /** Sans i, l, o, 0 ni 1 : se dicte au téléphone sans confusion. 31 signes, 12 tirages : environ 59 bits. */
    private const string SIGNES = 'abcdefghjkmnpqrstuvwxyz23456789';

    public function __construct(
        private EntityManagerInterface $em,
        private UserPasswordHasherInterface $hacheur,
        private Invitation $invitation,
        private Notifier $notifier,
        private Calendrier $calendrier,
        #[Autowire(param: 'app.mot_de_passe_provisoire.validite_heures')]
        private int $validite,
    ) {
    }

    /** Coupe les sessions et annule les liens envoyés. Le mot de passe n'est gardé nulle part : à montrer une seule fois. */
    public function donner(Utilisateur $compte): string
    {
        $motDePasse = implode('-', array_map(self::groupe(...), range(1, 3)));
        $this->em->wrapInTransaction(function () use ($compte, $motDePasse): void {
            $compte->definirMotDePasseProvisoire($this->hacheur->hashPassword($compte, $motDePasse), $this->calendrier->maintenant()->modify("+$this->validite hours"));
            $this->invitation->annulerLiens($compte);
            $this->notifier->notifierComptes(new Evenement('MOT_DE_PASSE_PROVISOIRE', ['heures' => $this->validite]), $compte);
        });

        return $motDePasse;
    }

    private static function groupe(): string
    {
        $groupe = '';
        for ($i = 0; $i < 4; ++$i) {
            $groupe .= self::SIGNES[random_int(0, \strlen(self::SIGNES) - 1)];
        }

        return $groupe;
    }
}

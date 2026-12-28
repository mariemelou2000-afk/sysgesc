<?php

declare(strict_types=1);

namespace App\Notification;

use App\Acces\CibleProtegee;
use App\CompteEtablissement\AccesCompte;
use App\Notification\Entity\Notification;
use App\Notification\Message\EnvoyerCourriel;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Seul point de passage des notifications (RG-130). À appeler dans la transaction de l'action :
 * les notifications et les courriels à envoyer sont enregistrés, ou annulés, avec elle.
 */
final readonly class Notifier
{
    public function __construct(
        private EntityManagerInterface $em,
        private Catalogue $catalogue,
        private Destinataires $destinataires,
        private Preferences $preferences,
        private MessageBusInterface $bus,
        private ClockInterface $horloge,
        private AccesCompte $acces,
    ) {
    }

    /** Prévient tous les comptes qui ont, sur cette cible, la permission liée au type, sauf ceux qui sont exclus : l'auteur de l'action, ou qui reçoit déjà un autre avis. */
    public function notifierPerimetre(Evenement $evenement, CibleProtegee $cible, ?Utilisateur ...$sauf): void
    {
        $type = $this->catalogue->type($evenement->type);
        $permission = $type->permission ?? throw new \LogicException("Le type $type->code s'envoie à des comptes désignés.");
        $comptes = $this->destinataires->pour($permission, $cible, $type->superAdmin);
        $this->notifierComptes($evenement, ...array_filter($comptes, static fn (Utilisateur $compte): bool => !\in_array($compte, $sauf, true)));
    }

    /** Prévient des comptes désignés, par exemple l'auteur d'un dossier ; un compte sans accès est ignoré. */
    public function notifierComptes(Evenement $evenement, Utilisateur ...$comptes): void
    {
        $type = $this->catalogue->type($evenement->type);
        $comptes = array_values(array_filter($comptes, $this->acces->estOuvert(...)));
        if ([] === $comptes) {
            return;
        }

        $this->em->wrapInTransaction(function () use ($evenement, $type, $comptes): void {
            $refus = $this->preferences->refus($type->code, $comptes);
            $aEnvoyer = [];
            foreach ($comptes as $compte) {
                $sans = $refus[(int) $compte->getId()] ?? [];
                $affichee = !isset($sans[Canal::Application->value]);
                $courriel = !isset($sans[Canal::Courriel->value]);
                if (!$affichee && !$courriel) {
                    continue;
                }
                $this->em->persist($notification = new Notification($compte, $type, $evenement, $affichee, $this->horloge->now()));
                if ($courriel) {
                    $aEnvoyer[] = $notification;
                }
            }
            $this->em->flush();
            foreach ($aEnvoyer as $notification) {
                $this->bus->dispatch(new EnvoyerCourriel((int) $notification->getId()));
            }
        });
    }
}

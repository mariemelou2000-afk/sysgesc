<?php

declare(strict_types=1);

namespace App\Immatriculation;

use App\CompteEtablissement\Message\InviterEtablissement;
use App\Etablissement\Entity\Etablissement;
use App\Notification\Evenement;
use App\Notification\Notifier;
use App\Utilisateur\Entity\Utilisateur;
use Symfony\Component\Messenger\MessageBusInterface;

/** Qui prévenir à chaque transition (US-044) : l'agent qui a soumis et les validateurs du périmètre, jamais l'auteur de l'action. */
final readonly class Avis
{
    public function __construct(private Notifier $notifier, private MessageBusInterface $bus)
    {
    }

    /** L'établissement n'a pas encore de compte : il reçoit un courriel, pas une notification. */
    public function inviter(Etablissement $e): void
    {
        $this->bus->dispatch(new InviterEtablissement((int) $e->getId()));
    }

    public function soumis(Etablissement $e, Utilisateur $auteur): void
    {
        $this->notifier->notifierPerimetre($this->evenement('DOSSIER_A_VALIDER', $e), $e, $auteur);
    }

    /** @param 'DOSSIER_VALIDE'|'DOSSIER_RENVOYE'|'DOSSIER_REJETE' $type */
    public function traite(string $type, Etablissement $e, Utilisateur $auteur): void
    {
        $agent = $e->getDossier()->getSoumisPar();
        if (null !== $agent && $agent !== $auteur) {
            $this->notifier->notifierComptes($this->evenement($type, $e), $agent);
        }
        // Les autres validateurs savent qu'il n'y a plus rien à faire ; celui qui a soumis vient de recevoir le sien.
        $this->notifier->notifierPerimetre($this->evenement('DOSSIER_TRAITE', $e), $e, $auteur, $agent);
    }

    /** Le motif n'est pas recopié : le courriel sort de l'application (RG-132). */
    private function evenement(string $type, Etablissement $e): Evenement
    {
        return new Evenement($type, ['nom' => $e->getNom(), 'matricule' => (string) $e->getMatricule()], '/etablissements/'.$e->getId(), 'etablissement', $e->getId());
    }
}

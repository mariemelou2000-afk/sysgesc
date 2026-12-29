<?php

declare(strict_types=1);

namespace App\Extension;

use App\Etablissement\Entity\Acte;
use App\Etablissement\Entity\Etablissement;
use App\Notification\Evenement;
use App\Notification\Notifier;
use App\Utilisateur\Entity\Utilisateur;

/** Qui prévenir à chaque étape d'une extension, jamais l'auteur de l'action. */
final readonly class Avis
{
    public function __construct(private Notifier $notifier)
    {
    }

    public function aAppliquer(Etablissement $e, Utilisateur $auteur): void
    {
        $this->notifier->notifierPerimetre($this->evenement('EXTENSION_A_APPLIQUER', $e), $e, $auteur);
    }

    public function appliquee(Acte $acte, Utilisateur $auteur): void
    {
        $agent = $acte->getSaisiPar();
        if (null !== $agent && $agent !== $auteur) {
            $this->notifier->notifierComptes($this->evenement('EXTENSION_APPLIQUEE', $acte->getEtablissement()), $agent);
        }
    }

    private function evenement(string $type, Etablissement $e): Evenement
    {
        return new Evenement($type, ['nom' => $e->getNom(), 'matricule' => (string) $e->getMatricule()], '/etablissements/'.$e->getId(), 'etablissement', $e->getId());
    }
}

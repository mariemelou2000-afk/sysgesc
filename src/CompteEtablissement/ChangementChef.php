<?php

declare(strict_types=1);

namespace App\CompteEtablissement;

use App\CompteEtablissement\Message\SignalerChef;
use App\Etablissement\Entity\Etablissement;
use App\Utilisateur\Entity\Utilisateur;
use App\Utilisateur\Repository\UtilisateurRepository;
use Symfony\Component\Messenger\MessageBusInterface;

/** Un nouveau chef alors qu'un compte existe : les agents sont prévenus, rien n'est bloqué (RG-128). */
final readonly class ChangementChef
{
    public function __construct(private UtilisateurRepository $comptes, private MessageBusInterface $bus)
    {
    }

    /** Dans la transaction de l'appelant : une simulation d'import, annulée, ne prévient personne. */
    public function signaler(Etablissement $etablissement, Utilisateur $auteur): void
    {
        $compte = null === $etablissement->getId() ? null : $this->comptes->deLEtablissement($etablissement->getId());
        if (null !== $compte && !$compte->attendActivation()) {
            $this->bus->dispatch(new SignalerChef((int) $etablissement->getId(), (int) $auteur->getId()));
        }
    }
}

<?php

declare(strict_types=1);

namespace App\CompteEtablissement\Message;

use App\Commun\Langue\Langue;
use App\CompteEtablissement\AccesCompte;
use App\CompteEtablissement\Contact;
use App\CompteEtablissement\Identification;
use App\Etablissement\Entity\Etablissement;
use App\Utilisateur\Securite\CourrielLien;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/** Courriel à l'adresse du dossier, s'il y en a une ; un échec est repris (App\Notification\Reprises). */
#[AsMessageHandler]
final readonly class InviterEtablissementHandler
{
    private const string ANGLOPHONE = 'ANGLOPHONE';

    public function __construct(
        private EntityManagerInterface $em,
        private Identification $identification,
        private Contact $contact,
        private CourrielLien $courriel,
    ) {
    }

    public function __invoke(InviterEtablissement $message): void
    {
        $etablissement = $this->em->find(Etablissement::class, $message->etablissement);
        if (null === $etablissement || !AccesCompte::estEligible($etablissement) || null !== $this->identification->compteOuvert($etablissement)) {
            return;
        }
        $adresse = $this->contact->adresse($etablissement);
        if (null === $adresse) {
            return;
        }
        // Aucun compte, donc aucune préférence de langue : celle de l'enseignement.
        $langue = self::ANGLOPHONE === $etablissement->sousSysteme?->getCode() ? Langue::Anglais : Langue::Francais;
        $this->courriel->adresser($adresse, $langue, 'creer_compte', '/inscription', parametres: ['%nom%' => $etablissement->getNom(), '%matricule%' => (string) $etablissement->getMatricule()]);
    }
}

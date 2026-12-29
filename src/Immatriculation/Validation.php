<?php

declare(strict_types=1);

namespace App\Immatriculation;

use App\Acces\Permission;
use App\Codification\Versions;
use App\Commun\Erreur\ErreurMetier;
use App\Etablissement\Entity\Etablissement;
use App\Etablissement\Rubriques;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Valide un dossier et lui donne son matricule, en une seule transaction (docs/06 §4).
 *
 * La séquence est verrouillée la première, avant toute lecture : les validations passent l'une après l'autre et
 * chacune voit les codes et les numéros laissés par la précédente. Un échec ne consomme aucun numéro.
 */
final readonly class Validation
{
    public function __construct(
        private EntityManagerInterface $em,
        private Versions $versions,
        private Rubriques $rubriques,
        private Dossiers $dossiers,
        private AlertesSequence $alertes,
    ) {
    }

    /** Le droit est vérifié par l'appelant. */
    public function valider(Etablissement $e, ?int $annee, Utilisateur $auteur): void
    {
        try {
            $this->em->getConnection()->transactional(function () use ($e, $annee, $auteur): void {
                $this->versions->verrouiller();
                $this->rubriques->enregistrer(Rubriques::DOSSIER, $e, $auteur, Permission::ImmatriculationValider, fn () => $this->dossiers->valider($e, $annee, $auteur));
            });
        } catch (ErreurMetier $refus) {
            $this->alertes->signaler($refus->cle);
            throw $refus;
        }
    }
}

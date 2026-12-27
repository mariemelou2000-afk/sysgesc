<?php

declare(strict_types=1);

namespace App\Etablissement;

use App\Commun\Calendrier;
use App\Commun\Erreur\ErreurMetier;
use App\Commun\Saisie\Controles;
use App\Etablissement\Dto\SaisieStatut;
use App\Etablissement\Entity\Etablissement;
use App\Etablissement\Entity\StatutHistorique;
use App\Referentiel\Entity\RaisonNonFonctionnel;
use App\Referentiel\Entity\StatutEtablissement;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;

/** Changements de statut datés et historisés (US-035, RG-20 à RG-22). Les droits sont vérifiés par l'appelant. */
final readonly class Statuts
{
    public function __construct(
        private EntityManagerInterface $em,
        private Controles $controles,
        private ReglesStatut $regles,
        private Calendrier $calendrier,
        private Liens $liens,
    ) {
    }

    public function changer(Etablissement $etablissement, SaisieStatut $saisie, Utilisateur $auteur): void
    {
        $controle = $this->controles->ouvrir();
        $statut = $controle->choisir(StatutEtablissement::class, $saisie->statut, 'statut', $etablissement->getStatut(), requis: true);
        $depuis = $controle->datePassee($saisie->depuis, 'depuis');
        // Chaque statut suit le précédent ; le même jour, le dernier enregistré l'emporte.
        if (null !== $depuis && $depuis->format('Y-m-d') < $etablissement->getStatutDepuis()->format('Y-m-d')) {
            $controle->refuser('depuis', 'etablissement.statut_anterieur');
        }
        $raison = null === $statut ? [null, null] : $this->regles->raison($controle, $statut, $saisie);
        if ($statut === $etablissement->getStatut() && $raison === [$etablissement->getRaisonNonFonctionnel(), $etablissement->getRaisonAutre()]) {
            $controle->refuser('statut', 'etablissement.statut_inchange');
        }
        $controle->terminer($saisie);
        \assert(null !== $statut && null !== $depuis);

        $etablissement->changerStatut($statut, $depuis, ...$raison);
        $etablissement->marquerModifie($auteur, $this->calendrier->maintenant());
        $this->historiser($etablissement, $auteur);
        $this->em->flush();
    }

    /**
     * Correction du premier statut, au retour sur l'étape « Identité » de la création : ce n'est pas un changement,
     * l'ancien ne reste que dans le journal d'audit. Dès qu'un second statut est historisé, seul `changer` convient.
     *
     * @param array{RaisonNonFonctionnel|null, string|null} $raison
     */
    public function corrigerPremier(Etablissement $etablissement, StatutEtablissement $statut, \DateTimeImmutable $depuis, array $raison, Utilisateur $auteur): void
    {
        if ($statut === $etablissement->getStatut() && $depuis->format('Y-m-d') === $etablissement->getStatutDepuis()->format('Y-m-d')
            && $raison === [$etablissement->getRaisonNonFonctionnel(), $etablissement->getRaisonAutre()]) {
            return;
        }
        $historique = $this->em->getRepository(StatutHistorique::class)->findBy(['etablissement' => $etablissement]);
        if (\count($historique) > 1) {
            throw new ErreurMetier('erreur.conflit', statut: 409);
        }
        array_map($this->em->remove(...), $historique);
        $etablissement->changerStatut($statut, $depuis, ...$raison);
        $this->historiser($etablissement, $auteur);
    }

    /** À appeler aussi pour le premier statut, avec l'enregistrement de la fiche. */
    public function historiser(Etablissement $etablissement, ?Utilisateur $auteur): void
    {
        $this->em->persist(new StatutHistorique($etablissement, $auteur, $this->calendrier->maintenant()));
    }

    /** @return list<array<string, mixed>> du plus récent au plus ancien ; le premier est l'actuel */
    public function lister(Etablissement $etablissement): array
    {
        return array_map(fn (StatutHistorique $h): array => [
            'id' => $h->getId(),
            'statut' => $this->liens->lien($h->getStatut()),
            'depuis' => $h->getDepuis()->format('Y-m-d'),
            'raison' => $this->liens->lien($h->getRaisonNonFonctionnel()),
            'raison_autre' => $h->getRaisonAutre(),
        ], $this->em->getRepository(StatutHistorique::class)->findBy(['etablissement' => $etablissement], ['depuis' => 'DESC', 'id' => 'DESC']));
    }
}

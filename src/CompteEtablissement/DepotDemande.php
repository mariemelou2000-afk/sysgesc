<?php

declare(strict_types=1);

namespace App\CompteEtablissement;

use App\Commun\Calendrier;
use App\Commun\Erreur\ErreurMetier;
use App\Commun\TachesApresReponse;
use App\CompteEtablissement\Dto\SaisieDemande;
use App\CompteEtablissement\Entity\DemandeCompte;
use App\CompteEtablissement\Entity\TentativeInscription;
use App\Fichier\Stockage;
use App\Notification\Evenement;
use App\Notification\Notifier;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Demande manuelle, déposée sans compte (US-067). La réponse est toujours la même : une demande qui ne vise
 * aucun établissement éligible n'est pas transmise, sans que le demandeur l'apprenne (RG-124, docs/12).
 */
final readonly class DepotDemande
{
    private const string NON_TRANSMISE = 'non_transmise';
    private const string TROP_DE_DEMANDES = 'demandes';

    public function __construct(
        private EntityManagerInterface $em,
        private AntiRobot $antiRobot,
        private Stockage $stockage,
        private Identification $identification,
        private Blocage $journal,
        private Calendrier $calendrier,
        private RequestStack $requetes,
        private TachesApresReponse $taches,
        private Notifier $notifier,
        private RateLimiterFactoryInterface $inscriptionDemandeMatriculeLimiter,
    ) {
    }

    public function deposer(SaisieDemande $saisie, ?UploadedFile $justificatif): void
    {
        $this->antiRobot->exiger($saisie->siteWeb, $saisie->preuve);
        // Avant toute comparaison : un fichier refusé l'est aussi pour un matricule inconnu.
        $depose = $this->stockage->deposer($justificatif, 'demandes');
        // Après le contrôle du fichier : un envoi à refaire ne compte pas.
        if (!$this->inscriptionDemandeMatriculeLimiter->create(TentativeInscription::reduire(Rapprochement::matricule($saisie->matricule)))->consume()->isAccepted()) {
            $this->stockage->abandonner($depose);
            $this->journal->noter(Rapprochement::matricule($saisie->matricule), ResultatTentative::Limite, self::TROP_DE_DEMANDES);
            throw new ErreurMetier('inscription.trop_de_demandes', statut: 429);
        }
        $concordance = $this->identification->comparer($saisie->identification());
        $etablissement = $concordance->etablissement;
        $transmise = null !== $etablissement && $concordance->eligible;
        $this->journal->noter($concordance->matricule, ResultatTentative::DemandeManuelle, $transmise ? $concordance->cause() : self::NON_TRANSMISE);
        if (null === $etablissement || !$transmise) {
            $this->stockage->abandonner($depose);

            return;
        }
        try {
            $demande = new DemandeCompte($etablissement, $saisie, $depose, $this->requetes->getMainRequest()?->getClientIp(), $this->calendrier->maintenant());
            $this->em->persist($demande);
            $this->em->flush();
        } catch (\Throwable $erreur) {
            $this->stockage->abandonner($depose);
            throw $erreur;
        }
        $this->taches->ajouter(fn () => $this->notifier->notifierPerimetre(
            new Evenement('DEMANDE_COMPTE', ['nom' => $etablissement->getNom(), 'matricule' => (string) $etablissement->getMatricule()], '/demandes-compte/'.$demande->getId(), 'demande_compte_etablissement', $demande->getId()),
            $etablissement,
        ));
    }
}

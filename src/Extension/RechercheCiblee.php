<?php

declare(strict_types=1);

namespace App\Extension;

use App\Acces\Droits;
use App\Acces\Permission;
use App\Attestation\Attestations;
use App\Audit\ActionAudit;
use App\Audit\Journal;
use App\Commun\Calendrier;
use App\Commun\Erreur\ErreurMetier;
use App\Commun\Http\Debit;
use App\Commun\Saisie\Controle;
use App\Commun\Saisie\Controles;
use App\CompteEtablissement\Rapprochement;
use App\Etablissement\Entity\Etablissement;
use App\Extension\Dto\DemandeRecherche;
use App\Referentiel\Entity\Arrondissement;
use App\Referentiel\Entity\TypeEnseignement;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Recherche ciblée de la DESTP parmi les établissements généraux de la DESG (US-073, docs/03 §4, exception B).
 * Chaque appel est compté, limité et journalisé ; aucun autre écran ne doit s'en servir.
 */
final readonly class RechercheCiblee
{
    public function __construct(
        private EntityManagerInterface $em,
        private Droits $droits,
        private Controles $controles,
        private Rapprochement $rapprochement,
        private PresentationMinimale $presentation,
        private Journal $journal,
        private Calendrier $calendrier,
        #[Target('extension_compte.limiter')]
        private RateLimiterFactoryInterface $parMinute,
        #[Target('extension_jour.limiter')]
        private RateLimiterFactoryInterface $parJour,
        #[Autowire(param: 'app.extension.recherches_par_jour')]
        private int $maximumParJour,
    ) {
    }

    /** @return array{resultats: list<array<string, string|null>>, restantes: int} */
    public function chercher(DemandeRecherche $demande, Utilisateur $compte): array
    {
        $this->droits->exiger($compte, Permission::ExtensionTechniqueInitier);
        $controle = $this->controles->ouvrir();
        $matricule = null === $demande->matricule ? null : Rapprochement::matricule($demande->matricule);
        $nom = Controle::texte($demande->nom);
        $arrondissement = null;
        if ('' === $matricule) {
            $controle->refuser('matricule', 'referentiel.requis');
        }
        if (null === $matricule) {
            if (null === $nom) {
                $controle->refuser('nom', 'referentiel.requis');
            }
            $arrondissement = $controle->choisir(Arrondissement::class, $demande->arrondissement, 'arrondissement', requis: true);
        }
        $controle->terminer($demande);

        if (null !== $matricule) {
            $trouve = $this->parMatricule($matricule, $compte);
            $trouves = null === $trouve ? [] : [$trouve];
        } else {
            \assert(null !== $nom && null !== $arrondissement);
            $trouves = $this->parNom($nom, $arrondissement, $compte);
        }

        return ['resultats' => array_map($this->presentation->presenter(...), $trouves), 'restantes' => $this->parJour->create($this->jour($compte))->consume(0)->getRemainingTokens()];
    }

    /** Sert aussi à la saisie : l'essai d'un matricule y compte comme une recherche, sinon la limite se contournerait. */
    public function parMatricule(string $matricule, Utilisateur $compte): ?Etablissement
    {
        $this->compter($compte);
        $e = $this->em->getRepository(Etablissement::class)->findOneBy(['matricule' => $matricule]);
        $trouve = null !== $e && $this->estEligible($e, $compte) ? $e : null;
        $this->noter(['matricule' => $matricule], null === $trouve ? [] : [$trouve]);

        return $trouve;
    }

    /** Exception B, et déjà immatriculé (docs/12, 29/12/2026). */
    public function estEligible(Etablissement $e, Utilisateur $compte): bool
    {
        return Attestations::estImmatricule($e) && $this->droits->permet($compte, Permission::ExtensionTechniqueInitier, $e);
    }

    /** @return list<Etablissement> nom entier, une faute de frappe tolérée */
    private function parNom(string $nom, Arrondissement $arrondissement, Utilisateur $compte): array
    {
        $this->compter($compte);
        /** @var list<Etablissement> $candidats */
        $candidats = $this->em->createQuery('SELECT e FROM '.Etablissement::class.' e JOIN e.typeEnseignement t WHERE e.arrondissement = :lieu AND t.code = :general AND e.matricule IS NOT NULL ORDER BY e.nom, e.id')
            ->setParameters(['lieu' => $arrondissement, 'general' => TypeEnseignement::GENERAL])->getResult();
        $trouves = array_values(array_filter($candidats, fn (Etablissement $e): bool => $this->rapprochement->nom($nom, $e->getNom()) && $this->estEligible($e, $compte)));
        $this->noter(['nom' => $nom, 'arrondissement' => $arrondissement->getCode()], $trouves);

        return $trouves;
    }

    /**
     * @param array<string, string> $criteres
     * @param list<Etablissement>   $trouves
     */
    private function noter(array $criteres, array $trouves): void
    {
        $this->journal->noter(ActionAudit::RechercheCiblee, 'etablissement', '*', [...$criteres, 'trouves' => array_map(static fn (Etablissement $e): ?int => $e->getId(), $trouves)]);
    }

    private function compter(Utilisateur $compte): void
    {
        Debit::compter($this->parMinute, (string) $compte->getId());
        if (!$this->parJour->create($this->jour($compte))->consume()->isAccepted()) {
            throw new ErreurMetier('extension.plafond_quotidien', ['maximum' => $this->maximumParJour], 429);
        }
    }

    /** Le compte repart de zéro à minuit, heure du Cameroun. */
    private function jour(Utilisateur $compte): string
    {
        return $compte->getId().'-'.$this->calendrier->aujourdhui()->format('Y-m-d');
    }
}

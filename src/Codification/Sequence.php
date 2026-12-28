<?php

declare(strict_types=1);

namespace App\Codification;

use App\Codification\Dto\ConfirmationImport;
use App\Codification\Dto\InitialisationSequence;
use App\Codification\Entity\SequenceMatricule;
use App\Commun\Erreur\ErreurMetier;
use App\Etablissement\Entity\Etablissement;
use App\Import\Entity\ImportLot;
use App\Import\StatutLot;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Séquence nationale du numéro d'ordre (US-017, US-054, RG-13, docs/06 §4 quater). */
final readonly class Sequence
{
    public function __construct(
        private EntityManagerInterface $em,
        private ClockInterface $horloge,
        private TokenStorageInterface $jetons,
        private TranslatorInterface $traducteur,
        #[Autowire(param: 'app.sequence.seuil_alerte')]
        private int $seuilAlerte,
        #[Autowire(param: 'app.sequence.ecart_anormal')]
        private int $ecartAnormal,
    ) {
    }

    /** Pour le rappel affiché sur tous les écrans d'administration, sans les calculs de decrire(). */
    public function estInitialisee(): bool
    {
        return $this->lire()->estInitialisee();
    }

    /** @return array<string, mixed> */
    public function decrire(): array
    {
        $sequence = $this->lire();

        return [
            'initialisee' => $sequence->estInitialisee(),
            'derniere_valeur' => $sequence->getDerniereValeur(),
            'maximum' => SequenceMatricule::MAXIMUM,
            'seuil_alerte' => $this->seuilAlerte,
            'origine' => $sequence->getOrigine()?->value,
            'motif' => $sequence->getMotif(),
            'auteur' => $sequence->getInitialiseePar()?->getEmail(),
            'initialisee_le' => $sequence->getInitialiseeLe()?->format(\DATE_ATOM),
            // Vrai : des numéros sont en train d'arriver, la valeur ne peut pas encore être fixée.
            'import_en_cours' => $this->executions(StatutLot::EnCours) > 0,
            // Seulement signalé : il peut ne jamais reprendre, par exemple si son auteur n'a plus le droit d'importer.
            'import_interrompu' => $this->executions(StatutLot::Echec) > 0,
            'proposition' => $this->proposer($sequence),
            'non_conformes' => $this->nonConformes(),
        ];
    }

    /**
     * Valeur tirée des matricules importés, si elle dépasse la séquence ou si celle-ci n'est pas initialisée (US-054, RG-13).
     *
     * @return array{valeur: int, importes: int, fichiers: list<string>, plus_grands: list<array{etablissement: int, nom: string, matricule: string, numero: int}>, isoles: list<int>}|null
     */
    public function proposer(?SequenceMatricule $sequence = null): ?array
    {
        $sequence ??= $this->lire();
        /** @var array{nombre: int|string, maximum: int|string|null} $importes */
        $importes = $this->em->createQuery('SELECT COUNT(e.id) AS nombre, MAX(e.numeroOrdre) AS maximum FROM '.Etablissement::class.' e WHERE e.matriculeImporte = TRUE AND e.numeroOrdre IS NOT NULL')->getSingleResult();
        $maximum = (int) $importes['maximum'];
        if (0 === $maximum || ($sequence->estInitialisee() && $maximum <= $sequence->getDerniereValeur())) {
            return null;
        }
        /** @var list<array{etablissement: int, nom: string, matricule: string, numero: int}> $plusGrands */
        $plusGrands = $this->em->createQuery('SELECT e.id AS etablissement, e.nom AS nom, e.matricule AS matricule, e.numeroOrdre AS numero FROM '.Etablissement::class.' e WHERE e.matriculeImporte = TRUE AND e.numeroOrdre IS NOT NULL ORDER BY e.numeroOrdre DESC')
            ->setMaxResults(NumerosIsoles::MAXIMUM)->getArrayResult();
        $lots = $this->em->getRepository(ImportLot::class)->findBy(['simulation' => false, 'statut' => StatutLot::Termine], ['id' => 'ASC']);

        return [
            'valeur' => max($maximum, $this->plusGrandAttribue($sequence)),
            'importes' => (int) $importes['nombre'],
            'fichiers' => array_map(static fn (ImportLot $l): string => $l->getNomOriginal(), $lots),
            // La séquence ne redescend pas : une faute de copie l'épuiserait pour toujours.
            'plus_grands' => $plusGrands,
            'isoles' => $this->isoles(),
        ];
    }

    /**
     * Numéros très au-dessus de tous les autres.
     *
     * @param list<int> $autres pas encore enregistrés, par exemple pendant une simulation
     *
     * @return list<int>
     */
    public function isoles(array $autres = []): array
    {
        /** @var list<int> $connus */
        $connus = $this->em->createQuery('SELECT e.numeroOrdre FROM '.Etablissement::class.' e WHERE e.numeroOrdre IS NOT NULL ORDER BY e.numeroOrdre DESC')
            ->setMaxResults(NumerosIsoles::MAXIMUM + 1)->getSingleColumnResult();
        $sequence = $this->lire();

        return NumerosIsoles::chercher([...$connus, ...$autres, ...($sequence->estInitialisee() ? [$sequence->getDerniereValeur()] : [])], $this->ecartAnormal);
    }

    /**
     * Un matricule non conforme n'entre pas dans le calcul (RG-13), mais son numéro peut être lisible : à vérifier par une personne.
     *
     * @return array{nombre: int, plus_grand: int|null}
     */
    public function nonConformes(): array
    {
        $matricules = $this->em->getConnection()->fetchFirstColumn('SELECT matricule FROM etablissement WHERE matricule_importe = 1 AND matricule_conforme = 0');
        $lisibles = [];
        foreach ($matricules as $matricule) {
            if (1 === preg_match('/([0-9]{4})[0-9]{3}$/D', \is_string($matricule) ? $matricule : '', $trouve)) {
                $lisibles[] = (int) $trouve[1];
            }
        }

        return ['nombre' => \count($matricules), 'plus_grand' => [] === $lisibles ? null : max($lisibles)];
    }

    /** Vrai si la séquence ne couvre pas encore tout ce que les imports ont apporté, matricules non conformes compris. */
    public function aRelever(): ?int
    {
        $valeur = max($this->proposer()['valeur'] ?? 0, $this->nonConformes()['plus_grand'] ?? 0);

        return $valeur > ($this->lire()->estInitialisee() ? $this->lire()->getDerniereValeur() : 0) ? $valeur : null;
    }

    /** Confirme la valeur proposée par l'import. Recalculée sous verrou : si elle a changé, rien n'est écrit. */
    public function initialiserDepuisImport(ConfirmationImport $saisie): void
    {
        $this->em->wrapInTransaction(function () use ($saisie): void {
            $valeur = (int) $saisie->valeur;
            $sequence = $this->lire(LockMode::PESSIMISTIC_WRITE);
            $this->exigerSansImport();
            $proposition = $this->proposer($sequence);
            if ($valeur !== ($proposition['valeur'] ?? null)) {
                throw new ErreurMetier('codification.sequence.proposition_depassee', statut: 409);
            }
            if ([] !== $proposition['isoles'] && !$saisie->numerosVerifies) {
                $this->refuser($saisie, 'numeros_verifies', 'sequence.numeros_a_verifier');
            }
            $this->fixer($sequence, $valeur, OrigineSequence::Import, mb_substr(implode(', ', $proposition['fichiers']), 0, 1000));
        });
    }

    /** Séquence relue et tenue jusqu'à la fin de la transaction, pour attribuer un numéro. Refusée si elle n'est pas initialisée (E07). */
    public function verrouiller(): SequenceMatricule
    {
        $sequence = $this->lire(LockMode::PESSIMISTIC_WRITE);
        if (!$sequence->estInitialisee()) {
            throw new ErreurMetier('codification.sequence.non_initialisee', statut: 409);
        }

        return $sequence;
    }

    public function initialiser(InitialisationSequence $saisie): void
    {
        $this->em->wrapInTransaction(function () use ($saisie): void {
            // Verrou et relecture : la valeur a pu monter depuis l'affichage de l'écran.
            $sequence = $this->lire(LockMode::PESSIMISTIC_WRITE);
            $this->exigerSansImport();
            // Un numéro d'ordre existant peut dépasser la séquence, par exemple après une reprise de données.
            $courante = $this->plusGrandAttribue($sequence);
            if (null === $saisie->valeur || $saisie->valeur < $courante) {
                $this->refuser($saisie, 'valeur', 'sequence.inferieure', ['{{ valeur }}' => (string) $courante]);
            }
            $this->fixer($sequence, $saisie->valeur, OrigineSequence::Manuelle, trim($saisie->motif));
        });
    }

    /** @param array<string, string> $parametres */
    private function refuser(object $saisie, string $champ, string $cle, array $parametres = []): never
    {
        throw new ValidationFailedException($saisie, new ConstraintViolationList([new ConstraintViolation($this->traducteur->trans($cle, $parametres, 'validators'), $cle, [], null, $champ, null)]));
    }

    private function fixer(SequenceMatricule $sequence, int $valeur, OrigineSequence $origine, string $motif): void
    {
        $auteur = $this->jetons->getToken()?->getUser();
        $sequence->initialiser($valeur, $origine, $motif, $auteur instanceof Utilisateur ? $auteur : null, $this->horloge->now());
    }

    private function plusGrandAttribue(SequenceMatricule $sequence): int
    {
        return max($sequence->getDerniereValeur(), (int) $this->em->createQuery('SELECT MAX(e.numeroOrdre) FROM '.Etablissement::class.' e')->getSingleScalarResult());
    }

    private function executions(StatutLot $statut): int
    {
        return $this->em->getRepository(ImportLot::class)->count(['simulation' => false, 'statut' => $statut]);
    }

    /** Sinon, des numéros encore dans le fichier seraient attribués une seconde fois (docs/12, 28/12/2026). */
    private function exigerSansImport(): void
    {
        if ($this->executions(StatutLot::EnCours) > 0) {
            throw new ErreurMetier('codification.sequence.import_en_cours', statut: 409);
        }
    }

    private function lire(?LockMode $verrou = null): SequenceMatricule
    {
        $sequence = $this->em->find(SequenceMatricule::class, SequenceMatricule::ID) ?? throw new \LogicException('Ligne absente de sequence_matricule : lancer les migrations.');
        if (null !== $verrou) {
            $this->em->refresh($sequence, $verrou);
        }

        return $sequence;
    }
}

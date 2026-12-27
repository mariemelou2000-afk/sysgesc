<?php

declare(strict_types=1);

namespace App\Codification;

use App\Codification\Dto\InitialisationSequence;
use App\Codification\Entity\SequenceMatricule;
use App\Commun\Erreur\ErreurMetier;
use App\Etablissement\Entity\Etablissement;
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

/** Séquence nationale du numéro d'ordre (US-017, RG-13, docs/06 §4 quater). */
final readonly class Sequence
{
    public function __construct(
        private EntityManagerInterface $em,
        private ClockInterface $horloge,
        private TokenStorageInterface $jetons,
        private TranslatorInterface $traducteur,
        #[Autowire(param: 'app.sequence.seuil_alerte')]
        private int $seuilAlerte,
    ) {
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
        ];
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
            // Un numéro d'ordre existant peut dépasser la séquence, par exemple après une reprise de données.
            $courante = max($sequence->getDerniereValeur(), (int) $this->em->createQuery('SELECT MAX(e.numeroOrdre) FROM '.Etablissement::class.' e')->getSingleScalarResult());
            if (null === $saisie->valeur || $saisie->valeur < $courante) {
                $cle = 'sequence.inferieure';
                $message = $this->traducteur->trans($cle, ['{{ valeur }}' => (string) $courante], 'validators');
                throw new ValidationFailedException($saisie, new ConstraintViolationList([new ConstraintViolation($message, $cle, [], null, 'valeur', $saisie->valeur)]));
            }
            $auteur = $this->jetons->getToken()?->getUser();
            $sequence->initialiser(
                $saisie->valeur,
                OrigineSequence::Manuelle,
                trim($saisie->motif),
                $auteur instanceof Utilisateur ? $auteur : null,
                $this->horloge->now(),
            );
        });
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

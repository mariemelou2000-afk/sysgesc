<?php

declare(strict_types=1);

namespace App\Immatriculation;

use App\Codification\Entity\SequenceMatricule;
use App\Notification\Entity\Notification;
use App\Notification\Evenement;
use App\Notification\Notifier;
use App\Utilisateur\Entity\Utilisateur;
use App\Utilisateur\Role;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** Prévient les super-administrateurs quand la séquence nationale demande leur attention (RG-13, RG-13 bis). */
final readonly class AlertesSequence
{
    /** Refus E03 et E08 : clé du message => type de notification. */
    public const string EPUISEE = 'matricule.sequence_epuisee';
    public const string INCOHERENTE = 'matricule.sequence_incoherente';
    private const array REFUS = [self::EPUISEE => 'SEQUENCE_EPUISEE', self::INCOHERENTE => 'SEQUENCE_INCOHERENTE'];
    private const string SEUIL = 'SEQUENCE_SEUIL';

    public function __construct(
        private EntityManagerInterface $em,
        private Notifier $notifier,
        private ClockInterface $horloge,
        #[Autowire(param: 'app.sequence.seuil_alerte')]
        private int $seuil,
    ) {
    }

    /** Une seule fois : la séquence ne redescend jamais. */
    public function surveiller(int $numero): void
    {
        if ($numero >= $this->seuil && 0 === $this->nombre(self::SEUIL)) {
            $this->envoyer(self::SEUIL, $numero);
        }
    }

    /** À appeler une fois la validation annulée, sinon l'alerte le serait avec elle. Au plus une par jour et par motif. */
    public function signaler(string $cle): void
    {
        $type = self::REFUS[$cle] ?? null;
        if (null !== $type && 0 === $this->nombre($type, $this->horloge->now()->modify('-1 day'))) {
            $sequence = $this->em->find(SequenceMatricule::class, SequenceMatricule::ID);
            $this->envoyer($type, $sequence?->getDerniereValeur() ?? 0);
        }
    }

    /** Un import a apporté des numéros que la séquence ne couvre pas encore : elle ne monte qu'avec leur accord (US-054). */
    public function signalerImport(int $valeur): void
    {
        $this->envoyer('SEQUENCE_IMPORT', $valeur);
    }

    private function envoyer(string $type, int $valeur): void
    {
        $this->notifier->notifierComptes(
            new Evenement($type, ['valeur' => $valeur, 'maximum' => SequenceMatricule::MAXIMUM], '/administration/sequence'),
            ...$this->em->getRepository(Utilisateur::class)->findBy(['role' => Role::SuperAdmin]),
        );
    }

    private function nombre(string $type, ?\DateTimeImmutable $depuis = null): int
    {
        $requete = $this->em->createQueryBuilder()->select('COUNT(n)')->from(Notification::class, 'n')->where('n.type = :type')->setParameter('type', $type);
        if (null !== $depuis) {
            $requete->andWhere('n.creeLe > :depuis')->setParameter('depuis', $depuis);
        }

        return (int) $requete->getQuery()->getSingleScalarResult();
    }
}

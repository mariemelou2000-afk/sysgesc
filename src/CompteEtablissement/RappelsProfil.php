<?php

declare(strict_types=1);

namespace App\CompteEtablissement;

use App\Commun\Calendrier;
use App\Etablissement\Completude;
use App\Etablissement\Entity\Etablissement;
use App\Notification\Entity\Notification;
use App\Notification\Evenement;
use App\Notification\Notifier;
use App\Utilisateur\Entity\Utilisateur;
use App\Utilisateur\Role;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** Rappel aux établissements dont le profil reste incomplet (US-064, RG-53). */
final readonly class RappelsProfil
{
    /** Code cité par docs/04 ; le rappel porte sur tout le profil. */
    private const string TYPE = 'RAPPEL_PHOTOS';

    public function __construct(
        private EntityManagerInterface $em,
        private AccesCompte $acces,
        private Completude $completude,
        private Notifier $notifier,
        private Calendrier $calendrier,
        #[Autowire(param: 'app.profil.rappel_jours')]
        private int $jours,
    ) {
    }

    /** @return int nombre de rappels envoyés */
    public function envoyer(): int
    {
        /** @var list<array{id: int, creeLe: \DateTimeImmutable}> $comptes */
        $comptes = $this->em->createQuery('SELECT u.id, u.creeLe FROM '.Utilisateur::class.' u WHERE u.role = :role AND u.actif = true ORDER BY u.id')
            ->setParameter('role', Role::Etablissement->value)->getArrayResult();
        $nombre = 0;
        foreach ($comptes as ['id' => $id, 'creeLe' => $creeLe]) {
            $nombre += $this->em->wrapInTransaction(fn (): int => $this->rappeler($id, $creeLe));
            // Des milliers d'établissements : la mémoire ne doit pas grandir avec eux.
            $this->em->clear();
        }

        return $nombre;
    }

    private function rappeler(int $id, \DateTimeImmutable $creeLe): int
    {
        // Verrouillé : deux tâches lancées ensemble n'envoient pas deux rappels.
        $compte = $this->em->find(Utilisateur::class, $id, LockMode::PESSIMISTIC_WRITE);
        if (null === $compte || !$this->acces->estOuvert($compte)) {
            return 0;
        }
        // Le premier rappel attend autant que les suivants, à partir de la création du compte.
        $dernier = $this->dernier($compte);
        if ($this->estRecent($dernier ?? $creeLe)) {
            return 0;
        }
        $etablissement = $this->em->find(Etablissement::class, $compte->getEtablissementId());
        if (null === $etablissement || $etablissement->estVerrouille() || !$this->completude->dependDeLui($etablissement)) {
            return 0;
        }
        $this->notifier->notifierComptes(new Evenement(self::TYPE, [
            'nom' => $etablissement->getNom(), 'pourcentage' => $this->completude->calculer($etablissement)['pourcentage'],
        ], '/etablissements/'.$etablissement->getId(), 'etablissement', $etablissement->getId()), $compte);

        // Rien n'est parti si le compte a refusé ces rappels.
        return $this->dernier($compte) != $dernier ? 1 : 0;
    }

    private function dernier(Utilisateur $compte): ?\DateTimeImmutable
    {
        return $this->em->getRepository(Notification::class)->findOneBy(['destinataire' => $compte, 'type' => self::TYPE], ['creeLe' => 'DESC', 'id' => 'DESC'])?->getCreeLe();
    }

    /** En jours du calendrier : quelques secondes d'écart entre deux passages ne décalent pas le rappel d'un jour. */
    private function estRecent(\DateTimeImmutable $date): bool
    {
        $limite = $this->calendrier->aujourdhui()->modify("-$this->jours days")->format('Y-m-d');

        return $date->setTimezone(new \DateTimeZone(Calendrier::FUSEAU))->format('Y-m-d') > $limite;
    }
}

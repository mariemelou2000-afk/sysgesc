<?php

declare(strict_types=1);

namespace App\Codification;

use App\Codification\Entity\CodificationVersion;
use App\Codification\Entity\SequenceMatricule;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/** Crée la version de codification qui suit la dernière (docs/06 §4 bis). */
final readonly class Versions
{
    public function __construct(
        private EntityManagerInterface $em,
        private ClockInterface $horloge,
        private TokenStorageInterface $jetons,
    ) {
    }

    /** Numéro de la version en vigueur ; 0 avant tout chargement. */
    public function courante(): int
    {
        return $this->em->getRepository(CodificationVersion::class)->findOneBy([], ['numero' => 'DESC'])?->getNumero() ?? 0;
    }

    /**
     * Fait attendre tout autre changement de code jusqu'à la fin de la transaction. À appeler en
     * premier : la base donne alors les valeurs à jour, et non celles du début de l'attente.
     *
     * Le verrou porte sur la ligne de la séquence, qui existe toujours. Verrouiller la dernière
     * version provoquerait des interblocages, puisque chaque changement en ajoute une.
     */
    public function verrouiller(): void
    {
        $this->em->getConnection()->executeQuery('SELECT id FROM sequence_matricule WHERE id = ? FOR UPDATE', [SequenceMatricule::ID])->free();
    }

    /** À appeler dans la transaction qui change les codes ; l'écriture est faite par l'appelant. */
    public function creer(?string $commentaire): CodificationVersion
    {
        // Deux changements simultanés reçoivent deux numéros successifs.
        $this->verrouiller();
        $derniere = $this->em->createQuery('SELECT v FROM '.CodificationVersion::class.' v ORDER BY v.numero DESC')
            ->setMaxResults(1)
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getOneOrNullResult();
        $auteur = $this->jetons->getToken()?->getUser();

        $version = new CodificationVersion(
            ($derniere instanceof CodificationVersion ? $derniere->getNumero() : 0) + 1,
            $commentaire,
            $auteur instanceof Utilisateur ? $auteur : null,
            $this->horloge->now(),
        );
        $this->em->persist($version);

        return $version;
    }
}

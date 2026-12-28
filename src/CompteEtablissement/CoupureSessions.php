<?php

declare(strict_types=1);

namespace App\CompteEtablissement;

use App\Etablissement\Entity\Etablissement;
use App\Referentiel\Entity\StatutEtablissement;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Un établissement qui n'est plus « ouvert et fonctionnel » perd ses sessions pour de bon : elles ne renaissent pas
 * au retour du statut. Écoute la base, et non un écran : un agent, un import ou une future action passent tous par ici.
 */
#[AsDoctrineListener(Events::onFlush)]
final readonly class CoupureSessions
{
    public function __construct(
        #[Autowire(param: 'app.compte_etablissement.reactivation_auto')]
        private bool $reactivationAuto,
    ) {
    }

    public function onFlush(OnFlushEventArgs $evenement): void
    {
        $em = $evenement->getObjectManager();
        $uow = $em->getUnitOfWork();
        $statuts = [];
        foreach ($uow->getScheduledEntityUpdates() as $entite) {
            if ($entite instanceof Etablissement && isset($uow->getEntityChangeSet($entite)['statut']) && StatutEtablissement::OUVERT_FONCTIONNEL !== $entite->getStatut()->getCode()) {
                $statuts[(int) $entite->getId()] = $entite->getStatut();
            }
        }
        if ([] === $statuts) {
            return;
        }
        $meta = $em->getClassMetadata(Utilisateur::class);
        foreach ($em->getRepository(Utilisateur::class)->findBy(['etablissementId' => array_keys($statuts)]) as $compte) {
            $compte->couperSessions();
            if (!$this->reactivationAuto && !$compte->estSuspendu()) {
                // Un agent devra lever la suspension.
                $statut = $statuts[(int) $compte->getEtablissementId()];
                $compte->suspendre(implode(' / ', array_unique(array_filter([$statut->getLibelleFr(), $statut->getLibelleEn()]))));
            }
            $uow->computeChangeSet($meta, $compte);
        }
    }
}

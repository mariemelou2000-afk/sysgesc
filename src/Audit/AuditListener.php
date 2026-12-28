<?php

declare(strict_types=1);

namespace App\Audit;

use App\Audit\Attribut\NonAudite;
use App\Audit\Entity\JournalAudit;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PostPersistEventArgs;
use Doctrine\ORM\Event\PostRemoveEventArgs;
use Doctrine\ORM\Event\PostUpdateEventArgs;
use Doctrine\ORM\Events;
use Doctrine\ORM\PersistentCollection;
use Psr\Clock\ClockInterface;

/**
 * Journalise toute écriture faite par Doctrine (RG-90), dans la même transaction qu'elle :
 * une écriture annulée ne laisse aucune trace, une écriture validée en laisse toujours une.
 *
 * Les requêtes UPDATE/DELETE directes (DQL ou SQL) échappent à cet écouteur :
 * ne pas les utiliser sur les entités métier.
 */
#[AsDoctrineListener(Events::onFlush)]
#[AsDoctrineListener(Events::postPersist)]
#[AsDoctrineListener(Events::postUpdate)]
#[AsDoctrineListener(Events::postRemove)]
final class AuditListener
{
    /** @var \WeakMap<object, array{string, array<string, mixed>}> identifiant et état avant suppression */
    private \WeakMap $supprimees;

    /** @var \WeakMap<object, array{array<string, mixed>, array<string, mixed>}> liaisons à joindre à la modification qui suit */
    private \WeakMap $liaisons;

    public function __construct(
        private readonly ContexteAudit $contexte,
        private readonly ClockInterface $horloge,
    ) {
        $this->supprimees = new \WeakMap();
        $this->liaisons = new \WeakMap();
    }

    public function onFlush(OnFlushEventArgs $evenement): void
    {
        $em = $evenement->getObjectManager();
        $etat = new EtatEntite($em);

        // Après la suppression, Doctrine a effacé l'identifiant : le relever maintenant.
        foreach ($em->getUnitOfWork()->getScheduledEntityDeletions() as $entite) {
            if ($this->estAuditee($em, $entite)) {
                $this->supprimees[$entite] = [$etat->identifiant($entite), $etat->complet($entite)];
            }
        }

        $this->journaliserLiaisons($em, $etat);
    }

    public function postPersist(PostPersistEventArgs $evenement): void
    {
        $entite = $evenement->getObject();
        $em = $evenement->getObjectManager();
        if ($this->estAuditee($em, $entite)) {
            $etat = new EtatEntite($em);
            $this->inserer($em, $this->entree($em, ActionAudit::Creation, $entite, $etat->identifiant($entite), null, $etat->complet($entite)));
        }
    }

    public function postUpdate(PostUpdateEventArgs $evenement): void
    {
        $entite = $evenement->getObject();
        $em = $evenement->getObjectManager();
        if (!$this->estAuditee($em, $entite)) {
            return;
        }

        $etat = new EtatEntite($em);
        $meta = $em->getClassMetadata($entite::class);
        [$avant, $apres] = $this->liaisons[$entite] ?? [[], []];
        unset($this->liaisons[$entite]);
        foreach ($em->getUnitOfWork()->getEntityChangeSet($entite) as $champ => $changement) {
            if ($changement instanceof PersistentCollection) {
                continue; // Voir journaliserLiaisons().
            }
            $colonne = $etat->colonne($meta, $champ);
            $avant[$colonne] = $etat->valeurDuChamp($meta, $champ, $changement[0]);
            $apres[$colonne] = $etat->valeurDuChamp($meta, $champ, $changement[1]);
        }

        if ([] !== $apres) {
            $this->inserer($em, $this->entree($em, ActionAudit::Modification, $entite, $etat->identifiant($entite), $avant, $apres));
        }
    }

    public function postRemove(PostRemoveEventArgs $evenement): void
    {
        $entite = $evenement->getObject();
        if (isset($this->supprimees[$entite])) {
            [$identifiant, $avant] = $this->supprimees[$entite];
            unset($this->supprimees[$entite]);
            $em = $evenement->getObjectManager();
            $this->inserer($em, $this->entree($em, ActionAudit::Suppression, $entite, $identifiant, $avant, null));
        }
    }

    /**
     * Ajouts et retraits dans une relation plusieurs-à-plusieurs d'une entité existante.
     * Doctrine n'émet aucun événement pendant leur écriture : elles rejoignent l'entrée de l'entité si elle
     * change aussi, sinon une entrée est ajoutée au même flush.
     */
    private function journaliserLiaisons(EntityManagerInterface $em, EtatEntite $etat): void
    {
        $uow = $em->getUnitOfWork();
        /** @var array<string, array{object, string, list<string>, list<string>}> $changements */
        $changements = [];

        // Une collection remplacée est à la fois supprimée (l'ancienne) et mise à jour (la nouvelle).
        foreach ([[$uow->getScheduledCollectionDeletions(), false], [$uow->getScheduledCollectionUpdates(), true]] as [$collections, $conservee]) {
            foreach ($collections as $collection) {
                $proprietaire = $collection->getOwner();
                if (!$collection->getMapping()->isManyToManyOwningSide()
                    || null === $proprietaire
                    || !$this->estAuditee($em, $proprietaire)
                    || $uow->isScheduledForInsert($proprietaire)
                    || $uow->isScheduledForDelete($proprietaire)
                ) {
                    continue;
                }

                $champ = $collection->getMapping()->fieldName;
                $cle = spl_object_id($proprietaire).$champ;
                $changements[$cle] = [
                    $proprietaire,
                    $champ,
                    $changements[$cle][2] ?? $etat->identifiants($collection->getSnapshot()),
                    $conservee ? $etat->identifiants($collection->toArray()) : [],
                ];
            }
        }

        foreach ($changements as [$proprietaire, $champ, $avant, $apres]) {
            if ($avant === $apres) {
                continue;
            }
            if ($uow->isScheduledForUpdate($proprietaire)) {
                [$dejaAvant, $dejaApres] = $this->liaisons[$proprietaire] ?? [[], []];
                $this->liaisons[$proprietaire] = [[...$dejaAvant, $champ => $avant], [...$dejaApres, $champ => $apres]];
            } else {
                $entree = $this->entree($em, ActionAudit::Modification, $proprietaire, $etat->identifiant($proprietaire), [$champ => $avant], [$champ => $apres]);
                $em->persist($entree);
                $uow->computeChangeSet($em->getClassMetadata(JournalAudit::class), $entree);
            }
        }
    }

    /**
     * @param array<string, mixed>|null $avant
     * @param array<string, mixed>|null $apres
     */
    private function entree(EntityManagerInterface $em, ActionAudit $action, object $entite, string $identifiant, ?array $avant, ?array $apres): JournalAudit
    {
        return new JournalAudit(
            $action,
            $em->getClassMetadata($entite::class)->getTableName(),
            $identifiant,
            $avant,
            $apres,
            $this->contexte->utilisateurId(),
            $this->contexte->ip(),
            $this->horloge->now()->setTimezone(new \DateTimeZone('UTC')),
            $this->contexte->origine($entite),
        );
    }

    /** Insertion directe : Doctrine n'accepte plus de nouvelle entité pendant l'écriture. */
    private function inserer(EntityManagerInterface $em, JournalAudit $entree): void
    {
        $em->getConnection()->insert('journal_audit', [
            'action' => $entree->getAction()->value,
            'entite' => $entree->getEntite(),
            'entite_id' => $entree->getEntiteId(),
            'avant' => $entree->getAvant(),
            'apres' => $entree->getApres(),
            'utilisateur_id' => $entree->getUtilisateurId(),
            'ip' => $entree->getIp(),
            'cree_le' => $entree->getCreeLe(),
            'origine' => $entree->getOrigine(),
        ], ['avant' => Types::JSON, 'apres' => Types::JSON, 'cree_le' => Types::DATETIME_IMMUTABLE]);
    }

    private function estAuditee(EntityManagerInterface $em, object $entite): bool
    {
        // Par les métadonnées : l'objet peut être un proxy, qui n'hérite pas des attributs.
        return [] === $em->getClassMetadata($entite::class)->getReflectionClass()->getAttributes(NonAudite::class);
    }
}

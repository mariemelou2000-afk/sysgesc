<?php

declare(strict_types=1);

namespace App\Recherche;

use App\Commun\Langue\Langue;
use App\Recherche\Champ\ChampsDerives;
use App\Recherche\Champ\ChampsFixes;
use App\Recherche\Entity\ChampFiltrable;
use App\Referentiel\Chargement\BilanChargement;
use App\Referentiel\Entity\Commodite;
use App\Referentiel\Entity\TypeLocal;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Tient « champ_filtrable » à jour (RG-100) : une commodité ou un type de local ajouté, modifié ou supprimé
 * change son filtre dans la même écriture, d'où qu'elle vienne. Avant l'audit, qui relève aussi ces changements.
 */
#[AsDoctrineListener(Events::onFlush, priority: 10)]
final readonly class SynchronisationFiltres
{
    public function __construct(private TranslatorInterface $traducteur)
    {
    }

    public function onFlush(OnFlushEventArgs $evenement): void
    {
        $em = $evenement->getObjectManager();
        $uow = $em->getUnitOfWork();
        $meta = $em->getClassMetadata(ChampFiltrable::class);
        $changes = [];
        foreach ($uow->getScheduledEntityInsertions() as $element) {
            if ($element instanceof Commodite || $element instanceof TypeLocal) {
                $changes[] = $this->creer($element);
            }
        }
        foreach ($uow->getScheduledEntityUpdates() as $element) {
            if (!$element instanceof Commodite && !$element instanceof TypeLocal) {
                continue;
            }
            $avant = $uow->getEntityChangeSet($element);
            $ancien = $avant['code'][0] ?? null;
            $filtre = $this->trouver($em, ChampsDerives::source($element, \is_string($ancien) ? $ancien : null));
            if (null === $filtre) {
                $changes[] = $this->creer($element);
                continue;
            }
            $this->suivre($filtre, $element, isset($avant['actif']), isset($avant['libelleFr']) || isset($avant['libelleEn']));
            if (isset($avant['code'])) {
                $meta->setFieldValue($filtre, 'code', ChampsDerives::champ($element)->code);
            }
            $changes[] = $filtre;
        }
        foreach ($uow->getScheduledEntityDeletions() as $element) {
            $filtre = $element instanceof Commodite || $element instanceof TypeLocal ? $this->trouver($em, ChampsDerives::source($element)) : null;
            if (null !== $filtre) {
                $em->remove($filtre);
            }
        }
        foreach ($changes as $filtre) {
            $em->persist($filtre);
            $uow->computeChangeSet($meta, $filtre);
        }
    }

    /** Inscrit les filtres fixes absents, pour que l'administration les règle ; les autres ne changent pas. */
    public function completer(EntityManagerInterface $em, BilanChargement $bilan): void
    {
        $connus = array_map(static fn (ChampFiltrable $c): string => $c->getCode(), $em->getRepository(ChampFiltrable::class)->findAll());
        foreach (ChampsFixes::tous() as $rang => $champ) {
            if (\in_array($champ->code, $connus, true)) {
                $bilan->present('champ_filtrable');
                continue;
            }
            $filtre = new ChampFiltrable($champ, $this->libelle($champ->code, Langue::Francais), $this->libelle($champ->code, Langue::Anglais));
            $filtre->setRang($rang);
            $em->persist($filtre);
            $bilan->ajoute('champ_filtrable');
        }
    }

    public function libelle(string $code, ?Langue $langue = null): string
    {
        return $this->traducteur->trans("filtre.champ.$code", locale: $langue?->value);
    }

    private function creer(Commodite|TypeLocal $element): ChampFiltrable
    {
        $filtre = new ChampFiltrable(ChampsDerives::champ($element), $element->getLibelleFr(), $element->getLibelleEn());
        $this->suivre($filtre, $element, true, true);

        return $filtre;
    }

    /** Un état ou un libellé changé sur le filtre lui-même reste, tant que celui de l'élément ne change pas. */
    private function suivre(ChampFiltrable $filtre, Commodite|TypeLocal $element, bool $etat, bool $libelles): void
    {
        $filtre->recopier(ChampsDerives::champ($element));
        $filtre->setRang($element->getRang());
        if ($etat) {
            $filtre->setActif($element->estActif());
        }
        if ($libelles) {
            $filtre->definirLibelles($element->getLibelleFr(), $element->getLibelleEn());
        }
    }

    private function trouver(EntityManagerInterface $em, string $source): ?ChampFiltrable
    {
        return $em->getRepository(ChampFiltrable::class)->findOneBy(['source' => $source]);
    }
}

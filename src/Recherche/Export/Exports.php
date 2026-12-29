<?php

declare(strict_types=1);

namespace App\Recherche\Export;

use App\Acces\Droits;
use App\Acces\Permission;
use App\Audit\ActionAudit;
use App\Audit\Journal;
use App\Commun\Calendrier;
use App\Commun\Erreur\ErreurMetier;
use App\Commun\Export\Feuille;
use App\Commun\Export\FichierCsv;
use App\Commun\Export\FichierExcel;
use App\Commun\Langue\Langue;
use App\Fichier\Stockage;
use App\Notification\Evenement;
use App\Notification\Notifier;
use App\Recherche\ChoixColonnes;
use App\Recherche\Dto\DemandeExport;
use App\Recherche\Dto\DemandeRecherche;
use App\Recherche\Entity\ExportDemande;
use App\Recherche\RechercheEtablissements;
use App\Recherche\Requete\Colonnes;
use App\Recherche\TypeFiltre;
use App\Utilisateur\Entity\PerimetreUtilisateur;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Exports du répertoire (US-098, RG-103). Le fichier est préparé avec les droits de son auteur, tout de suite ou par la
 * tâche planifiée au-delà de la limite, puis gardé hors du dossier public le temps de le télécharger.
 */
final readonly class Exports
{
    public function __construct(
        private EntityManagerInterface $em,
        private Droits $droits,
        private RechercheEtablissements $recherche,
        private Colonnes $colonnes,
        private ChoixColonnes $choix,
        private DescriptionCriteres $criteres,
        private Stockage $stockage,
        private Journal $journal,
        private Notifier $notifier,
        private Calendrier $calendrier,
        private MessageBusInterface $bus,
        private TranslatorInterface $traducteur,
        private LocaleSwitcher $langues,
        private NormalizerInterface&DenormalizerInterface $serialiseur,
        #[Autowire(param: 'app.export.limite_synchrone')]
        private int $limite,
        #[Autowire(param: 'app.export.validite_heures')]
        private int $heures,
    ) {
    }

    /** @return array<string, mixed> */
    public function demander(DemandeExport $demande, Utilisateur $compte): array
    {
        $this->droits->exiger($compte, Permission::EtablissementExporter);
        $recherche = $demande->recherche;
        $colonnes = null === $recherche->colonnes ? $this->choix->choisies($compte) : $this->colonnes->choisir($recherche->colonnes, $compte);
        $this->colonnes->choisir([$recherche->tri], $compte);
        $total = $this->recherche->compter($this->recherche->requete($recherche, $compte, Permission::EtablissementExporter));
        if (0 === $total || [] === $colonnes) {
            throw new ErreurMetier('export.vide');
        }
        /** @var array<string, mixed> $filtres */
        $filtres = $this->serialiseur->normalize($recherche);
        unset($filtres['colonnes'], $filtres['page'], $filtres['par_page']);
        $maintenant = $this->calendrier->maintenant();
        $export = new ExportDemande($compte, $demande->format, $filtres, array_column($colonnes, 'code'), Langue::from($this->langues->getLocale()), $this->empreinte($compte), $maintenant, $this->expiration());
        $this->em->wrapInTransaction(function () use ($export, $total): void {
            $this->em->persist($export);
            $this->em->flush();
            if ($total <= $this->limite) {
                $this->preparer($export);
            } else {
                $this->bus->dispatch(new PreparerExport((int) $export->getId()));
            }
        });

        return $this->presenter($export);
    }

    public function preparer(ExportDemande $export): void
    {
        $compte = $export->getUtilisateur();
        // Le compte a pu être suspendu, ou perdre ses droits, depuis la demande.
        if (!$compte->peutSeConnecter() || $export->getDroits() !== $this->empreinte($compte)) {
            throw new ErreurMetier('export.droits_changes', statut: 403);
        }
        $this->droits->exiger($compte, Permission::EtablissementExporter);
        $fichier = $this->langues->runWithLocale($export->getLangue()->value, fn (): array => $this->ecrire($export, $compte));
        $this->journal->noter(ActionAudit::Export, 'etablissement', '*', [
            'format' => $export->getFormat()->value, 'lignes' => $fichier[1], 'colonnes' => $export->getColonnes(), 'filtres' => array_filter($export->getFiltres(), static fn (mixed $v): bool => !\in_array($v, [null, '', false], true)),
        ]);
        $export->terminer($fichier[0], $fichier[1], $this->expiration());
        $this->em->flush();
    }

    /** @return list<array<string, mixed>> ceux de ce compte qui peuvent encore servir, le plus récent d'abord */
    public function lister(Utilisateur $compte): array
    {
        $this->droits->exiger($compte, Permission::EtablissementExporter);
        /** @var list<ExportDemande> $exports */
        $exports = $this->em->createQueryBuilder()->select('x')->from(ExportDemande::class, 'x')
            ->where('x.utilisateur = :compte AND (x.expireLe > :maintenant OR x.statut = :en_cours)')->setParameter('compte', $compte)->setParameter('en_cours', StatutExport::EnCours->value)->setParameter('maintenant', $this->calendrier->maintenant())
            ->orderBy('x.id', 'DESC')->getQuery()->getResult();

        return array_map($this->presenter(...), $exports);
    }

    public function servir(int $id, Utilisateur $compte): BinaryFileResponse
    {
        $this->droits->exiger($compte, Permission::EtablissementExporter);
        $export = $this->em->getRepository(ExportDemande::class)->findOneBy(['id' => $id, 'utilisateur' => $compte]) ?? throw new ErreurMetier('erreur.introuvable', statut: 404);
        if (null === $export->getFichier() || $export->getExpireLe() <= $this->calendrier->maintenant()) {
            throw new ErreurMetier('export.indisponible', statut: 410);
        }
        if ($export->getDroits() !== $this->empreinte($compte)) {
            throw new ErreurMetier('export.droits_changes', statut: 403);
        }
        $jour = $export->getCreeLe()->setTimezone(new \DateTimeZone(Calendrier::FUSEAU))->format('Y-m-d');
        $nom = $this->traducteur->trans('export.fichier', locale: $export->getLangue()->value);

        return $this->stockage->servir($export->getFichier(), "$nom-$jour.{$export->getFormat()->value}", $export->getFormat()->mime());
    }

    /**
     * Un export jamais préparé, parce que la tâche planifiée était arrêtée, devient un échec dont l'auteur est prévenu.
     *
     * @return int fichiers effacés
     */
    public function purger(): int
    {
        /** @var list<ExportDemande> $exports */
        $exports = $this->em->createQueryBuilder()->select('x')->from(ExportDemande::class, 'x')
            ->where('x.expireLe <= :maintenant AND x.statut <> :expire')->setParameter('maintenant', $this->calendrier->maintenant())->setParameter('expire', StatutExport::Expire->value)
            ->getQuery()->getResult();
        $chemins = [];
        foreach ($exports as $export) {
            if (StatutExport::EnCours === $export->getStatut()) {
                $export->echouer($this->expiration());
                $this->notifier->notifierComptes(new Evenement('EXPORT_ECHEC', ['nombre' => 0, 'heures' => $this->heures], '/exports'), $export->getUtilisateur());
                continue;
            }
            $chemins[] = $export->getFichier();
            $export->expirer();
        }
        $this->em->flush();
        $chemins = array_values(array_filter($chemins));
        $this->stockage->effacer(...$chemins);

        return \count($chemins);
    }

    /** @return array{string, int} fichier rangé, nombre de lignes */
    private function ecrire(ExportDemande $export, Utilisateur $compte): array
    {
        $demande = $this->serialiseur->denormalize($export->getFiltres(), DemandeRecherche::class);
        $colonnes = $this->colonnes->choisir($export->getColonnes(), $compte);
        $entetes = array_column($this->colonnes->decrire($colonnes), 'libelle');
        $nombre = 0;
        $lignes = function () use ($demande, $colonnes, $compte, $export, &$nombre): iterable {
            $dates = FormatExport::Excel === $export->getFormat() ? array_column(array_filter($colonnes, static fn ($c): bool => TypeFiltre::Date === $c->type), 'code') : [];
            foreach ($this->recherche->lignes($demande, $colonnes, $compte, Permission::EtablissementExporter) as $ligne) {
                ++$nombre;
                foreach ($dates as $code) {
                    $ligne[$code] = \is_string($ligne[$code]) ? new \DateTimeImmutable($ligne[$code]) : null;
                }
                yield array_values($ligne);
            }
        };
        $temporaire = tempnam(sys_get_temp_dir(), 'export') ?: throw new \RuntimeException('Fichier temporaire indisponible.');
        try {
            if (FormatExport::Csv === $export->getFormat()) {
                FichierCsv::ecrire($temporaire, $entetes, $lignes(), $export->getLangue()->separateurCsv());
            } else {
                FichierExcel::ecrire(
                    $temporaire,
                    new Feuille($this->traducteur->trans('export.feuille.etablissements'), $entetes, $lignes()),
                    // Après l'autre : le nombre de lignes est alors connu.
                    new Feuille($this->traducteur->trans('export.feuille.criteres'), [$this->traducteur->trans('export.information'), $this->traducteur->trans('export.valeur')], $this->informations($demande, $compte, $export, $nombre)),
                );
            }
            $depose = $this->stockage->ranger((string) file_get_contents($temporaire), 'exports/'.$compte->getId(), 'export', $export->getFormat()->value, $export->getFormat()->mime());
        } finally {
            unlink($temporaire);
        }

        return [$depose->chemin, $nombre];
    }

    /** @return iterable<list<string|int>> */
    private function informations(DemandeRecherche $demande, Utilisateur $compte, ExportDemande $export, int &$nombre): iterable
    {
        yield [$this->traducteur->trans('export.date'), $export->getCreeLe()->setTimezone(new \DateTimeZone(Calendrier::FUSEAU))->format('Y-m-d H:i')];
        yield [$this->traducteur->trans('export.auteur'), trim($compte->getPrenom().' '.$compte->getNom())];
        yield [$this->traducteur->trans('export.nombre'), $nombre];
        foreach ($this->criteres->decrire($demande, $compte) as $critere) {
            yield [$this->traducteur->trans('export.critere.titre'), $critere];
        }
    }

    /** @return array{id: int|null, format: string, statut: string, nombre_lignes: int|null, cree_le: string, expire_le: string} */
    private function presenter(ExportDemande $export): array
    {
        // Trop vieux pour être encore attendu, même si la purge n'est pas passée non plus.
        $abandonne = StatutExport::EnCours === $export->getStatut() && $export->getExpireLe() <= $this->calendrier->maintenant();

        return [
            'id' => $export->getId(), 'format' => $export->getFormat()->value, 'statut' => ($abandonne ? StatutExport::Erreur : $export->getStatut())->value, 'nombre_lignes' => $export->getNombreLignes(),
            'cree_le' => $export->getCreeLe()->format(\DATE_ATOM), 'expire_le' => $export->getExpireLe()->format(\DATE_ATOM),
        ];
    }

    private function expiration(): \DateTimeImmutable
    {
        return $this->calendrier->maintenant()->modify("+$this->heures hours");
    }

    /** Change avec le rôle, le périmètre et l'accès aux données personnelles : tout ce qui décide du contenu. */
    private function empreinte(Utilisateur $compte): string
    {
        $lignes = array_map(static fn (PerimetreUtilisateur $l): string => implode('/', [$l->getDirection()?->getId(), $l->getSecteur()?->value, $l->getBranche()?->getId(), (int) $l->estGlobalLecture()]), $compte->getPerimetres());
        sort($lignes);

        return hash('sha256', json_encode([$compte->getRole()->value, $lignes, $this->droits->possede($compte, Permission::DonneesPersonnellesVoir)], \JSON_THROW_ON_ERROR));
    }
}

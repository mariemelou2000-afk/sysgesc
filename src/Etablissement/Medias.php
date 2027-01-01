<?php

declare(strict_types=1);

namespace App\Etablissement;

use App\Acces\Droits;
use App\Acces\Permission;
use App\Commun\Calendrier;
use App\Commun\Erreur\ErreurMetier;
use App\Commun\Saisie\Controle;
use App\Commun\Saisie\Controles;
use App\Etablissement\Entity\Etablissement;
use App\Etablissement\Entity\Media;
use App\Fichier\Stockage;
use App\Notification\Evenement;
use App\Notification\Notifier;
use App\Referentiel\Entity\CategorieMedia;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Logo, couverture et galerie (US-063, RG-34, docs/12 du 28/12/2026). Le droit d'agir est vérifié par le contrôleur ;
 * ce que chacun peut voir, ici : seules les photos validées sortent du cercle de ceux qui les envoient ou les valident.
 */
final readonly class Medias
{
    public function __construct(
        private EntityManagerInterface $em,
        private Controles $controles,
        private Droits $droits,
        private Calendrier $calendrier,
        private Stockage $stockage,
        private Notifier $notifier,
        private Liens $liens,
        #[Autowire(param: 'app.medias.galerie_maximum')]
        private int $galerieMaximum,
        #[Autowire(param: 'app.medias.rejet_jours')]
        private int $rejetJours,
    ) {
    }

    /** @return array<string, mixed> */
    public function proposer(): array
    {
        return [
            'categories' => array_map(
                fn (CategorieMedia $c): array => [...$this->liens->lien($c), 'unique' => $c->unique],
                $this->em->getRepository(CategorieMedia::class)->findBy(['actif' => true], ['rang' => 'ASC', 'id' => 'ASC']),
            ),
            'maximum' => $this->galerieMaximum,
        ];
    }

    /** @return list<array<string, mixed>> dans l'ordre des catégories, puis d'envoi */
    public function lister(Etablissement $etablissement, Utilisateur $compte): array
    {
        $complet = $this->voitTout($etablissement, $compte);

        return array_map(fn (Media $m): array => [
            'id' => $m->getId(),
            'categorie' => $this->liens->lien($m->getCategorieMedia()),
            'legende' => $m->legende,
            'statut' => $m->getStatut()->value,
            'motif_rejet' => $m->getMotifRejet(),
            'ajoute_le' => $m->getCreeLe()->format(\DATE_ATOM),
        ], array_values(array_filter($this->de($etablissement), static fn (Media $m): bool => $complet || StatutMedia::Valide === $m->getStatut())));
    }

    /** Une photo envoyée par un validateur est validée d'office ; les autres attendent (RG-34). */
    public function ajouter(Etablissement $etablissement, ?int $categorie, ?string $legende, ?UploadedFile $recu, Utilisateur $auteur): void
    {
        $controle = $this->controles->ouvrir();
        $categorieMedia = $controle->choisir(CategorieMedia::class, $categorie, 'categorie_media', requis: true);
        $legende = Controle::texte($legende);
        if (mb_strlen((string) $legende) > 200) {
            $controle->refuser('legende', 'referentiel.trop_long', ['{{ limit }}' => '200']);
        }
        $controle->terminer($categorie);
        \assert(null !== $categorieMedia);
        // Avant de lire l'image, qui coûte ; contrôlé de nouveau fiche verrouillée.
        $this->exigerPlace($etablissement, $categorieMedia);

        [$photo, $miniature] = $this->stockage->deposerPhoto($recu, 'medias/'.$etablissement->getId());
        try {
            $this->seul($etablissement, function () use ($etablissement, $categorieMedia, $photo, $miniature, $legende, $auteur): array {
                $this->droits->exigerSur($auteur, Permission::MediaTeleverser, $etablissement);
                Rubriques::exigerModifiable($etablissement);
                $this->exigerPlace($etablissement, $categorieMedia);
                $maintenant = $this->calendrier->maintenant();
                $media = new Media($etablissement, $categorieMedia, $photo, $miniature, $legende, $auteur, $maintenant);
                $valide = $this->droits->permet($auteur, Permission::MediaValider, $etablissement);
                $attendaient = $this->enAttente($etablissement);
                if ($valide) {
                    $media->traiter(null, $auteur, $maintenant);
                }
                $retires = $this->remplaces($media);
                array_map($this->em->remove(...), $retires);
                $this->em->persist($media);
                $etablissement->marquerModifie($auteur, $maintenant);
                $this->em->flush();
                // Une seule annonce tant que des photos attendent : les agents savent déjà qu'il y en a.
                if (!$valide && [] === $attendaient) {
                    $this->notifier->notifierPerimetre($this->evenement('MEDIA_A_VALIDER', $etablissement), $etablissement, $auteur);
                }
                $this->annoncerValidations($etablissement);

                return $retires;
            });
        } catch (\Throwable $erreur) {
            $this->stockage->abandonner($photo);
            $this->stockage->abandonner($miniature);
            throw $erreur;
        }
    }

    /** Une légende validée avec sa photo ne change plus que par un validateur : elle est publiée avec elle. */
    public function legender(Etablissement $etablissement, int $id, ?string $legende, Utilisateur $auteur): void
    {
        $this->seul($etablissement, function () use ($etablissement, $id, $legende, $auteur): array {
            $this->droits->exigerSur($auteur, Permission::MediaTeleverser, $etablissement);
            Rubriques::exigerModifiable($etablissement);
            $media = $this->relire($etablissement, $id);
            if (StatutMedia::EnAttente !== $media->getStatut() && !$this->droits->permet($auteur, Permission::MediaValider, $etablissement)) {
                throw new ErreurMetier('media.legende_validee', statut: 409);
            }
            if ($media->legende !== Controle::texte($legende)) {
                $media->legende = Controle::texte($legende);
                $etablissement->marquerModifie($auteur, $this->calendrier->maintenant());
                $this->em->flush();
            }

            return [];
        });
    }

    /** @param string|null $motif rejet s'il est donné, validation sinon */
    public function traiter(Etablissement $etablissement, int $id, ?string $motif, Utilisateur $auteur): void
    {
        $this->seul($etablissement, function () use ($etablissement, $id, $motif, $auteur): array {
            $this->droits->exigerSur($auteur, Permission::MediaValider, $etablissement);
            $media = $this->relire($etablissement, $id);
            if (StatutMedia::EnAttente !== $media->getStatut()) {
                throw new ErreurMetier('erreur.conflit', statut: 409);
            }
            $motif = Controle::texte($motif);
            $maintenant = $this->calendrier->maintenant();
            $media->traiter($motif, $auteur, $maintenant);
            $retires = $this->remplaces($media);
            array_map($this->em->remove(...), $retires);
            $etablissement->marquerModifie($auteur, $maintenant);
            $this->em->flush();
            // Chaque rejet est annoncé, avec son motif sur la fiche.
            if (null !== $motif && $media->getCreePar() !== $auteur) {
                $this->notifier->notifierComptes($this->evenement('MEDIA_REJETE', $etablissement), $media->getCreePar());
            }
            $this->annoncerValidations($etablissement);

            return $retires;
        });
    }

    public function supprimer(Etablissement $etablissement, int $id, Utilisateur $auteur): void
    {
        $this->seul($etablissement, function () use ($etablissement, $id, $auteur): array {
            $this->droits->exigerSur($auteur, Permission::MediaTeleverser, $etablissement);
            Rubriques::exigerModifiable($etablissement);
            $media = $this->relire($etablissement, $id);
            $this->em->remove($media);
            $etablissement->marquerModifie($auteur, $this->calendrier->maintenant());
            $this->em->flush();
            $this->annoncerValidations($etablissement);

            return [$media];
        });
    }

    /**
     * Tâche planifiée : une photo rejetée ne sert plus une fois son motif lu. Le journal d'audit garde la trace.
     *
     * @return int nombre de photos retirées
     */
    public function purgerRejetees(): int
    {
        $limite = $this->calendrier->maintenant()->modify("-$this->rejetJours days");
        /** @var list<int> $etablissements */
        $etablissements = $this->em->createQuery('SELECT DISTINCT IDENTITY(m.etablissement) FROM '.Media::class.' m WHERE m.statut = :rejete AND m.valideLe <= :limite')
            ->setParameter('rejete', StatutMedia::Rejete->value)->setParameter('limite', $limite)->getSingleColumnResult();
        $nombre = 0;
        foreach ($etablissements as $id) {
            $etablissement = $this->em->find(Etablissement::class, $id);
            if (null === $etablissement) {
                continue;
            }
            $this->seul($etablissement, function () use ($etablissement, $limite, &$nombre): array {
                $retires = array_values(array_filter($this->de($etablissement), static fn (Media $m): bool => StatutMedia::Rejete === $m->getStatut() && $m->getValideLe() <= $limite));
                array_map($this->em->remove(...), $retires);
                $this->em->flush();
                $nombre += \count($retires);

                return $retires;
            });
            $this->em->clear();
        }

        return $nombre;
    }

    public function servir(Etablissement $etablissement, int $id, bool $miniature, Utilisateur $compte): Response
    {
        $media = $this->trouver($etablissement, $id);
        if (StatutMedia::Valide !== $media->getStatut() && !$this->voitTout($etablissement, $compte)) {
            throw new NotFoundHttpException();
        }

        return $this->stockage->servirPhoto($miniature ? $media->getMiniature() : $media->getFichier(), $media->getMime());
    }

    /** Photo validée d'une catégorie à image unique : la même pour tous ceux qui voient la fiche. */
    public function publiee(Etablissement $etablissement, string $categorie): ?Media
    {
        return array_find($this->de($etablissement), static fn (Media $m): bool => StatutMedia::Valide === $m->getStatut() && $categorie === $m->getCategorieMedia()->getCode());
    }

    private function voitTout(Etablissement $etablissement, Utilisateur $compte): bool
    {
        return $this->droits->permet($compte, Permission::MediaTeleverser, $etablissement) || $this->droits->permet($compte, Permission::MediaValider, $etablissement);
    }

    private function exigerPlace(Etablissement $etablissement, CategorieMedia $categorie): void
    {
        if ($categorie->unique) {
            return;
        }
        $nombre = \count(array_filter($this->de($etablissement), static fn (Media $m): bool => $m->getCategorieMedia() === $categorie && StatutMedia::Rejete !== $m->getStatut()));
        if ($nombre >= $this->galerieMaximum) {
            throw new ErreurMetier('media.galerie_pleine', ['maximum' => $this->galerieMaximum], 409);
        }
    }

    /**
     * Logo et couverture : une image validée remplace toutes les autres ; une image en attente, celles qui ne sont pas validées.
     *
     * @return list<Media>
     */
    private function remplaces(Media $nouveau): array
    {
        if (!$nouveau->getCategorieMedia()->unique || StatutMedia::Rejete === $nouveau->getStatut()) {
            return [];
        }

        return array_values(array_filter($this->de($nouveau->getEtablissement()), static fn (Media $m): bool => $m !== $nouveau
            && $m->getCategorieMedia() === $nouveau->getCategorieMedia()
            && (StatutMedia::Valide === $nouveau->getStatut() || StatutMedia::Valide !== $m->getStatut())));
    }

    /** Une seule annonce par personne, une fois toutes les photos examinées, quel que soit le sort de la dernière. */
    private function annoncerValidations(Etablissement $etablissement): void
    {
        if ([] !== $this->enAttente($etablissement)) {
            return;
        }
        $condition = 'm.etablissement = :etablissement AND m.statut = :valide AND m.auteurPrevenu = false';
        $parametres = ['etablissement' => $etablissement, 'valide' => StatutMedia::Valide->value];
        /** @var list<Utilisateur> $auteurs */
        $auteurs = $this->em->createQuery('SELECT u FROM '.Utilisateur::class.' u WHERE u IN (SELECT IDENTITY(m.creePar) FROM '.Media::class." m WHERE $condition)")
            ->setParameters($parametres)->getResult();
        if ([] === $auteurs) {
            return;
        }
        // Sans passer par le journal d'audit : ce n'est pas une modification de la photo.
        $this->em->createQuery('UPDATE '.Media::class." m SET m.auteurPrevenu = true WHERE $condition")->execute($parametres);
        $this->notifier->notifierComptes($this->evenement('MEDIA_VALIDE', $etablissement), ...$auteurs);
    }

    /** @return list<Media> */
    private function enAttente(Etablissement $etablissement): array
    {
        return $this->em->getRepository(Media::class)->findBy(['etablissement' => $etablissement, 'statut' => StatutMedia::EnAttente]);
    }

    /**
     * Une seule écriture à la fois sur les photos d'un établissement ; les fichiers retirés ne sont effacés
     * qu'une fois le changement enregistré.
     *
     * @param \Closure(): list<Media> $action rend les photos retirées
     */
    private function seul(Etablissement $etablissement, \Closure $action): void
    {
        /** @var list<Media> $retires */
        $retires = $this->em->getConnection()->transactional(function () use ($etablissement, $action): array {
            $this->em->refresh($etablissement, LockMode::PESSIMISTIC_WRITE);

            return $action();
        });
        foreach ($retires as $media) {
            $this->stockage->effacer($media->getFichier(), $media->getMiniature());
        }
    }

    private function relire(Etablissement $etablissement, int $id): Media
    {
        $media = $this->trouver($etablissement, $id);
        $this->em->refresh($media);

        return $media;
    }

    /** Une photo d'un autre établissement est introuvable. */
    private function trouver(Etablissement $etablissement, int $id): Media
    {
        return $this->em->getRepository(Media::class)->findOneBy(['id' => $id, 'etablissement' => $etablissement]) ?? throw new NotFoundHttpException();
    }

    /** @return list<Media> */
    private function de(Etablissement $etablissement): array
    {
        /** @var list<Media> $medias */
        $medias = $this->em->createQuery('SELECT m, c FROM '.Media::class.' m JOIN m.categorieMedia c WHERE m.etablissement = :etablissement ORDER BY c.rang, c.id, m.id')
            ->setParameter('etablissement', $etablissement)->getResult();

        return $medias;
    }

    private function evenement(string $type, Etablissement $etablissement): Evenement
    {
        return new Evenement($type, ['nom' => $etablissement->getNom()], '/etablissements/'.$etablissement->getId(), 'etablissement', $etablissement->getId());
    }
}

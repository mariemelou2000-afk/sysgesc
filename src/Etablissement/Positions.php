<?php

declare(strict_types=1);

namespace App\Etablissement;

use App\Acces\Droits;
use App\Acces\Permission;
use App\Commun\Calendrier;
use App\Commun\Erreur\ErreurMetier;
use App\Commun\Saisie\Controle;
use App\Commun\Saisie\Controles;
use App\Etablissement\Dto\SaisiePosition;
use App\Etablissement\Entity\Etablissement;
use App\Etablissement\Entity\PositionGps;
use App\Notification\Evenement;
use App\Notification\Notifier;
use App\Utilisateur\Entity\Utilisateur;
use App\Utilisateur\Role;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/** Positions GPS proposées, validées ou rejetées (US-036, RG-32 et RG-33). */
final readonly class Positions
{
    /** @param array{latitude: array{float, float}, longitude: array{float, float}} $emprise */
    public function __construct(
        private EntityManagerInterface $em,
        private Controles $controles,
        private Droits $droits,
        private Calendrier $calendrier,
        private Notifier $notifier,
        #[Autowire(param: 'app.gps.emprise')]
        private array $emprise,
    ) {
    }

    /** Le droit de proposer est vérifié par l'appelant ; celui de valider, ici. */
    public function proposer(Etablissement $etablissement, SaisiePosition $saisie, Utilisateur $auteur): void
    {
        // Rien de saisi : la position est facultative.
        if (null === $saisie->latitude && null === $saisie->longitude) {
            return;
        }
        $controle = $this->controles->ouvrir();
        $latitude = $this->lire($controle, 'latitude', $saisie->latitude);
        $longitude = $this->lire($controle, 'longitude', $saisie->longitude);
        $controle->terminer($saisie);
        \assert(null !== $latitude && null !== $longitude);
        if ($saisie->valider && !$this->droits->permet($auteur, Permission::GpsValider, $etablissement)) {
            throw new AccessDeniedException();
        }

        $this->seul($etablissement, function () use ($etablissement, $saisie, $latitude, $longitude, $auteur): void {
            $this->droits->exigerSur($auteur, $saisie->valider ? Permission::GpsValider : Permission::GpsProposer, $etablissement);
            Rubriques::exigerModifiable($etablissement);
            $attente = $this->enAttente($etablissement);
            // Renvoyée sans changement, par exemple au retour sur l'étape : rien de nouveau.
            $inchangee = $saisie->valider || null === $attente
                ? $etablissement->estPlaceEn($latitude, $longitude)
                : $attente->estEn($latitude, $longitude);
            if ($inchangee) {
                return;
            }
            // Valider ce qui attend déjà n'ajoute pas une seconde position.
            if ($saisie->valider && true === $attente?->estEn($latitude, $longitude)) {
                $this->conclure($attente, null, $auteur);

                return;
            }
            $maintenant = $this->calendrier->maintenant();
            $source = Role::Etablissement === $auteur->getRole() ? SourcePosition::Etablissement : SourcePosition::Agent;
            $position = new PositionGps($etablissement, $latitude, $longitude, $source, $auteur, $maintenant);
            if ($saisie->valider) {
                $position->valider($auteur, $maintenant);
            } elseif (null !== $attente) {
                // Une seule attend à la fois ; celle qu'elle remplace reste dans le journal d'audit.
                $this->em->remove($attente);
            }
            $this->em->persist($position);
            $etablissement->marquerModifie($auteur, $maintenant);
            $this->em->flush();
            // Celle qui en remplace une autre n'est pas annoncée : les agents savent déjà qu'une position attend.
            if (!$saisie->valider && null === $attente) {
                $this->notifier->notifierPerimetre($this->evenement('GPS_A_VALIDER', $etablissement), $etablissement, $auteur);
            }
        });
    }

    /** @param string|null $motif rejet s'il est donné, validation sinon */
    public function traiter(Etablissement $etablissement, int $id, ?string $motif, Utilisateur $auteur): void
    {
        $this->seul($etablissement, function () use ($etablissement, $id, $motif, $auteur): void {
            $this->droits->exigerSur($auteur, Permission::GpsValider, $etablissement);
            $position = $this->em->getRepository(PositionGps::class)->findOneBy(['id' => $id, 'etablissement' => $etablissement]) ?? throw new NotFoundHttpException();
            $this->em->refresh($position);
            if (StatutPosition::EnAttente !== $position->getStatut()) {
                throw new ErreurMetier('erreur.conflit', statut: 409);
            }
            $this->conclure($position, Controle::texte($motif), $auteur);
        });
    }

    /** @return list<array<string, mixed>> de la plus récente à la plus ancienne */
    public function lister(Etablissement $etablissement): array
    {
        return array_map(static fn (PositionGps $p): array => [
            'id' => $p->getId(),
            'latitude' => $p->getLatitude(),
            'longitude' => $p->getLongitude(),
            'source' => $p->getSource()->value,
            'statut' => $p->getStatut()->value,
            'proposee_le' => $p->getProposeLe()->format(\DATE_ATOM),
            'motif_rejet' => $p->getMotifRejet(),
        ], $this->em->getRepository(PositionGps::class)->findBy(['etablissement' => $etablissement], ['id' => 'DESC']));
    }

    /**
     * RG-33.
     *
     * @return numeric-string|null six décimales, soit une dizaine de centimètres
     */
    private function lire(Controle $controle, string $champ, ?float $valeur): ?string
    {
        if (null === $valeur) {
            $controle->refuser($champ, 'referentiel.requis');

            return null;
        }
        [$minimum, $maximum] = $this->emprise[$champ];
        if ($valeur < $minimum || $valeur > $maximum) {
            $controle->refuser($champ, 'gps.hors_emprise', ['{{ min }}' => (string) $minimum, '{{ max }}' => (string) $maximum]);

            return null;
        }

        return number_format($valeur, 6, '.', '');
    }

    private function conclure(PositionGps $position, ?string $motif, Utilisateur $auteur): void
    {
        $etablissement = $position->getEtablissement();
        $maintenant = $this->calendrier->maintenant();
        if (null === $motif) {
            $position->valider($auteur, $maintenant);
        } else {
            $position->rejeter($motif, $auteur, $maintenant);
        }
        $etablissement->marquerModifie($auteur, $maintenant);
        $this->em->flush();
        if ($position->getProposePar() !== $auteur) {
            $this->notifier->notifierComptes($this->evenement(null === $motif ? 'GPS_VALIDEE' : 'GPS_REJETEE', $etablissement), $position->getProposePar());
        }
    }

    /** Une seule écriture à la fois sur les positions d'un établissement, relu sous verrou. */
    private function seul(Etablissement $etablissement, \Closure $action): void
    {
        $this->em->wrapInTransaction(function () use ($etablissement, $action): void {
            $this->em->refresh($etablissement, LockMode::PESSIMISTIC_WRITE);
            $action();
        });
    }

    private function enAttente(Etablissement $etablissement): ?PositionGps
    {
        return $this->em->getRepository(PositionGps::class)->findOneBy(['etablissement' => $etablissement, 'statut' => StatutPosition::EnAttente]);
    }

    private function evenement(string $type, Etablissement $etablissement): Evenement
    {
        return new Evenement($type, ['nom' => $etablissement->getNom()], '/etablissements/'.$etablissement->getId(), 'etablissement', $etablissement->getId());
    }
}

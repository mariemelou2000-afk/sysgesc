<?php

declare(strict_types=1);

namespace App\Etablissement;

use App\Acces\Droits;
use App\Acces\Permission;
use App\Audit\ActionAudit;
use App\Audit\Journal;
use App\Commun\Calendrier;
use App\Commun\Erreur\ErreurMetier;
use App\Commun\Saisie\Controles;
use App\Etablissement\Entity\Acte;
use App\Etablissement\Entity\Etablissement;
use App\Etablissement\Entity\PieceJointe;
use App\Extension\PassagesPolyvalents;
use App\Fichier\FichierDepose;
use App\Fichier\Stockage;
use App\Referentiel\Entity\TypePiece;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Pièces d'un établissement (US-037). Le droit est vérifié par le contrôleur. */
final readonly class PiecesJointes
{
    public function __construct(
        private EntityManagerInterface $em,
        private Controles $controles,
        private Stockage $stockage,
        private Calendrier $calendrier,
        private Journal $journal,
        private Liens $liens,
        private DonneesValidees $donneesValidees,
        private Droits $droits,
    ) {
    }

    public function ajouter(Etablissement $etablissement, ?int $type, ?UploadedFile $recu, Utilisateur $auteur): PieceJointe
    {
        $controle = $this->controles->ouvrir();
        $typePiece = $controle->choisir(TypePiece::class, $type, 'type_piece', requis: true);
        if (TypePiece::ATTESTATION_SIGNEE === $typePiece?->getCode()) {
            $controle->refuser('type_piece', 'referentiel.valeur_inconnue');
        }
        $controle->terminer($type);
        if (null === $typePiece) {
            throw new \LogicException('Type de pièce absent après contrôle.');
        }

        return $this->enregistrer($etablissement, $typePiece, $recu, $auteur, function (FichierDepose $depose) use ($etablissement, $typePiece, $auteur): PieceJointe {
            $piece = new PieceJointe($etablissement, $typePiece, $depose, $auteur, $this->calendrier->maintenant());
            $this->em->persist($piece);

            return $piece;
        });
    }

    public function remplacer(PieceJointe $piece, ?UploadedFile $recu, Utilisateur $auteur): void
    {
        if (TypePiece::ATTESTATION_SIGNEE === $piece->getTypePiece()->getCode()) {
            throw new NotFoundHttpException();
        }
        $this->enregistrer($piece->getEtablissement(), $piece->getTypePiece(), $recu, $auteur, function (FichierDepose $depose) use ($piece, $auteur): PieceJointe {
            // Elle justifie ce qui a été appliqué.
            if ($this->em->getRepository(Acte::class)->count(['pieceJointe' => $piece, 'applique' => true]) > 0) {
                throw new ErreurMetier('extension.piece_definitive', statut: 409);
            }
            if (array_any($this->em->getRepository(Acte::class)->findBy(['pieceJointe' => $piece]), PassagesPolyvalents::estPassage(...))) {
                throw new ErreurMetier('extension.piece_destp', statut: 409);
            }
            $piece->remplacer($depose, $auteur, $this->calendrier->maintenant());

            return $piece;
        });
    }

    /** Une pièce d'un autre établissement est introuvable. */
    public function trouver(Etablissement $etablissement, int $id): PieceJointe
    {
        return $this->em->getRepository(PieceJointe::class)->findOneBy(['id' => $id, 'etablissement' => $etablissement]) ?? throw new NotFoundHttpException();
    }

    public function telecharger(PieceJointe $piece): Response
    {
        $reponse = $this->stockage->servir($piece->getFichier(), $piece->getNomOriginal(), $piece->getMime());
        $this->journal->noter(ActionAudit::Telechargement, 'piece_jointe', (string) $piece->getId(), [
            'etablissement' => $piece->getEtablissement()->getId(), 'empreinte' => $piece->getEmpreinte(),
        ]);

        return $reponse;
    }

    /** @return list<array<string, mixed>> dans l'ordre de la liste des types, puis d'ajout */
    public function lister(Etablissement $etablissement): array
    {
        /** @var list<PieceJointe> $pieces */
        $pieces = $this->em->createQuery('SELECT p, t FROM '.PieceJointe::class.' p JOIN p.typePiece t WHERE p.etablissement = :fiche ORDER BY t.rang, t.id, p.id')
            ->setParameter('fiche', $etablissement)->getResult();

        return array_map($this->presenter(...), $pieces);
    }

    /** @return array<string, mixed> */
    public function presenter(PieceJointe $piece): array
    {
        return [
            'id' => $piece->getId(),
            'type' => $this->liens->lien($piece->getTypePiece()),
            'nom' => $piece->getNomOriginal(),
            'taille' => $piece->getTaille(),
            'mime' => $piece->getMime(),
            'ajoutee_le' => $piece->getCreeLe()->format(\DATE_ATOM),
        ];
    }

    /** @param \Closure(FichierDepose): PieceJointe $ecrire */
    private function enregistrer(Etablissement $etablissement, TypePiece $type, ?UploadedFile $recu, Utilisateur $auteur, \Closure $ecrire): PieceJointe
    {
        $depose = $this->stockage->deposer($recu, 'pieces/'.$etablissement->getId());
        try {
            $piece = $this->em->getConnection()->transactional(function () use ($etablissement, $type, $auteur, $ecrire, $depose): PieceJointe {
                $this->em->refresh($etablissement, LockMode::PESSIMISTIC_WRITE);
                $this->droits->exigerSur($auteur, Permission::ActeSaisir, $etablissement);
                Rubriques::exigerModifiable($etablissement);
                if (\in_array($type->getCode(), TypePiece::ARRETES_VALIDES, true)) {
                    $this->donneesValidees->exiger($etablissement, $auteur);
                }
                $piece = $ecrire($depose);
                $this->em->flush();

                return $piece;
            });
        } catch (\Throwable $erreur) {
            $this->stockage->abandonner($depose);
            throw $erreur;
        }

        return $piece;
    }
}

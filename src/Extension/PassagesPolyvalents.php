<?php

declare(strict_types=1);

namespace App\Extension;

use App\Acces\Droits;
use App\Acces\Permission;
use App\Attestation\Attestations;
use App\Audit\ActionAudit;
use App\Audit\Journal;
use App\Commun\Calendrier;
use App\Commun\Erreur\ErreurMetier;
use App\Commun\Langue\Libelleur;
use App\Commun\Saisie\Controle;
use App\Commun\Saisie\Controles;
use App\CompteEtablissement\Rapprochement;
use App\Etablissement\ClassesOuvertes;
use App\Etablissement\Entity\Acte;
use App\Etablissement\Entity\Etablissement;
use App\Etablissement\Entity\PieceJointe;
use App\Etablissement\Liens;
use App\Etablissement\PiecesJointes;
use App\Etablissement\RegleClasses;
use App\Etablissement\Rubriques;
use App\Extension\Dto\SaisiePassage;
use App\Extension\Entity\TransfertDirection;
use App\Fichier\Stockage;
use App\Referentiel\EffetExtension;
use App\Referentiel\Entity\Direction;
use App\Referentiel\Entity\NatureTechnique;
use App\Referentiel\Entity\TypeActe;
use App\Referentiel\Entity\TypeEnseignement;
use App\Referentiel\Entity\TypeExtension;
use App\Referentiel\Entity\TypePiece;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Passage d'un établissement général au polyvalent, saisi puis appliqué par la DESTP (US-071, RG-45).
 * Exception B (docs/03 §4) : de l'établissement, on ne montre ici que les champs minimaux, sans identifiant.
 */
final readonly class PassagesPolyvalents
{
    public function __construct(
        private EntityManagerInterface $em,
        private Droits $droits,
        private Controles $controles,
        private ValidatorInterface $validateur,
        private Calendrier $calendrier,
        private Stockage $stockage,
        private PiecesJointes $pieces,
        private ClassesOuvertes $classes,
        private Applications $applications,
        private Avis $avis,
        private Journal $journal,
        private Liens $liens,
        private Libelleur $libelleur,
        private PresentationMinimale $presentation,
        private RechercheCiblee $recherche,
        private TranslatorInterface $traducteur,
    ) {
    }

    /** @return array<string, mixed> extensions en attente que ce compte peut suivre, et de quoi en saisir une */
    public function lister(Utilisateur $compte): array
    {
        $this->droits->exiger($compte, Permission::ExtensionTechniqueInitier);
        /** @var list<Acte> $actes */
        $actes = $this->em->createQuery('SELECT a, e, x FROM '.Acte::class.' a JOIN a.etablissement e JOIN a.typeExtension x WHERE a.applique = FALSE AND x.effet = :effet ORDER BY a.dateActe, a.id')
            ->setParameter('effet', EffetExtension::PassagePolyvalent)->getResult();

        return [
            'directions' => $this->directions(),
            'natures' => array_map(fn (NatureTechnique $n): array => $this->liens->lien($n), $this->em->getRepository(NatureTechnique::class)->findBy(['actif' => true], ['rang' => 'ASC', 'id' => 'ASC'])),
            'extensions' => array_values(array_map(
                fn (Acte $a): array => $this->presenter($a, $compte),
                array_filter($actes, fn (Acte $a): bool => $this->droits->permet($compte, Permission::ExtensionTechniqueInitier, $a->getEtablissement())),
            )),
        ];
    }

    /** @return array<string, mixed> */
    public function presenter(Acte $acte, Utilisateur $compte): array
    {
        $piece = $acte->getPieceJointe();

        return [
            'id' => $acte->getId(),
            'etablissement' => $this->presentation->presenter($acte->getEtablissement()),
            'directions' => $this->directions(),
            'reference' => $acte->getReference(),
            'date' => $acte->getDateActe()->format('Y-m-d'),
            'objet' => $acte->getObjet(),
            'natures' => array_map(fn (NatureTechnique $n): array => $this->liens->lien($n), $acte->getNatures()),
            'piece' => null === $piece ? null : ['nom' => $piece->getNomOriginal(), 'taille' => $piece->getTaille()],
            // Vide : le compte ne peut pas appliquer.
            'obstacles' => $this->droits->peutAppliquerExtensionTechnique($compte, $acte->getEtablissement())
                ? array_map(fn (string $cle): string => $this->traducteur->trans($cle), $this->obstacles($acte, $compte))
                : null,
        ];
    }

    /** Appliquée, retirée ou hors du secteur du compte : introuvable. */
    public function trouver(int $id, Utilisateur $compte): Acte
    {
        $this->droits->exiger($compte, Permission::ExtensionTechniqueInitier);
        $acte = $this->em->find(Acte::class, $id);
        if (null === $acte || $acte->estApplique() || !self::estPassage($acte) || !$this->droits->permet($compte, Permission::ExtensionTechniqueInitier, $acte->getEtablissement())) {
            throw new NotFoundHttpException();
        }

        return $acte;
    }

    public function telecharger(Acte $acte): Response
    {
        return $this->pieces->telecharger($acte->getPieceJointe() ?? throw new NotFoundHttpException());
    }

    public function saisir(SaisiePassage $saisie, Utilisateur $auteur): Acte
    {
        $this->droits->exiger($auteur, Permission::ExtensionTechniqueInitier);
        $this->valider($saisie);
        $matricule = Rapprochement::matricule($saisie->matricule);
        // Avant de chercher l'établissement : un champ oublié n'apprend rien, et ne coûte pas une recherche.
        $controle = $this->controles->ouvrir();
        if ('' === $matricule) {
            $controle->refuser('matricule', 'referentiel.requis');
        }
        if (null === $saisie->fichier) {
            $controle->refuser('fichier', 'fichier.requis');
        }
        $this->lire($controle, $saisie, null);
        $controle->terminer($saisie);

        try {
            return $this->creer($matricule, $saisie, $auteur);
        } catch (\Throwable $refus) {
            // Un essai refusé renseigne sur ce matricule : il compte comme une recherche, sinon la limite se contournerait.
            $this->recherche->compter($auteur);
            throw $refus;
        }
    }

    private function creer(string $matricule, SaisiePassage $saisie, Utilisateur $auteur): Acte
    {
        $e = $this->recherche->parMatricule($matricule, $auteur);
        if (null === $e) {
            // Le même refus dans tous les cas : il n'apprend rien d'un établissement hors de l'exception B.
            $controle = $this->controles->ouvrir();
            $controle->refuser('matricule', 'extension.etablissement_inconnu');
            $controle->terminer($saisie);
        }
        \assert(null !== $e);

        return $this->ecrire($e, $saisie, $auteur, function () use ($e, $auteur): null {
            // L'état a pu changer avant le verrou.
            if (!$this->recherche->estEligible($e, $auteur)) {
                throw new ErreurMetier('erreur.conflit', statut: 409);
            }
            if ($this->enAttente($e)) {
                throw new ErreurMetier('extension.passage_en_attente', statut: 409);
            }

            return null;
        });
    }

    public function modifier(Acte $acte, SaisiePassage $saisie, Utilisateur $auteur): Acte
    {
        $this->valider($saisie);

        return $this->ecrire($acte->getEtablissement(), $saisie, $auteur, fn (): Acte => $this->relire($acte, $auteur));
    }

    /** Erreur de saisie : l'extension disparaît, le journal en garde le contenu et le motif. */
    public function retirer(Acte $acte, string $motif, Utilisateur $auteur): void
    {
        $this->em->getConnection()->transactional(function () use ($acte, $motif, $auteur): void {
            $e = $acte->getEtablissement();
            $this->em->refresh($e, LockMode::PESSIMISTIC_WRITE);
            $acte = $this->relire($acte, $auteur);
            $this->journal->noter(ActionAudit::Suppression, 'acte', (string) $acte->getId(), ['etablissement' => $e->getId(), 'motif' => $motif]);
            $piece = $acte->getPieceJointe();
            $partagee = null !== $piece && $this->estPartagee($piece);
            $this->em->remove($acte);
            // Le fichier reste dans le stockage, comme pour une pièce remplacée.
            if (null !== $piece && !$partagee) {
                $this->em->remove($piece);
            }
            $this->em->flush();
            $this->avis->passageRetire($e, $auteur);
        });
    }

    /** L'établissement devient polyvalent et passe à la DESTP ; son matricule ne change pas (RG-10, RG-45). */
    public function appliquer(Acte $acte, Utilisateur $auteur): Etablissement
    {
        if (!$this->droits->peutAppliquerExtensionTechnique($auteur, $acte->getEtablissement())) {
            throw new AccessDeniedException();
        }

        return $this->em->getConnection()->transactional(function () use ($acte, $auteur): Etablissement {
            $e = $acte->getEtablissement();
            $this->em->refresh($e, LockMode::PESSIMISTIC_WRITE);
            $acte = $this->relire($acte, $auteur);
            Rubriques::exigerModifiable($e);
            foreach ($this->obstacles($acte, $auteur) as $obstacle) {
                throw new ErreurMetier($obstacle, statut: 409);
            }
            // Avant le transfert : ensuite, la direction d'origine n'est plus celle qui gère.
            $this->avis->passageApplique($e, $auteur);

            $avant = EtatEtablissement::figer($e);
            $origine = $e->getDirectionCourante();
            $e->passerAuPolyvalent($this->polyvalent(), ...$acte->getNatures());
            $maintenant = $this->calendrier->maintenant();
            $acte->appliquer($auteur, $maintenant, $avant, EtatEtablissement::figer($e));
            $this->em->persist(new TransfertDirection($e, $origine, $e->getDirectionCourante(), $acte, $acte->getSaisiPar() ?? $auteur, $maintenant));
            $e->marquerModifie($auteur, $maintenant);
            $this->em->flush();
            $this->avis->appliquee($acte, $auteur);

            return $e;
        });
    }

    /** @param \Closure(): ?Acte $verifier fiche verrouillée ; rend l'acte à modifier, ou rien pour un nouveau */
    private function ecrire(Etablissement $e, SaisiePassage $saisie, Utilisateur $auteur, \Closure $verifier): Acte
    {
        $depose = null;
        try {
            return $this->em->getConnection()->transactional(function () use ($e, $saisie, $auteur, $verifier, &$depose): Acte {
                $this->em->refresh($e, LockMode::PESSIMISTIC_WRITE);
                $acte = $verifier();
                Rubriques::exigerModifiable($e);

                $controle = $this->controles->ouvrir();
                [$reference, $date, $natures] = $this->lire($controle, $saisie, $acte);
                $controle->terminer($saisie);
                \assert(null !== $reference && null !== $date);

                $objet = Controle::texte($saisie->objet);
                $piece = $acte?->getPieceJointe();
                $avant = [$acte?->contenu(), $piece?->getEmpreinte()];
                if (null !== $piece && null !== $saisie->fichier && $this->estPartagee($piece)) {
                    $piece = null; // Un autre acte la cite, peut-être déjà appliqué : elle lui reste, le nouveau fichier fait une autre pièce.
                }
                if (null === $piece || null !== $saisie->fichier) {
                    $depose = $this->stockage->deposer($saisie->fichier, 'pieces/'.$e->getId());
                    $maintenant = $this->calendrier->maintenant();
                    if (null === $piece) {
                        $this->em->persist($piece = new PieceJointe($e, $this->typePiece(), $depose, $auteur, $maintenant));
                    } else {
                        $piece->remplacer($depose, $auteur, $maintenant);
                    }
                }
                $nouveau = null === $acte;
                if (null === $acte) {
                    $acte = new Acte($e, $this->typeActe(), $this->typeExtension(), $this->polyvalent()->direction, $reference, $date, $objet, $piece);
                } else {
                    $acte->modifier($acte->getTypeExtension(), $reference, $date, $objet, $piece);
                }
                $acte->cibler(null, null, $natures);
                if ($nouveau || $avant !== [$acte->contenu(), $piece->getEmpreinte()]) {
                    $acte->saisir($auteur);
                    $this->em->persist($acte);
                    $this->em->flush();
                    $this->avis->passageAAppliquer($acte, $auteur, $nouveau);
                }

                return $acte;
            });
        } catch (\Throwable $erreur) {
            if (null !== $depose) {
                $this->stockage->abandonner($depose);
            }
            throw $erreur;
        }
    }

    /** @return array{string|null, \DateTimeImmutable|null, list<NatureTechnique>} */
    private function lire(Controle $controle, SaisiePassage $saisie, ?Acte $acte): array
    {
        $reference = Controle::texte($saisie->reference);
        if (null === $reference) {
            $controle->refuser('reference', 'referentiel.requis');
        }
        $date = $controle->datePassee($saisie->date, 'date');
        $natures = array_values(array_filter(array_map(
            static fn (int $id): ?NatureTechnique => $controle->choisir(NatureTechnique::class, $id, 'natures', $acte?->getNatures()), $saisie->natures,
        )));
        if ([] === $saisie->natures) {
            $controle->refuser('natures', 'etablissement.natures_requises');
        }

        return [$reference, $date, $natures];
    }

    private function estPartagee(PieceJointe $piece): bool
    {
        return $this->em->getRepository(Acte::class)->count(['pieceJointe' => $piece]) > 1;
    }

    /** Fiche verrouillée : une autre personne a pu appliquer ou retirer l'extension entre-temps. */
    private function relire(Acte $acte, Utilisateur $auteur): Acte
    {
        $relu = $this->em->createQuery('SELECT a FROM '.Acte::class.' a WHERE a.id = :id')->setParameter('id', $acte->getId())
            ->setHint(Query::HINT_REFRESH, true)->getOneOrNullResult();
        if (!$relu instanceof Acte || $relu->estApplique()) {
            throw new ErreurMetier($relu instanceof Acte ? 'extension.deja_appliquee' : 'extension.retiree', statut: 409);
        }
        if (!$this->droits->permet($auteur, Permission::ExtensionTechniqueInitier, $relu->getEtablissement())) {
            throw new NotFoundHttpException();
        }

        return $relu;
    }

    /** @return list<string> */
    private function obstacles(Acte $acte, Utilisateur $compte): array
    {
        $e = $acte->getEtablissement();
        $obstacles = Applications::manques($acte);
        if (!Attestations::estImmatricule($e)) {
            array_unshift($obstacles, 'extension.non_immatricule');
        }
        if (!$this->classes->resterontAdmises($e, new RegleClasses($this->polyvalent(), $e->sousSysteme, [...$e->getNatures(), ...$acte->getNatures()]))) {
            $obstacles[] = 'extension.classes';
        }
        if ($this->applications->memePersonne($acte, $compte)) {
            $obstacles[] = 'extension.meme_personne';
        }

        return $obstacles;
    }

    private function enAttente(Etablissement $e): bool
    {
        return array_any($this->em->getRepository(Acte::class)->findBy(['etablissement' => $e, 'applique' => false]), self::estPassage(...));
    }

    public static function estPassage(Acte $acte): bool
    {
        return EffetExtension::PassagePolyvalent === $acte->getTypeExtension()?->effet;
    }

    private function valider(SaisiePassage $saisie): void
    {
        $refus = $this->validateur->validate($saisie);
        if (\count($refus) > 0) {
            throw new ValidationFailedException($saisie, $refus);
        }
    }

    /** @return array{origine: string, destination: string} libellés de la liste des directions, pour les textes de l'écran */
    private function directions(): array
    {
        $origine = $this->em->getRepository(Direction::class)->findOneBy(['code' => Direction::DESG]) ?? throw new \LogicException('Direction absente : '.Direction::DESG);

        return ['origine' => $this->libelleur->libelle($origine), 'destination' => $this->libelleur->libelle($this->polyvalent()->direction)];
    }

    private function polyvalent(): TypeEnseignement
    {
        return $this->em->getRepository(TypeEnseignement::class)->findOneBy(['code' => TypeEnseignement::POLYVALENT]) ?? throw new \LogicException('Type polyvalent absent.');
    }

    private function typeActe(): TypeActe
    {
        return $this->em->getRepository(TypeActe::class)->findOneBy(['code' => Acte::EXTENSION]) ?? throw new \LogicException("Type d'acte absent.");
    }

    private function typePiece(): TypePiece
    {
        return $this->em->getRepository(TypePiece::class)->findOneBy(['code' => TypePiece::ARRETE_EXTENSION]) ?? throw new \LogicException('Type de pièce absent.');
    }

    /** Le super-administrateur peut l'avoir désactivé : plus aucun passage ne se saisit alors. */
    private function typeExtension(): TypeExtension
    {
        return $this->em->getRepository(TypeExtension::class)->findOneBy(['effet' => EffetExtension::PassagePolyvalent, 'actif' => true], ['rang' => 'ASC', 'id' => 'ASC'])
            ?? throw new ErreurMetier('extension.passage_desactive', statut: 409);
    }
}

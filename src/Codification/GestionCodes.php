<?php

declare(strict_types=1);

namespace App\Codification;

use App\Codification\Dto\ChangementCode;
use App\Codification\Entity\CodificationVersion;
use App\Codification\Entity\RegleCodeType;
use App\Commun\Erreur\ErreurMetier;
use App\Commun\Langue\Libelleur;
use App\Referentiel\Catalogue\Catalogue;
use App\Referentiel\Catalogue\Champ;
use App\Referentiel\Chargement\ChargeurReferentiels;
use App\Referentiel\Entity\Ordre;
use App\Referentiel\Entity\Referentiel;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Codes du matricule et leurs versions (US-013, docs/06 §4 bis). */
final readonly class GestionCodes
{
    /** Les règles de code du type ne sont pas une liste au gabarit R. */
    public const string REGLES = 'regle_code_type';
    private const int DERNIERES_VERSIONS = 50;

    public function __construct(
        private EntityManagerInterface $em,
        private Catalogue $catalogue,
        private ValidateurCode $validateur,
        private Versions $versions,
        private CompteurEtablissements $compteur,
        private CoherenceGeographique $coherence,
        private ReglesCodeType $regles,
        private Libelleur $libelleur,
        private TranslatorInterface $traducteur,
    ) {
    }

    /** @return array<string, mixed> listes portant un code et dernières versions */
    public function apercu(): array
    {
        $listes = [];
        foreach ($this->catalogue->toutes() as $liste) {
            if (isset($liste->champs[Champ::CODE_MATRICULE])) {
                $listes[] = [
                    'nom' => $liste->nom,
                    'libelle' => $this->traducteur->trans("referentiel.liste.$liste->nom"),
                    'nombre' => $this->em->getRepository($liste->classe)->count(),
                    'sans_code' => $this->nombreSansCode($liste->classe),
                ];
            }
        }

        $versions = $this->em->getRepository(CodificationVersion::class)->findBy([], ['numero' => 'DESC'], self::DERNIERES_VERSIONS);

        return [
            'listes' => $listes,
            'versions' => array_map(fn (CodificationVersion $v): array => [
                'numero' => $v->getNumero(),
                'commentaire' => $this->presenter($v->getCommentaire()),
                'auteur' => $v->getCreePar()?->getEmail(),
                'cree_le' => $v->getCreeLe()->format(\DATE_ATOM),
            ], $versions),
        ];
    }

    public function trouver(string $liste, int $id): Referentiel|RegleCodeType
    {
        if (self::REGLES === $liste) {
            return $this->em->find(RegleCodeType::class, $id) ?? throw new NotFoundHttpException();
        }
        $definition = $this->catalogue->liste($liste);
        if (!isset($definition->champs[Champ::CODE_MATRICULE])) {
            throw new NotFoundHttpException();
        }

        return $this->em->find($definition->classe, $id) ?? throw new NotFoundHttpException();
    }

    /** @return array<string, mixed> */
    public function decrire(Referentiel|RegleCodeType $element): array
    {
        [$minimum, $maximum] = $this->longueurs($element);

        return [
            'id' => $element->getId(),
            'libelle' => $element instanceof RegleCodeType ? $this->regles->libelle($element) : $this->libelleur->libelle($element),
            'code_matricule' => $this->code($element),
            'longueur_minimale' => $minimum,
            'longueur_maximale' => $maximum,
            'etablissements' => $this->compteur->compter($element),
            'avertissements' => $this->coherence->avertissements($element),
            'version' => $this->versions->courante(),
        ];
    }

    public function changer(Referentiel|RegleCodeType $element, ChangementCode $changement): void
    {
        try {
            $this->em->wrapInTransaction(function () use ($element, $changement): void {
                // Un autre administrateur a pu changer ce code depuis la lecture : le journal doit
                // recevoir la vraie ancienne valeur, et l'unicité se contrôler sur l'état actuel.
                $this->versions->verrouiller();
                $this->em->refresh($element);
                $this->ecrire($element, $changement);
            });
        } catch (UniqueConstraintViolationException) {
            // Même code donné ailleurs, par un ajout dans la liste.
            throw new ErreurMetier('erreur.conflit', statut: 409);
        }
    }

    private function ecrire(Referentiel|RegleCodeType $element, ChangementCode $changement): void
    {
        $nouveau = trim($changement->codeMatricule);
        $ancien = $this->code($element);
        $meta = $this->em->getClassMetadata($element::class);
        [$minimum, $maximum] = $this->longueurs($element);
        /** @var class-string<Referentiel|RegleCodeType> $classe */
        $classe = $meta->getName();
        $refus = $nouveau === $ancien ? 'code_matricule.inchange' : $this->validateur->refus(
            $classe,
            $nouveau,
            $minimum,
            $maximum,
            $element->getId(),
            $element instanceof Ordre ? $element->secteur : null,
        );
        if (null !== $refus) {
            $message = $this->traducteur->trans($refus, ['{{ limit }}' => (string) $maximum], 'validators');
            throw new ValidationFailedException($changement, new ConstraintViolationList([new ConstraintViolation($message, $refus, [], null, 'codeMatricule', $nouveau)]));
        }

        $meta->setFieldValue($element, 'codeMatricule', $nouveau);
        $code = $element instanceof RegleCodeType ? ReglesCodeType::cle($element) : $element->getCode();
        $resume = \sprintf('%s %s : %s → %s', $meta->getTableName(), $code, $ancien ?? '∅', $nouveau);
        $this->versions->creer(rtrim($resume."\n".trim((string) $changement->commentaire)));
    }

    /**
     * La première ligne est écrite par la plateforme et commence par le nom technique de la liste
     * ou de la commande : il est remplacé par son libellé. La suite est le motif saisi (RG-95).
     */
    private function presenter(?string $commentaire): ?string
    {
        if (null === $commentaire || 1 !== preg_match('/^[a-z_:]+(?=\s|$)/', $commentaire, $trouve)) {
            return $commentaire;
        }
        $cle = match ($trouve[0]) {
            self::REGLES => 'codification.historique.regle',
            ChargeurReferentiels::COMMENTAIRE_VERSION => 'codification.historique.chargement',
            default => 'referentiel.liste.'.$trouve[0],
        };
        $libelle = $this->traducteur->trans($cle);

        return $libelle === $cle ? $commentaire : $libelle.substr($commentaire, \strlen($trouve[0]));
    }

    private function code(Referentiel|RegleCodeType $element): ?string
    {
        $code = $this->em->getClassMetadata($element::class)->getFieldValue($element, 'codeMatricule');

        return \is_string($code) ? $code : null;
    }

    /** @return array{int, int} */
    private function longueurs(Referentiel|RegleCodeType $element): array
    {
        $longueur = $this->em->getClassMetadata($element::class)->getFieldMapping('codeMatricule')->length ?? 0;

        return [$element instanceof RegleCodeType ? 1 : $longueur, $longueur];
    }

    /** @param class-string<Referentiel> $classe */
    private function nombreSansCode(string $classe): int
    {
        return (int) $this->em->createQuery("SELECT COUNT(e) FROM $classe e WHERE e.codeMatricule IS NULL")->getSingleScalarResult();
    }
}

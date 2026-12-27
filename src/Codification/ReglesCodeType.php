<?php

declare(strict_types=1);

namespace App\Codification;

use App\Codification\Dto\NouvelleRegle;
use App\Codification\Entity\RegleCodeType;
use App\Commun\Erreur\ErreurMetier;
use App\Commun\Langue\Libelleur;
use App\Referentiel\Entity\NatureTechnique;
use App\Referentiel\Entity\TypeEnseignement;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Règles donnant le code du type d'enseignement selon les natures (US-015, docs/06 §3). */
final readonly class ReglesCodeType
{
    /** Le nombre de combinaisons double à chaque nature ajoutée : l'écran n'en montre qu'une partie. */
    public const int COMBINAISONS_AFFICHEES = 50;
    private const int LONGUEUR_CODE = 2;
    private const int LONGUEUR_SIGNATURE = 255;

    public function __construct(
        private EntityManagerInterface $em,
        private ValidateurCode $validateur,
        private Versions $versions,
        private Libelleur $libelleur,
        private TranslatorInterface $traducteur,
    ) {
    }

    /**
     * Règle applicable : la combinaison exacte, sinon la règle générale du type.
     *
     * @param iterable<NatureTechnique> $natures dans n'importe quel ordre
     */
    public function trouver(TypeEnseignement $type, iterable $natures): ?RegleCodeType
    {
        $regles = $this->em->getRepository(RegleCodeType::class);

        return $regles->findOneBy(['typeEnseignement' => $type, 'signatureNatures' => self::signature($natures)])
            ?? $regles->findOneBy(['typeEnseignement' => $type, 'signatureNatures' => '']);
    }

    /** @return array<string, mixed> règles, combinaisons sans règle et choix du formulaire d'ajout */
    public function decrire(): array
    {
        $types = $this->em->getRepository(TypeEnseignement::class)->findBy(['actif' => true], ['rang' => 'ASC', 'id' => 'ASC']);
        $natures = $this->em->getRepository(NatureTechnique::class)->findBy(['actif' => true], ['rang' => 'ASC', 'id' => 'ASC']);
        $regles = $this->em->getRepository(RegleCodeType::class)->findBy([], ['typeEnseignement' => 'ASC', 'id' => 'ASC']);

        return [
            'regles' => array_map(fn (RegleCodeType $regle): array => [
                'id' => $regle->getId(),
                'libelle' => $this->libelle($regle),
                'code_matricule' => $regle->codeMatricule,
            ], $regles),
            'sans_regle' => $this->sansRegle($types, $natures, $regles),
            'types' => array_map(fn (TypeEnseignement $type): array => [
                'id' => $type->getId(),
                'libelle' => $this->libelleur->libelle($type),
                'necessite_natures' => $type->necessiteNatures,
            ], $types),
            'natures' => array_map(fn (NatureTechnique $nature): array => [
                'id' => $nature->getId(),
                'libelle' => $this->libelleur->libelle($nature),
            ], $natures),
        ];
    }

    public function libelle(RegleCodeType $regle): string
    {
        $type = $regle->getTypeEnseignement();
        if ('' === $regle->getSignatureNatures()) {
            return $type->necessiteNatures
                ? $this->traducteur->trans('codification.regle.generale', ['%type%' => $this->libelleur->libelle($type)])
                : $this->libelleur->libelle($type);
        }

        $codes = explode('+', $regle->getSignatureNatures());
        $libelles = array_combine($codes, $codes);
        foreach ($this->em->getRepository(NatureTechnique::class)->findBy(['code' => $codes]) as $nature) {
            $libelles[$nature->getCode()] = $this->libelleur->libelle($nature);
        }

        return $this->combinaison($type, $libelles);
    }

    public function ajouter(NouvelleRegle $saisie): RegleCodeType
    {
        $type = $this->em->getRepository(TypeEnseignement::class)->findOneBy(['id' => $saisie->typeEnseignement, 'actif' => true]);
        $ids = array_values(array_unique($saisie->natures, \SORT_REGULAR));
        $natures = $this->em->getRepository(NatureTechnique::class)->findBy(['id' => array_filter($ids, is_int(...)), 'actif' => true]);
        $signature = self::signature($natures);
        $code = trim($saisie->codeMatricule);

        $refus = new ConstraintViolationList();
        if (null === $type) {
            $this->refuser($refus, 'typeEnseignement', 'referentiel.valeur_inconnue');
        } elseif (\count($natures) !== \count($ids)) {
            $this->refuser($refus, 'natures', 'referentiel.valeur_inconnue');
        } elseif (!$type->necessiteNatures && [] !== $natures) {
            $this->refuser($refus, 'natures', 'regle_code_type.sans_natures');
        } elseif ($type->necessiteNatures && $saisie->generale === ([] !== $natures)) {
            $this->refuser($refus, 'natures', 'regle_code_type.natures_requises');
        } elseif (\strlen($signature) > self::LONGUEUR_SIGNATURE) {
            $this->refuser($refus, 'natures', 'referentiel.trop_long', self::LONGUEUR_SIGNATURE);
        } elseif (null !== $this->em->getRepository(RegleCodeType::class)->findOneBy(['typeEnseignement' => $type, 'signatureNatures' => $signature])) {
            $this->refuser($refus, $type->necessiteNatures ? 'natures' : 'typeEnseignement', 'regle_code_type.existe');
        }
        $refusCode = $this->validateur->refus(RegleCodeType::class, $code, 1, self::LONGUEUR_CODE);
        if (null !== $refusCode) {
            $this->refuser($refus, 'codeMatricule', $refusCode, self::LONGUEUR_CODE);
        }
        if (null === $type || \count($refus) > 0) {
            throw new ValidationFailedException($saisie, $refus);
        }

        $regle = new RegleCodeType($type, $signature, $code);
        try {
            $this->em->wrapInTransaction(function () use ($regle, $saisie): void {
                $this->versions->verrouiller();
                $this->em->persist($regle);
                $resume = \sprintf('regle_code_type %s : ∅ → %s', self::cle($regle), $regle->codeMatricule);
                $this->versions->creer(rtrim($resume."\n".trim((string) $saisie->commentaire)));
            });
        } catch (UniqueConstraintViolationException) {
            // Contrôlé avant l'écriture : un autre administrateur vient d'ajouter la règle ou de prendre le code.
            throw new ErreurMetier('erreur.conflit', statut: 409);
        }

        return $regle;
    }

    /** Désigne une règle dans l'historique des versions. */
    public static function cle(RegleCodeType $regle): string
    {
        return rtrim($regle->getTypeEnseignement()->getCode().' '.$regle->getSignatureNatures());
    }

    /** @param iterable<NatureTechnique> $natures */
    private static function signature(iterable $natures): string
    {
        $codes = [];
        foreach ($natures as $nature) {
            $codes[] = $nature->getCode();
        }
        sort($codes, \SORT_STRING);

        return implode('+', $codes);
    }

    /**
     * Seuls les types et natures actifs comptent : les autres ne sont plus proposés aux agents.
     *
     * @param list<TypeEnseignement> $types
     * @param list<NatureTechnique>  $natures
     * @param list<RegleCodeType>    $regles
     *
     * @return array{total: int, combinaisons: list<array<string, mixed>>}
     */
    private function sansRegle(array $types, array $natures, array $regles): array
    {
        $codesActifs = array_map(static fn (NatureTechnique $nature): string => $nature->getCode(), $natures);
        $total = 0;
        $combinaisons = [];
        foreach ($types as $type) {
            $signatures = [];
            foreach ($regles as $regle) {
                if ($regle->getTypeEnseignement() === $type) {
                    $signatures[$regle->getSignatureNatures()] = true;
                }
            }
            if (isset($signatures[''])) {
                continue; // La règle générale couvre tout le reste.
            }
            if (!$type->necessiteNatures) {
                ++$total;
                $combinaisons[] = $this->decrireCombinaison($type, []);
                continue;
            }

            $couvertes = array_filter(
                array_keys($signatures),
                static fn (string $signature): bool => [] === array_diff(explode('+', $signature), $codesActifs),
            );
            $total += 2 ** \count($natures) - 1 - \count($couvertes);
            foreach (self::sousEnsembles($natures) as $choix) {
                if (\count($combinaisons) >= self::COMBINAISONS_AFFICHEES) {
                    break;
                }
                if (!isset($signatures[self::signature($choix)])) {
                    $combinaisons[] = $this->decrireCombinaison($type, $choix);
                }
            }
        }

        return ['total' => $total, 'combinaisons' => $combinaisons];
    }

    /**
     * Sous-ensembles non vides, des plus petits aux plus grands, produits à la demande.
     *
     * @param list<NatureTechnique> $natures
     *
     * @return iterable<list<NatureTechnique>>
     */
    private static function sousEnsembles(array $natures): iterable
    {
        for ($taille = 1; $taille <= \count($natures); ++$taille) {
            yield from self::choisir($natures, $taille);
        }
    }

    /**
     * @param list<NatureTechnique> $natures
     *
     * @return iterable<list<NatureTechnique>>
     */
    private static function choisir(array $natures, int $taille): iterable
    {
        if (0 === $taille) {
            yield [];

            return;
        }
        foreach ($natures as $rang => $nature) {
            foreach (self::choisir(\array_slice($natures, $rang + 1), $taille - 1) as $suite) {
                yield [$nature, ...$suite];
            }
        }
    }

    /**
     * @param list<NatureTechnique> $natures
     *
     * @return array<string, mixed>
     */
    private function decrireCombinaison(TypeEnseignement $type, array $natures): array
    {
        return [
            'type_enseignement' => $type->getId(),
            'natures' => array_map(static fn (NatureTechnique $nature): ?int => $nature->getId(), $natures),
            'libelle' => $this->combinaison($type, array_map($this->libelleur->libelle(...), $natures)),
        ];
    }

    /** @param array<string> $natures libellés */
    private function combinaison(TypeEnseignement $type, array $natures): string
    {
        $libelle = $this->libelleur->libelle($type);

        return [] === $natures ? $libelle : $this->traducteur->trans(
            'codification.regle.combinaison',
            ['%type%' => $libelle, '%natures%' => implode(' + ', $natures)],
        );
    }

    private function refuser(ConstraintViolationList $refus, string $champ, string $cle, int $limite = 0): void
    {
        $message = $this->traducteur->trans($cle, ['{{ limit }}' => (string) $limite], 'validators');
        $refus->add(new ConstraintViolation($message, $cle, [], null, $champ, null));
    }
}

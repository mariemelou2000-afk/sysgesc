<?php

declare(strict_types=1);

namespace App\Referentiel;

use App\Audit\ActionAudit;
use App\Audit\ContexteAudit;
use App\Audit\Entity\JournalAudit;
use App\Commun\Erreur\ErreurMetier;
use App\Commun\Langue\Libelleur;
use App\Referentiel\Dto\ClassementNatures;
use App\Referentiel\Entity\NatureTechnique;
use App\Referentiel\Entity\Referentiel;
use App\Referentiel\Entity\Specialite;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Classement en masse des spécialités par nature technique (US-014, RG-42). */
final readonly class ClassementSpecialites
{
    /** Titres de colonne : clés de traduction « referentiel.champ » ou « referentiel.export ». */
    private const array COLONNES = [
        'export.code', 'champ.acronyme_fr', 'champ.acronyme_en', 'export.libelle_fr', 'export.libelle_en',
        'champ.natures', 'champ.famille_excel', 'export.actif', 'export.a_verifier', 'export.note',
    ];

    public function __construct(
        private EntityManagerInterface $em,
        private Libelleur $libelleur,
        private TranslatorInterface $traducteur,
        private ContexteAudit $contexte,
        private ClockInterface $horloge,
    ) {
    }

    /** @return array<string, mixed> toutes les spécialités : la recherche et la sélection se font à l'écran */
    public function decrire(): array
    {
        return [
            'specialites' => array_map(fn (Specialite $s): array => [
                ...$this->reference($s),
                'code' => $s->getCode(),
                'acronyme' => $s->acronymeFr,
                'recherche' => implode(' ', [$s->getCode(), $s->acronymeFr, $s->acronymeEn, $s->getLibelleFr(), $s->getLibelleEn()]),
                'a_verifier' => $s->estAVerifier(),
                'natures' => array_map(static fn (NatureTechnique $n): ?int => $n->getId(), $s->natures->getValues()),
            ], $this->specialites()),
            'natures' => array_map($this->reference(...), $this->em->getRepository(NatureTechnique::class)->findBy([], ['rang' => 'ASC', 'id' => 'ASC'])),
        ];
    }

    /** @return int nombre de spécialités réellement changées */
    public function classer(ClassementNatures $saisie): int
    {
        $ajout = ClassementNatures::AJOUTER === $saisie->action;
        $specialites = $this->trouver(Specialite::class, $saisie->specialites);
        $natures = $this->trouver(NatureTechnique::class, $saisie->natures);
        if (null === $specialites) {
            throw $this->refus($saisie, 'specialites', 'referentiel.valeur_inconnue');
        }
        if (null === $natures) {
            throw $this->refus($saisie, 'natures', 'referentiel.valeur_inconnue');
        }
        // Retirer une nature désactivée reste possible.
        if ($ajout && [] !== array_filter($natures, static fn (NatureTechnique $n): bool => !$n->estActif())) {
            throw $this->refus($saisie, 'natures', 'classement.nature_desactivee');
        }

        $changees = [];
        foreach ($specialites as $specialite) {
            foreach ($natures as $nature) {
                if ($ajout === $specialite->natures->contains($nature)) {
                    continue; // Déjà dans l'état voulu : rien à écrire ni à journaliser.
                }
                $ajout ? $specialite->natures->add($nature) : $specialite->natures->removeElement($nature);
                $changees[(int) $specialite->getId()] = true;
            }
        }
        try {
            $this->em->flush();
        } catch (UniqueConstraintViolationException) {
            // Un autre administrateur vient d'ajouter la même nature.
            throw new ErreurMetier('erreur.conflit', statut: 409);
        }

        return \count($changees);
    }

    /**
     * Export journalisé (RG-103).
     *
     * @return array{list<string>, list<list<string>>} titres et lignes, dans la langue de la requête
     */
    public function exporter(): array
    {
        $lignes = array_map(fn (Specialite $s): array => [
            $s->getCode(),
            $s->acronymeFr,
            (string) $s->acronymeEn,
            $s->getLibelleFr(),
            (string) $s->getLibelleEn(),
            implode(' + ', array_map(fn (NatureTechnique $n): string => $this->libelleur->libelle($n), $s->natures->getValues())),
            (string) $s->familleExcel,
            $this->ouiNon($s->estActif()),
            $this->ouiNon($s->estAVerifier()),
            (string) $s->getNote(),
        ], $this->specialites());

        $this->em->persist(new JournalAudit(
            ActionAudit::Export,
            'specialite',
            '*',
            null,
            ['lignes' => \count($lignes)],
            $this->contexte->utilisateurId(),
            $this->contexte->ip(),
            $this->horloge->now()->setTimezone(new \DateTimeZone('UTC')),
        ));
        $this->em->flush();

        return [array_map(fn (string $cle): string => $this->traducteur->trans("referentiel.$cle"), self::COLONNES), $lignes];
    }

    /** @return list<Specialite> avec leurs natures */
    private function specialites(): array
    {
        /** @var list<Specialite> $specialites */
        $specialites = $this->em->createQuery(
            'SELECT s, n FROM '.Specialite::class.' s LEFT JOIN s.natures n ORDER BY s.rang, s.id, n.rang, n.id',
        )->getResult();

        return $specialites;
    }

    /**
     * @template T of Referentiel
     *
     * @param class-string<T> $classe
     * @param array<mixed>    $ids
     *
     * @return list<T>|null null si l'un d'eux n'existe pas
     */
    private function trouver(string $classe, array $ids): ?array
    {
        $entiers = array_filter($ids, is_int(...));
        $elements = $this->em->getRepository($classe)->findBy(['id' => array_unique($entiers)]);

        return \count($entiers) === \count($ids) && \count(array_unique($entiers)) === \count($elements) ? $elements : null;
    }

    /** @return array{id: ?int, libelle: string, actif: bool} */
    private function reference(Referentiel $element): array
    {
        return ['id' => $element->getId(), 'libelle' => $this->libelleur->libelle($element), 'actif' => $element->estActif()];
    }

    private function refus(ClassementNatures $saisie, string $champ, string $cle): ValidationFailedException
    {
        $message = $this->traducteur->trans($cle, domain: 'validators');

        return new ValidationFailedException($saisie, new ConstraintViolationList([new ConstraintViolation($message, $cle, [], null, $champ, null)]));
    }

    private function ouiNon(bool $valeur): string
    {
        return $this->traducteur->trans($valeur ? 'referentiel.export.oui' : 'referentiel.export.non');
    }
}

<?php

declare(strict_types=1);

namespace App\Extension;

use App\Acces\Droits;
use App\Acces\Permission;
use App\Attestation\Attestations;
use App\Commun\Calendrier;
use App\Commun\Erreur\ErreurMetier;
use App\Etablissement\ClassesOuvertes;
use App\Etablissement\Entity\Acte;
use App\Etablissement\Entity\Etablissement;
use App\Etablissement\RegleClasses;
use App\Referentiel\EffetExtension;
use App\Referentiel\Entity\Cycle;
use App\Referentiel\Entity\NatureTechnique;
use App\Referentiel\Entity\Referentiel;
use App\Referentiel\Entity\SousSysteme;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Déclenche l'effet d'un arrêté d'extension (US-070, RG-04). Le matricule n'est jamais touché (RG-10). */
final readonly class Applications
{
    public function __construct(
        private EntityManagerInterface $em,
        private Droits $droits,
        private ClassesOuvertes $classes,
        private Avis $avis,
        private Calendrier $calendrier,
        private TranslatorInterface $traducteur,
        #[Autowire(param: 'app.extension.separation_des_taches')]
        private bool $separation,
    ) {
    }

    /**
     * Extensions que ce compte peut appliquer, avec ce qui l'en empêche encore.
     *
     * @return list<array{acte: int|null, obstacles: list<string>}>
     */
    public function lister(Etablissement $e, Utilisateur $compte): array
    {
        if (!$this->droits->permet($compte, Permission::ActeAppliquer, $e)) {
            return [];
        }
        $actes = array_filter($this->em->getRepository(Acte::class)->findBy(['etablissement' => $e, 'applique' => false], ['dateActe' => 'ASC', 'id' => 'ASC']), self::estOrdinaire(...));

        return array_values(array_map(fn (Acte $acte): array => [
            'acte' => $acte->getId(),
            'obstacles' => array_map(fn (string $cle): string => $this->traducteur->trans($cle), $this->obstacles($acte, $compte)),
        ], $actes));
    }

    /** À appeler fiche verrouillée, le droit d'appliquer étant vérifié. */
    public function appliquer(Etablissement $e, int $id, Utilisateur $auteur): void
    {
        $acte = $this->em->getRepository(Acte::class)->findOneBy(['id' => $id, 'etablissement' => $e]);
        if (null === $acte || !self::estOrdinaire($acte)) {
            throw new NotFoundHttpException();
        }
        $this->em->refresh($acte);
        if ($acte->estApplique()) {
            throw new ErreurMetier('extension.deja_appliquee', statut: 409);
        }
        foreach ($this->obstacles($acte, $auteur) as $obstacle) {
            throw new ErreurMetier($obstacle, statut: 409);
        }

        $avant = EtatEtablissement::figer($e);
        $e->sousSysteme = $acte->getSousSysteme() ?? $e->sousSysteme;
        $e->cycle = $acte->getCycle() ?? $e->cycle;
        $e->ajouterNatures(...$acte->getNatures());
        $maintenant = $this->calendrier->maintenant();
        $acte->appliquer($auteur, $maintenant, $avant, EtatEtablissement::figer($e));
        $e->marquerModifie($auteur, $maintenant);
        $this->em->flush();
        $this->avis->appliquee($acte, $auteur);
    }

    /**
     * Ce qui manque à l'acte lui-même, quel que soit celui qui l'applique.
     *
     * @return list<string>
     */
    public static function manques(Acte $acte): array
    {
        $cible = match ($acte->getTypeExtension()?->effet) {
            EffetExtension::Cycles => null === $acte->getCycle() ? 'extension.sans_cycle' : null,
            EffetExtension::SousSysteme => null === $acte->getSousSysteme() ? 'extension.sans_sous_systeme' : null,
            EffetExtension::Natures, EffetExtension::PassagePolyvalent => [] === $acte->getNatures() ? 'extension.sans_nature' : null,
            default => null,
        };

        return array_values(array_filter([null === $acte->getPieceJointe() ? 'extension.sans_piece' : null, $cible]));
    }

    /** Une extension ajoute : elle ne retire rien, et n'est pas sans effet (docs/12, 29/12/2026). */
    private static function ajout(Acte $acte, Etablissement $e): ?string
    {
        return match ($acte->getTypeExtension()?->effet) {
            EffetExtension::Cycles => self::comparer($acte->getCycle(), $e->cycle, static fn (Cycle $nouveau, Cycle $actuel): bool => $nouveau->couvre($actuel)),
            EffetExtension::SousSysteme => self::comparer($acte->getSousSysteme(), $e->sousSysteme, static fn (SousSysteme $nouveau): bool => SousSysteme::BILINGUE === $nouveau->getCode()),
            EffetExtension::Natures => [] !== $acte->getNatures() && [] === array_udiff($acte->getNatures(), $e->getNatures(), static fn (NatureTechnique $a, NatureTechnique $b): int => $a->getId() <=> $b->getId()) ? 'extension.sans_effet' : null,
            default => null,
        };
    }

    /**
     * @template T of Referentiel
     *
     * @param T|null               $nouveau
     * @param T|null               $actuel
     * @param \Closure(T, T): bool $couvre
     */
    private static function comparer(?Referentiel $nouveau, ?Referentiel $actuel, \Closure $couvre): ?string
    {
        return match (true) {
            null === $nouveau || null === $actuel => null,
            $nouveau === $actuel => 'extension.sans_effet',
            !$couvre($nouveau, $actuel) => 'extension.reduction',
            default => null,
        };
    }

    /** Qui a rempli l'acte en dernier ne l'applique pas. Option, comme pour les dossiers (docs/12, H8). */
    public function memePersonne(Acte $acte, Utilisateur $compte): bool
    {
        return $this->separation && $acte->getSaisiPar()?->getId() === $compte->getId();
    }

    /** @return list<string> */
    private function obstacles(Acte $acte, Utilisateur $compte): array
    {
        $e = $acte->getEtablissement();
        $manques = self::manques($acte);
        // Avant le matricule, la fiche se corrige directement (docs/07 §7).
        if (!Attestations::estImmatricule($e)) {
            array_unshift($manques, 'extension.non_immatricule');
        }
        if ([] !== $acte->getNatures() && !$e->getTypeEnseignement()->necessiteNatures) {
            $manques[] = 'extension.type_sans_natures';
        }
        $ajout = self::ajout($acte, $e);
        if (null !== $ajout) {
            $manques[] = $ajout;
        }
        $regle = new RegleClasses($e->getTypeEnseignement(), $acte->getSousSysteme() ?? $e->sousSysteme, [...$e->getNatures(), ...$acte->getNatures()]);
        if (!$this->classes->resterontAdmises($e, $regle)) {
            $manques[] = 'extension.classes';
        }
        if ($this->memePersonne($acte, $compte)) {
            $manques[] = 'extension.meme_personne';
        }

        return $manques;
    }

    /** Le passage au polyvalent a son propre parcours (RG-45) ; les autres types n'ont aucun effet à déclencher. */
    private static function estOrdinaire(Acte $acte): bool
    {
        return \in_array($acte->getTypeExtension()?->effet, [EffetExtension::Cycles, EffetExtension::SousSysteme, EffetExtension::Natures], true);
    }
}

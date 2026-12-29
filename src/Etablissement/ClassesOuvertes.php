<?php

declare(strict_types=1);

namespace App\Etablissement;

use App\Commun\Calendrier;
use App\Commun\Erreur\ErreurMetier;
use App\Commun\Saisie\Controle;
use App\Commun\Saisie\Controles;
use App\Etablissement\Dto\SaisieClasses;
use App\Etablissement\Entity\ClasseOuverte;
use App\Etablissement\Entity\Etablissement;
use App\Referentiel\Entity\NatureTechnique;
use App\Referentiel\Entity\Niveau;
use App\Referentiel\Entity\OptionNiveau;
use App\Referentiel\Entity\SousSysteme;
use App\Referentiel\Entity\Specialite;
use App\Referentiel\Entity\TypeEnseignement;
use App\Referentiel\Usage\ClassesDeclarees;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;

/** Classes ouvertes d'un établissement (US-061). Le droit est vérifié par l'appelant. */
final readonly class ClassesOuvertes implements ClassesDeclarees
{
    public function __construct(
        private EntityManagerInterface $em,
        private Controles $controles,
        private Calendrier $calendrier,
        private Liens $liens,
    ) {
    }

    /** @return list<array<string, mixed>> dans l'ordre des listes */
    public function lister(Etablissement $etablissement): array
    {
        return array_map(fn (ClasseOuverte $c): array => [
            'famille' => $this->liens->lien($c->getNiveau()->familleNiveau),
            'sous_systeme' => $this->liens->lien($c->getNiveau()->sousSysteme),
            'niveau' => $this->liens->lien($c->getNiveau()),
            'option' => $this->liens->lien($c->getOptionNiveau()),
            'specialite' => $this->liens->lien($c->getSpecialite()),
        ], $this->de($etablissement));
    }

    /**
     * Classes proposables : éléments actifs admis par la règle, et ceux déjà déclarés même désactivés depuis.
     *
     * @return array<string, mixed>
     */
    public function proposer(Etablissement $etablissement): array
    {
        $regle = self::regle($etablissement);
        $niveaux = $options = $specialites = [];
        foreach ($this->de($etablissement) as $classe) {
            $niveaux[(int) $classe->getNiveau()->getId()] = true;
            $options[(int) $classe->getOptionNiveau()?->getId()] = true;
            $specialites[(int) $classe->getSpecialite()?->getId()] = true;
        }

        /** @var list<Niveau> $tous */
        $tous = $this->em->createQuery('SELECT n, f, s FROM '.Niveau::class.' n JOIN n.familleNiveau f LEFT JOIN n.sousSysteme s ORDER BY f.rang, f.id, s.rang, s.id, n.rang, n.id')->getResult();
        $admises = array_filter($this->em->getRepository(OptionNiveau::class)->findBy([], ['rang' => 'ASC', 'id' => 'ASC']), static fn (OptionNiveau $o): bool => $o->estActif() || isset($options[(int) $o->getId()]));
        $groupes = [];
        $technique = false;
        foreach ($tous as $niveau) {
            if (!$regle->admetNiveau($niveau) || !($niveau->estActif() || isset($niveaux[(int) $niveau->getId()]))) {
                continue;
            }
            $parSpecialite = RegleClasses::parSpecialite($niveau);
            $technique = $technique || $parSpecialite;
            $cle = $niveau->familleNiveau->getId().'-'.$niveau->sousSysteme?->getId();
            $groupes[$cle] ??= [
                'famille' => $this->liens->lien($niveau->familleNiveau), 'sous_systeme' => $this->liens->lien($niveau->sousSysteme),
                'par_specialite' => $parSpecialite, 'niveaux' => [],
            ];
            $groupes[$cle]['niveaux'][] = [
                ...$this->liens->lien($niveau),
                'options' => array_values(array_map($this->liens->lien(...), array_filter($admises, static fn (OptionNiveau $o): bool => RegleClasses::admetOption($niveau, $o)))),
            ];
        }

        return [
            'sous_systeme_requis' => null === $etablissement->sousSysteme,
            'groupes' => array_values($groupes),
            'specialites' => !$technique ? [] : array_values(array_map(
                fn (Specialite $s): array => [...$this->liens->lien($s), 'acronyme' => $s->acronymeFr],
                array_filter($this->specialites(), static fn (Specialite $s): bool => $regle->admetSpecialite($s) && ($s->estActif() || isset($specialites[(int) $s->getId()]))),
            )),
        ];
    }

    /** À appeler fiche verrouillée. */
    public function enregistrer(Etablissement $etablissement, SaisieClasses $saisie, Utilisateur $auteur): void
    {
        $regle = self::regle($etablissement);
        $retirees = [];
        foreach ($this->de($etablissement) as $classe) {
            $retirees[$classe->cle()] = $classe;
        }
        $connues = $retirees;

        $controle = $this->controles->ouvrir();
        $nouvelles = [];
        foreach ($saisie->classes as $rang => $recue) {
            $cle = ClasseOuverte::composer($recue->niveau, $recue->option, $recue->specialite);
            unset($retirees[$cle]);
            if (isset($connues[$cle]) || isset($nouvelles[$cle])) {
                continue;
            }
            $champ = "classes[$rang]";
            $niveau = $controle->choisir(Niveau::class, $recue->niveau, $champ);
            $option = $controle->choisir(OptionNiveau::class, $recue->option, $champ);
            $specialite = $controle->choisir(Specialite::class, $recue->specialite, $champ);
            if (null === $niveau || (null === $option) !== (null === $recue->option) || (null === $specialite) !== (null === $recue->specialite)) {
                continue;
            }
            if (!$regle->admet($niveau, $option, $specialite)) {
                $controle->refuser($champ, 'classe.non_proposee');
                continue;
            }
            $nouvelles[$cle] = new ClasseOuverte($etablissement, $niveau, $option, $specialite);
        }
        $controle->terminer($saisie);
        if ([] === $retirees && [] === $nouvelles) {
            return;
        }

        array_map($this->em->remove(...), $retirees);
        array_map($this->em->persist(...), $nouvelles);
        $etablissement->marquerModifie($auteur, $this->calendrier->maintenant());
        $this->em->flush();
    }

    /** Type et natures à venir (RG-43) : les classes déclarées doivent rester vraies. */
    public function controlerIdentite(Controle $controle, Etablissement $etablissement, TypeEnseignement $type, NatureTechnique ...$natures): void
    {
        $classes = $this->de($etablissement);
        if ($type !== $etablissement->getTypeEnseignement() && !self::admises(new RegleClasses($type, $etablissement->sousSysteme, $natures), $classes, niveauSeul: true)) {
            $controle->refuser('type_enseignement', 'classe.type_utilise');
        } elseif (!self::admises(new RegleClasses($type, $etablissement->sousSysteme, $natures), $classes)) {
            $controle->refuser('natures', 'classe.nature_utilisee');
        }
    }

    public function controlerSousSysteme(Controle $controle, Etablissement $etablissement, ?SousSysteme $sousSysteme): void
    {
        if ($sousSysteme !== $etablissement->sousSysteme && !self::admises(new RegleClasses($etablissement->getTypeEnseignement(), $sousSysteme, $etablissement->getNatures()), $this->de($etablissement))) {
            $controle->refuser('sous_systeme', 'classe.sous_systeme_utilise');
        }
    }

    /** Les classes déclarées resteraient-elles vraies avec cette règle ? */
    public function resterontAdmises(Etablissement $etablissement, RegleClasses $regle): bool
    {
        return self::admises($regle, $this->de($etablissement));
    }

    /** @param iterable<ClasseOuverte> $classes */
    public static function admises(RegleClasses $regle, iterable $classes, bool $niveauSeul = false): bool
    {
        foreach ($classes as $classe) {
            if (!($niveauSeul ? $regle->admetNiveau($classe->getNiveau()) : $regle->admet($classe->getNiveau(), $classe->getOptionNiveau(), $classe->getSpecialite()))) {
                return false;
            }
        }

        return true;
    }

    /** Chaque combinaison différente est contrôlée une fois : le nombre d'établissements ne compte pas. */
    public function exigerCoherentes(): void
    {
        /** @var list<array{type: int, sous_systeme: int|null, natures: string|null, niveau: int, optionn: int|null, specialite: int|null, nombre: int}> $combinaisons */
        $combinaisons = $this->em->getConnection()->fetchAllAssociative(<<<'SQL'
            SELECT e.type_enseignement_id AS type, e.sous_systeme_id AS sous_systeme, n.natures, c.niveau_id AS niveau, c.option_niveau_id AS optionn, c.specialite_id AS specialite, COUNT(*) AS nombre
            FROM classe_ouverte c
            JOIN etablissement e ON e.id = c.etablissement_id AND e.supprime_le IS NULL
            LEFT JOIN (SELECT etablissement_id, GROUP_CONCAT(nature_technique_id ORDER BY nature_technique_id) AS natures FROM etablissement_nature GROUP BY etablissement_id) n ON n.etablissement_id = e.id
            GROUP BY e.type_enseignement_id, e.sous_systeme_id, n.natures, c.niveau_id, c.option_niveau_id, c.specialite_id
            SQL);
        $fausses = 0;
        foreach ($combinaisons as $c) {
            $type = $this->em->find(TypeEnseignement::class, $c['type']);
            $niveau = $this->em->find(Niveau::class, $c['niveau']);
            \assert(null !== $type && null !== $niveau);
            $natures = null === $c['natures'] ? [] : array_filter(array_map(fn (string $id): ?NatureTechnique => $this->em->find(NatureTechnique::class, (int) $id), explode(',', $c['natures'])));
            $regle = new RegleClasses($type, null === $c['sous_systeme'] ? null : $this->em->find(SousSysteme::class, $c['sous_systeme']), $natures);
            if (!$regle->admet($niveau, null === $c['optionn'] ? null : $this->em->find(OptionNiveau::class, $c['optionn']), null === $c['specialite'] ? null : $this->em->find(Specialite::class, $c['specialite']))) {
                $fausses += (int) $c['nombre'];
            }
        }
        if ($fausses > 0) {
            throw new ErreurMetier('referentiel.element.classes_ouvertes', ['nombre' => $fausses], 409);
        }
    }

    private static function regle(Etablissement $etablissement): RegleClasses
    {
        return new RegleClasses($etablissement->getTypeEnseignement(), $etablissement->sousSysteme, $etablissement->getNatures());
    }

    /** @return list<ClasseOuverte> */
    private function de(Etablissement $etablissement): array
    {
        /** @var list<ClasseOuverte> $classes */
        $classes = $this->em->createQuery(
            'SELECT c, n, f, ss, o, s FROM '.ClasseOuverte::class.' c JOIN c.niveau n JOIN n.familleNiveau f LEFT JOIN n.sousSysteme ss LEFT JOIN c.optionNiveau o LEFT JOIN c.specialite s
             WHERE c.etablissement = :etablissement ORDER BY f.rang, f.id, ss.rang, ss.id, n.rang, n.id, o.rang, o.id, s.rang, s.id',
        )->setParameter('etablissement', $etablissement)->getResult();

        return $classes;
    }

    /** @return list<Specialite> avec leurs natures */
    private function specialites(): array
    {
        /** @var list<Specialite> $specialites */
        $specialites = $this->em->createQuery('SELECT s, n FROM '.Specialite::class.' s LEFT JOIN s.natures n ORDER BY s.rang, s.id')->getResult();

        return $specialites;
    }
}

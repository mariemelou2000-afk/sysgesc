<?php

declare(strict_types=1);

namespace App\Etablissement;

use App\Commun\Calendrier;
use App\Commun\Saisie\Controle;
use App\Commun\Saisie\Controles;
use App\Etablissement\Dto\SaisieEquipements;
use App\Etablissement\Dto\SaisieReponse;
use App\Etablissement\Entity\Etablissement;
use App\Etablissement\Entity\EtablissementCommodite;
use App\Etablissement\Entity\EtablissementLocal;
use App\Referentiel\Entity\Commodite;
use App\Referentiel\Entity\ListeDiverse;
use App\Referentiel\Entity\Referentiel;
use App\Referentiel\Entity\Specialite;
use App\Referentiel\Entity\TypeLocal;
use App\Referentiel\TypeValeur;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;

/** Commodités et locaux d'un établissement (US-062, RG-52, RG-110). Le droit est vérifié par l'appelant. */
final readonly class Equipements
{
    public function __construct(
        private EntityManagerInterface $em,
        private Controles $controles,
        private Calendrier $calendrier,
        private Liens $liens,
    ) {
    }

    /** @return array{commodites: list<array<string, mixed>>, locaux: list<array<string, mixed>>} seulement ce qui est renseigné */
    public function lister(Etablissement $etablissement): array
    {
        $reponses = $this->reponses($etablissement);
        $listes = $this->listes(array_merge(...array_map(array_keys(...), array_values($reponses))));

        return [
            'commodites' => array_values(array_map(function (array $lignes) use ($listes): array {
                $premiere = $lignes[array_key_first($lignes)];
                // Dans l'ordre de la liste, et non dans celui de la saisie.
                $choisis = array_filter($listes[(string) $premiere->getCommodite()->liste] ?? [], static fn (ListeDiverse $l): bool => isset($lignes[$l->getCode()]));

                return [
                    'commodite' => $this->liens->lien($premiere->getCommodite()),
                    'bool' => $premiere->getValeurBool(),
                    'nombre' => $premiere->getValeurNombre(),
                    'choix' => array_values(array_map(fn (ListeDiverse $l): array => [
                        ...$this->liens->lien($l), 'precision' => $lignes[$l->getCode()]->getValeurPrecision(),
                    ], $choisis)),
                ];
            }, array_filter($reponses, static fn (array $lignes): bool => self::posee($lignes[array_key_first($lignes)]->getCommodite(), $etablissement, $reponses)))),
            'locaux' => array_map(fn (EtablissementLocal $l): array => [
                'type_local' => $this->liens->lien($l->getTypeLocal()),
                'specialite' => $this->liens->lien($l->getSpecialite()),
                'nombre' => $l->nombre,
            ], array_values(array_filter($this->locaux($etablissement), static fn (EtablissementLocal $l): bool => self::typeConvient($l->getTypeLocal(), $etablissement)))),
        ];
    }

    /**
     * Questions du formulaire : éléments actifs, et ceux déjà renseignés même désactivés depuis.
     *
     * @return array<string, mixed>
     */
    public function proposer(Etablissement $etablissement): array
    {
        $reponses = $this->reponses($etablissement);
        $renseignes = array_map(static fn (EtablissementLocal $l): TypeLocal => $l->getTypeLocal(), $this->locaux($etablissement));
        $servies = array_map(static fn (EtablissementLocal $l): ?Specialite => $l->getSpecialite(), $this->locaux($etablissement));
        $listes = $this->listes();

        return [
            'commodites' => array_values(array_map(fn (Commodite $c): array => [
                ...$this->liens->lien($c),
                'type_valeur' => $c->typeValeur->value,
                'si_commodite' => $c->siCommodite?->getId(),
                'choix' => array_values(array_map(
                    fn (ListeDiverse $l): array => [...$this->liens->lien($l), 'a_preciser' => ListeDiverse::AUTRE === $l->getCode()],
                    array_filter($listes[(string) $c->liste] ?? [], static fn (ListeDiverse $l): bool => $l->estActif() || isset($reponses[(int) $c->getId()][$l->getCode()])),
                )),
            ], array_filter($this->tous(Commodite::class), static fn (Commodite $c): bool => ($c->estActif() || isset($reponses[(int) $c->getId()])) && self::regimeConvient($c, $etablissement)))),
            'locaux' => array_values(array_map(
                fn (TypeLocal $t): array => [...$this->liens->lien($t), 'par_specialite' => TypeLocal::ATELIER === $t->getCode()],
                array_filter($this->tous(TypeLocal::class), static fn (TypeLocal $t): bool => ($t->estActif() || \in_array($t, $renseignes, true)) && self::typeConvient($t, $etablissement)),
            )),
            // Elles ne servent qu'aux ateliers.
            'specialites' => !$etablissement->getTypeEnseignement()->necessiteNatures ? [] : array_values(array_map(
                fn (Specialite $s): array => [...$this->liens->lien($s), 'acronyme' => $s->acronymeFr],
                array_filter($this->tous(Specialite::class), static fn (Specialite $s): bool => $s->estActif() || \in_array($s, $servies, true)),
            )),
        ];
    }

    /** Toutes les questions qui se posent ont-elles une réponse ? Les locaux ne comptent pas (RG-53). */
    public function toutRepondu(Etablissement $etablissement): bool
    {
        $reponses = $this->reponses($etablissement);
        foreach ($this->tous(Commodite::class) as $commodite) {
            if ($commodite->estActif() && self::posee($commodite, $etablissement, $reponses) && !isset($reponses[(int) $commodite->getId()])) {
                return false;
            }
        }

        return true;
    }

    /** À appeler fiche verrouillée. */
    public function enregistrer(Etablissement $etablissement, SaisieEquipements $saisie, Utilisateur $auteur): void
    {
        $controle = $this->controles->ouvrir();
        $reponses = $this->reponses($etablissement);
        $change = $this->enregistrerCommodites($controle, $etablissement, $saisie, $reponses);
        $changeLocaux = $this->enregistrerLocaux($controle, $etablissement, $saisie);
        $controle->terminer($saisie);
        if ([] === [...$change, ...$changeLocaux]) {
            return;
        }
        foreach ([...$change, ...$changeLocaux] as $ecrire) {
            $ecrire();
        }
        $etablissement->marquerModifie($auteur, $this->calendrier->maintenant());
        $this->em->flush();
    }

    /** Sans internat, le nombre de places n'a plus de sens : ces réponses sont retirées. À appeler avant l'enregistrement. */
    public function regimeChange(Etablissement $etablissement): void
    {
        if (null === $etablissement->getId() || true === $etablissement->regime?->internat) {
            return;
        }
        foreach ($this->reponses($etablissement) as $lignes) {
            foreach ($lignes as $ligne) {
                if ($ligne->getCommodite()->siInternat) {
                    $this->em->remove($ligne);
                }
            }
        }
    }

    /** Un établissement qui n'est plus technique ni polyvalent n'a plus d'atelier : ces lignes sont retirées. À appeler avant l'enregistrement. */
    public function typeChange(Etablissement $etablissement): void
    {
        if (null === $etablissement->getId()) {
            return;
        }
        foreach ($this->locaux($etablissement) as $local) {
            if (!self::typeConvient($local->getTypeLocal(), $etablissement)) {
                $this->em->remove($local);
            }
        }
    }

    /**
     * @param array<int, non-empty-array<string, EtablissementCommodite>> $connues
     *
     * @return list<\Closure(): mixed> écritures à faire une fois toute la saisie acceptée
     */
    private function enregistrerCommodites(Controle $controle, Etablissement $etablissement, SaisieEquipements $saisie, array $connues): array
    {
        $oui = [];
        foreach ($saisie->commodites as $recue) {
            $oui[$recue->commodite] = true === $recue->bool;
        }
        $ecritures = [];
        $gardees = [];
        foreach ($saisie->commodites as $rang => $recue) {
            $champ = "commodites[$rang]";
            $lignes = $connues[$recue->commodite] ?? [];
            $commodite = $controle->choisir(Commodite::class, $recue->commodite, $champ, ([] === $lignes ? null : $lignes[array_key_first($lignes)])?->getCommodite());
            if (null === $commodite) {
                continue;
            }
            $valeurs = $this->lire($controle, $champ, $commodite, $recue, $lignes);
            if ([] === $valeurs) {
                continue;
            }
            if (isset($gardees[$recue->commodite])) {
                $controle->refuser($champ, 'referentiel.valeur_inconnue');
                continue;
            }
            $gardees[$recue->commodite] = [];
            if (!self::regimeConvient($commodite, $etablissement) || (null !== $commodite->siCommodite && !($oui[(int) $commodite->siCommodite->getId()] ?? false))) {
                $controle->refuser($champ, 'commodite.condition');
                continue;
            }
            foreach ($valeurs as $valeur) {
                $code = $valeur instanceof ListeDiverse ? $valeur->getCode() : '';
                $precision = ListeDiverse::AUTRE === $code ? Controle::texte($recue->precision) : null;
                if (null === $precision && ListeDiverse::AUTRE === $code) {
                    $controle->refuser("$champ.precision", 'commodite.precision_requise');
                    continue;
                }
                $gardees[$recue->commodite][$code] = true;
                $connue = $lignes[$code] ?? null;
                if (null !== $connue && self::identique($connue, $valeur, $precision)) {
                    continue;
                }
                $ecritures[] = function () use ($connue, $etablissement, $commodite, $valeur, $precision): void {
                    $reponse = $connue ?? new EtablissementCommodite($etablissement, $commodite);
                    $reponse->repondre($valeur, $precision);
                    $this->em->persist($reponse);
                };
            }
        }
        foreach ($connues as $id => $lignes) {
            foreach (array_diff_key($lignes, $gardees[$id] ?? []) as $retiree) {
                $ecritures[] = fn () => $this->em->remove($retiree);
            }
        }

        return $ecritures;
    }

    /**
     * @param array<string, EtablissementCommodite> $connues par code choisi
     *
     * @return list<bool|int|ListeDiverse> vide : non renseigné, ou refusé
     */
    private function lire(Controle $controle, string $champ, Commodite $commodite, SaisieReponse $recue, array $connues): array
    {
        [$valeurs, $autres] = match ($commodite->typeValeur) {
            TypeValeur::Booleen => [[$recue->bool], [$recue->nombre, ...$recue->choix]],
            TypeValeur::Nombre => [[$recue->nombre], [$recue->bool, ...$recue->choix]],
            TypeValeur::Choix, TypeValeur::Multiple => [array_values(array_unique($recue->choix)), [$recue->bool, $recue->nombre]],
        };
        if (array_any($autres, static fn (mixed $v): bool => null !== $v) || (TypeValeur::Multiple !== $commodite->typeValeur && \count($valeurs) > 1)) {
            $controle->refuser($champ, 'referentiel.valeur_inconnue');

            return [];
        }
        if (!$commodite->typeValeur->dansUneListe()) {
            return array_values(array_filter($valeurs, static fn (mixed $v): bool => null !== $v));
        }
        $elements = [];
        foreach ($valeurs as $id) {
            $element = $this->em->find(ListeDiverse::class, $id);
            if (null === $element || $element->liste !== $commodite->liste || !($element->estActif() || isset($connues[$element->getCode()]))) {
                $controle->refuser($champ, 'referentiel.valeur_inconnue');

                return [];
            }
            $elements[] = $element;
        }

        return $elements;
    }

    /** @return list<\Closure(): mixed> */
    private function enregistrerLocaux(Controle $controle, Etablissement $etablissement, SaisieEquipements $saisie): array
    {
        $connus = [];
        foreach ($this->locaux($etablissement) as $local) {
            $connus[$local->cle()] = $local;
        }
        $ecritures = [];
        $gardes = [];
        foreach ($saisie->locaux as $rang => $recu) {
            $champ = "locaux[$rang]";
            if (null === $recu->nombre) {
                if (null !== $recu->specialite) {
                    $controle->refuser("$champ.nombre", 'referentiel.requis');
                }
                continue;
            }
            $nombre = $recu->nombre;
            $cle = EtablissementLocal::composer($recu->typeLocal, $recu->specialite);
            $connu = $connus[$cle] ?? null;
            $type = $controle->choisir(TypeLocal::class, $recu->typeLocal, $champ, $connu?->getTypeLocal());
            $specialite = $controle->choisir(Specialite::class, $recu->specialite, "$champ.specialite", $connu?->getSpecialite());
            if (null === $type || (null === $specialite) !== (null === $recu->specialite)) {
                continue;
            }
            if (!self::typeConvient($type, $etablissement)) {
                $controle->refuser($champ, 'local.type_enseignement');
                continue;
            }
            if (null !== $specialite && TypeLocal::ATELIER !== $type->getCode()) {
                $controle->refuser("$champ.specialite", 'local.specialite');
                continue;
            }
            if (isset($gardes[$cle])) {
                $controle->refuser("$champ.specialite", 'local.en_double');
                continue;
            }
            $gardes[$cle] = true;
            if ($connu?->nombre !== $nombre) {
                $ecritures[] = function () use ($connu, $etablissement, $type, $specialite, $nombre): void {
                    $local = $connu ?? new EtablissementLocal($etablissement, $type, $specialite, $nombre);
                    $local->nombre = $nombre;
                    $this->em->persist($local);
                };
            }
        }
        foreach (array_diff_key($connus, $gardes) as $retire) {
            $ecritures[] = fn () => $this->em->remove($retire);
        }

        return $ecritures;
    }

    private static function identique(EtablissementCommodite $connue, bool|int|ListeDiverse $valeur, ?string $precision): bool
    {
        return ($connue->getValeurBool() ?? $connue->getValeurNombre() ?? $connue->getValeurChoix()) === ($valeur instanceof ListeDiverse ? $valeur->getCode() : $valeur)
            && $connue->getValeurPrecision() === $precision;
    }

    /**
     * La question se pose-t-elle ? Une condition changée dans les listes cache la réponse sans l'effacer.
     *
     * @param array<int, non-empty-array<string, EtablissementCommodite>> $reponses par commodité
     */
    private static function posee(Commodite $commodite, Etablissement $etablissement, array $reponses): bool
    {
        return self::regimeConvient($commodite, $etablissement)
            && (null === $commodite->siCommodite || true === ($reponses[(int) $commodite->siCommodite->getId()][''] ?? null)?->getValeurBool());
    }

    private static function regimeConvient(Commodite $commodite, Etablissement $etablissement): bool
    {
        return !$commodite->siInternat || true === $etablissement->regime?->internat;
    }

    /** Un atelier suppose un enseignement technique, seul ou avec le général : le type qui demande des natures (RG-110). */
    private static function typeConvient(TypeLocal $type, Etablissement $etablissement): bool
    {
        return TypeLocal::ATELIER !== $type->getCode() || $etablissement->getTypeEnseignement()->necessiteNatures;
    }

    /**
     * @param list<string>|null $codes tous par défaut
     *
     * @return array<string, list<ListeDiverse>> par liste, dans leur ordre
     */
    private function listes(?array $codes = null): array
    {
        $listes = [];
        foreach ([] === $codes ? [] : $this->em->getRepository(ListeDiverse::class)->findBy(null === $codes ? [] : ['code' => $codes], ['rang' => 'ASC', 'id' => 'ASC']) as $element) {
            $listes[$element->liste][] = $element;
        }

        return $listes;
    }

    /** @return array<int, non-empty-array<string, EtablissementCommodite>> par commodité, dans l'ordre de la liste, puis par code choisi ('' pour les autres types) */
    private function reponses(Etablissement $etablissement): array
    {
        /** @var list<EtablissementCommodite> $lues */
        $lues = $this->em->createQuery('SELECT r, c FROM '.EtablissementCommodite::class.' r JOIN r.commodite c WHERE r.etablissement = :etablissement ORDER BY c.rang, c.id')
            ->setParameter('etablissement', $etablissement)->getResult();
        $reponses = [];
        foreach ($lues as $reponse) {
            $reponses[(int) $reponse->getCommodite()->getId()][(string) $reponse->getValeurChoix()] = $reponse;
        }

        return $reponses;
    }

    /** @return list<EtablissementLocal> */
    private function locaux(Etablissement $etablissement): array
    {
        /** @var list<EtablissementLocal> $locaux */
        $locaux = $this->em->createQuery('SELECT l, t, s FROM '.EtablissementLocal::class.' l JOIN l.typeLocal t LEFT JOIN l.specialite s WHERE l.etablissement = :etablissement ORDER BY t.rang, t.id, s.rang, s.id')
            ->setParameter('etablissement', $etablissement)->getResult();

        return $locaux;
    }

    /**
     * @template T of Referentiel
     *
     * @param class-string<T> $classe
     *
     * @return list<T>
     */
    private function tous(string $classe): array
    {
        return $this->em->getRepository($classe)->findBy([], ['rang' => 'ASC', 'id' => 'ASC']);
    }
}

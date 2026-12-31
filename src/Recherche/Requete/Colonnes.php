<?php

declare(strict_types=1);

namespace App\Recherche\Requete;

use App\Acces\Droits;
use App\Commun\Calendrier;
use App\Commun\Erreur\ErreurMetier;
use App\Commun\Langue\Langue;
use App\Commun\Langue\Libelleur;
use App\Recherche\Champ\Champ;
use App\Recherche\Champ\ChampsFixes;
use App\Recherche\Champ\Valeurs;
use App\Recherche\Entity\ChampFiltrable;
use App\Recherche\SynchronisationFiltres;
use App\Recherche\TypeFiltre;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Colonnes de la liste et des exports (docs/13 §2) : ce sont des filtres du catalogue, avec les mêmes droits. */
final readonly class Colonnes
{
    /** Une seule valeur par établissement, dans l'ordre proposé. */
    private const array CODES = [
        'MATRICULE', 'NOM', 'DIRECTION', 'TYPE_ENSEIGNEMENT', 'BRANCHE', 'ORDRE', 'SECTEUR', 'SOUS_SYSTEME', 'CYCLE', 'MODE_FONCTIONNEMENT', 'REGIME',
        'REGION', 'DEPARTEMENT', 'ARRONDISSEMENT', 'ZONE', 'VILLE', 'CHEFFERIE', 'STATUT', 'RAISON_NON_FONCTIONNEL', 'STATUT_DEPUIS', 'STATUT_DOSSIER',
        'ANNEE_OUVERTURE', 'NUMERO_RN', 'DATE_CREATION', 'DATE_OUVERTURE', 'NOMBRE_CLASSES', 'SUPERFICIE_M2', 'DEVISE', 'COMPLETUDE',
        'CHEF_NOM', 'CHEF_DEPUIS', 'FONDATEUR_NOM', 'TELEPHONE', 'EMAIL', 'SITE_WEB', 'ADRESSE', 'CREE_LE', 'MODIFIE_LE',
    ];
    public const array PAR_DEFAUT = ['MATRICULE', 'NOM', 'TYPE_ENSEIGNEMENT', 'ORDRE', 'REGION', 'ARRONDISSEMENT', 'STATUT'];

    public function __construct(
        private EntityManagerInterface $em,
        private Droits $droits,
        private Valeurs $valeurs,
        private Criteres $criteres,
        private Libelleur $libelleur,
        private SynchronisationFiltres $synchronisation,
        private TranslatorInterface $traducteur,
    ) {
    }

    /** @return array<string, Champ> par code */
    public function permises(Utilisateur $compte): array
    {
        $champs = [];
        foreach (ChampsFixes::tous() as $champ) {
            if (\in_array($champ->code, self::CODES, true) && (null === $champ->permission || $this->droits->possede($compte, $champ->permission))) {
                $champs[$champ->code] = $champ;
            }
        }

        $ranges = [];
        foreach (self::CODES as $code) {
            if (isset($champs[$code])) {
                $ranges[$code] = $champs[$code];
            }
        }

        return $ranges;
    }

    /**
     * @param list<string> $codes
     *
     * @return list<Champ> une colonne inconnue ou interdite est refusée, jamais ignorée
     */
    public function choisir(array $codes, Utilisateur $compte): array
    {
        $permises = $this->permises($compte);

        return array_map(static fn (string $code): Champ => $permises[$code] ?? throw new ErreurMetier('recherche.colonne_inconnue'), array_values(array_unique($codes)));
    }

    /**
     * @param list<Champ> $colonnes
     *
     * @return list<array{code: string, libelle: string, type: string}>
     */
    public function decrire(array $colonnes): array
    {
        $filtres = [];
        foreach ($this->em->getRepository(ChampFiltrable::class)->findBy(['source' => Champ::FIXE, 'code' => array_column($colonnes, 'code')]) as $filtre) {
            $filtres[$filtre->getCode()] = $this->libelleur->libelle($filtre);
        }

        // Le même nom que le filtre, tel que l'administration l'a choisi.
        return array_map(fn (Champ $c): array => ['code' => $c->code, 'libelle' => $filtres[$c->code] ?? $this->synchronisation->libelle($c->code), 'type' => $c->type->value], $colonnes);
    }

    /** @param list<Champ> $colonnes */
    public function lire(QueryBuilder $requete, array $colonnes): void
    {
        $dql = implode(', ', array_map(static fn (Champ $c): string => self::valeur($c)." AS c_$c->code", $colonnes));
        if ('' !== $dql) {
            $requete->addSelect(Alias::uniques($dql, 'c'));
            $this->criteres->parametrer($requete, $dql);
        }
    }

    /**
     * @param list<Champ> $colonnes
     *
     * @return \Closure(array<array-key, mixed>): array<string, string|int|null> valeurs affichables d'une ligne lue, dans la langue active
     */
    public function presenter(array $colonnes): \Closure
    {
        $libelles = [];
        foreach ($colonnes as $colonne) {
            if (null !== $colonne->liste) {
                $libelles[$colonne->code] = $this->libelles($colonne);
            }
        }

        return static function (array $ligne) use ($colonnes, $libelles): array {
            $valeurs = [];
            foreach ($colonnes as $c) {
                $valeur = $ligne["c_$c->code"] ?? null;
                $valeur = $valeur instanceof \BackedEnum ? $valeur->value : $valeur;
                $valeurs[$c->code] = match (true) {
                    null === $valeur || '' === $valeur => null,
                    isset($libelles[$c->code]) => \is_scalar($valeur) ? $libelles[$c->code][(string) $valeur] ?? null : null,
                    $valeur instanceof \DateTimeInterface => ($c->horodate ? \DateTimeImmutable::createFromInterface($valeur)->setTimezone(new \DateTimeZone(Calendrier::FUSEAU)) : $valeur)->format('Y-m-d'),
                    TypeFiltre::Nombre === $c->type && is_numeric($valeur) => (int) $valeur,
                    default => \is_scalar($valeur) ? (string) $valeur : null,
                };
            }

            return $valeurs;
        };
    }

    /** Dans l'ordre des libellés affichés ; ce qui n'est pas renseigné vient à la fin. */
    public function trier(QueryBuilder $requete, Champ $colonne, bool $decroissant): void
    {
        $sens = $decroissant ? 'DESC' : 'ASC';
        $classe = $colonne->lien && null !== $colonne->liste ? $this->valeurs->table($colonne->liste) : null;
        $valeur = null === $classe ? self::valeur($colonne) : "(SELECT {$this->colonneLibelle()} FROM $classe x WHERE x = $colonne->expression)";
        $dql = "CASE WHEN {$colonne->rempli()} THEN 0 ELSE 1 END AS HIDDEN tri_vide, $valeur AS HIDDEN tri";
        $requete->addSelect(Alias::uniques($dql, 't'))->orderBy('tri_vide')->addOrderBy('tri', $sens)->addOrderBy('e.id');
        $this->criteres->parametrer($requete, $dql);
    }

    private static function valeur(Champ $c): string
    {
        return match (true) {
            null !== $c->relation => "(SELECT MAX($c->expression) FROM $c->relation)",
            $c->lien => "IDENTITY($c->expression)",
            default => $c->expression,
        };
    }

    private function colonneLibelle(): string
    {
        return Langue::Anglais->value === $this->traducteur->getLocale() ? "COALESCE(NULLIF(x.libelleEn, ''), x.libelleFr)" : 'x.libelleFr';
    }

    /** @return array<array-key, string> valeur lue en base => libellé */
    private function libelles(Champ $colonne): array
    {
        \assert(null !== $colonne->liste);
        $libelles = [];
        foreach ($this->valeurs->tous($colonne->liste) as $cle => $element) {
            $libelles[$cle] = \is_string($element) ? $element : $this->libelleur->libelle($element);
        }

        return $libelles;
    }
}

<?php

declare(strict_types=1);

namespace App\Recherche\Champ;

use App\Commun\Langue\Libelleur;
use App\Etablissement\Sexe;
use App\Etablissement\StatutDossier;
use App\Etablissement\TypePersonne;
use App\Referentiel\Entity\Arrondissement;
use App\Referentiel\Entity\Branche;
use App\Referentiel\Entity\Cycle;
use App\Referentiel\Entity\Departement;
use App\Referentiel\Entity\Direction;
use App\Referentiel\Entity\FamilleNiveau;
use App\Referentiel\Entity\ListeDiverse;
use App\Referentiel\Entity\ModeFonctionnement;
use App\Referentiel\Entity\NatureTechnique;
use App\Referentiel\Entity\Niveau;
use App\Referentiel\Entity\OptionNiveau;
use App\Referentiel\Entity\Ordre;
use App\Referentiel\Entity\RaisonNonFonctionnel;
use App\Referentiel\Entity\Referentiel;
use App\Referentiel\Entity\Regime;
use App\Referentiel\Entity\Region;
use App\Referentiel\Entity\SousSysteme;
use App\Referentiel\Entity\Specialite;
use App\Referentiel\Entity\StatutEtablissement;
use App\Referentiel\Entity\TypeEnseignement;
use App\Referentiel\Entity\TypeExtension;
use App\Referentiel\Entity\Zone;
use App\Referentiel\Secteur;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Valeurs proposées par un filtre, lues en direct : une spécialité ajoutée se filtre aussitôt (RG-100). */
final readonly class Valeurs
{
    private const string DIVERSE = 'liste_diverse:';
    private const array TABLES = [
        'arrondissement' => Arrondissement::class, 'branche' => Branche::class, 'cycle' => Cycle::class, 'departement' => Departement::class,
        'direction' => Direction::class, 'famille_niveau' => FamilleNiveau::class, 'mode_fonctionnement' => ModeFonctionnement::class,
        'nature_technique' => NatureTechnique::class, 'niveau' => Niveau::class, 'option_niveau' => OptionNiveau::class, 'ordre' => Ordre::class,
        'raison_non_fonctionnel' => RaisonNonFonctionnel::class, 'regime' => Regime::class, 'region' => Region::class,
        'sous_systeme' => SousSysteme::class, 'specialite' => Specialite::class, 'statut_etablissement' => StatutEtablissement::class,
        'type_enseignement' => TypeEnseignement::class, 'type_extension' => TypeExtension::class, 'zone' => Zone::class,
    ];
    /** Rangées par nom, pas par rang : on y cherche un lieu. */
    private const array PAR_NOM = [Region::class, Departement::class, Arrondissement::class];

    public function __construct(private EntityManagerInterface $em, private Libelleur $libelleur, private TranslatorInterface $traducteur)
    {
    }

    /** @return list<array{code: string, libelle: string, groupe: string|null}> éléments désactivés compris : des fiches les portent encore */
    public function proposer(string $liste): array
    {
        $fixes = self::fixes($liste);
        if (null !== $fixes) {
            return array_map(fn (string $code): array => ['code' => $code, 'libelle' => $this->traducteur->trans("filtre.valeur.$liste.$code"), 'groupe' => null], $fixes);
        }

        return array_map(fn (Referentiel $e): array => [
            'code' => $e->getCode(),
            'libelle' => $e instanceof Specialite ? $e->acronymeFr.' : '.$this->libelleur->libelle($e) : $this->libelleur->libelle($e),
            'groupe' => $this->groupe($e),
        ], $this->elements($liste));
    }

    /** @return class-string<Referentiel>|null absente : liste fixe */
    public function table(string $liste): ?string
    {
        return str_starts_with($liste, self::DIVERSE) ? ListeDiverse::class : self::TABLES[$liste] ?? null;
    }

    /** @return array<array-key, Referentiel|string> identifiant => élément, ou code => libellé pour une liste fixe */
    public function tous(string $liste): array
    {
        $fixes = self::fixes($liste);
        if (null !== $fixes) {
            return array_combine($fixes, array_map(fn (string $code): string => $this->traducteur->trans("filtre.valeur.$liste.$code"), $fixes));
        }
        $elements = [];
        foreach ($this->elements($liste) as $element) {
            $elements[(int) $element->getId()] = $element;
        }

        return $elements;
    }

    /**
     * @param list<string> $codes
     *
     * @return array<string, int|string> code reconnu => identifiant ; le code lui-même pour une liste fixe
     */
    public function identifier(string $liste, array $codes): array
    {
        $fixes = self::fixes($liste);
        if (null !== $fixes) {
            $connus = array_values(array_intersect($codes, $fixes));

            return array_combine($connus, $connus);
        }
        $trouves = [];
        foreach ($this->elements($liste, $codes) as $element) {
            $trouves[$element->getCode()] = (int) $element->getId();
        }

        return $trouves;
    }

    /** @return list<string>|null */
    private static function fixes(string $liste): ?array
    {
        return match ($liste) {
            'secteur' => array_column(Secteur::cases(), 'value'),
            'statut_dossier' => array_column(StatutDossier::cases(), 'value'),
            'type_personne' => array_column(TypePersonne::cases(), 'value'),
            'sexe' => array_column(Sexe::cases(), 'value'),
            'position' => ['AUCUNE', 'EN_ATTENTE', 'VALIDEE'],
            'completude' => array_keys(ExpressionCompletude::manquants()),
            default => null,
        };
    }

    /**
     * @param list<string>|null $codes
     *
     * @return list<Referentiel>
     */
    private function elements(string $liste, ?array $codes = null): array
    {
        $criteres = null === $codes ? [] : ['code' => $codes];
        if (str_starts_with($liste, self::DIVERSE)) {
            return $this->em->getRepository(ListeDiverse::class)->findBy([...$criteres, 'liste' => substr($liste, \strlen(self::DIVERSE))], ['rang' => 'ASC', 'id' => 'ASC']);
        }
        $classe = self::TABLES[$liste] ?? throw new \LogicException("Liste inconnue : $liste");

        return $this->em->getRepository($classe)->findBy($criteres, \in_array($classe, self::PAR_NOM, true) ? ['libelleFr' => 'ASC', 'id' => 'ASC'] : ['rang' => 'ASC', 'id' => 'ASC']);
    }

    private function groupe(Referentiel $element): ?string
    {
        $parent = match (true) {
            $element instanceof Arrondissement => $element->departement,
            $element instanceof Departement => $element->region,
            $element instanceof Niveau => $element->familleNiveau,
            $element instanceof OptionNiveau => $element->getNiveau() ?? $element->getFamilleNiveau(),
            default => null,
        };

        return null === $parent ? null : $this->libelleur->libelle($parent);
    }
}

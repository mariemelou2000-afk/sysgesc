<?php

declare(strict_types=1);

namespace App\Immatriculation;

use App\Codification\ComposantesMatricule;
use App\Codification\Entity\CodificationVersion;
use App\Codification\Entity\SequenceMatricule;
use App\Codification\MatriculeCompose;
use App\Codification\ReglesCodeType;
use App\Codification\Sequence;
use App\Commun\Calendrier;
use App\Commun\Erreur\ErreurMetier;
use App\Commun\Langue\Libelleur;
use App\Commun\Saisie\Controles;
use App\Etablissement\Entity\Acte;
use App\Etablissement\Entity\Etablissement;
use App\Referentiel\Entity\NatureTechnique;
use App\Referentiel\Entity\Referentiel;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Génère le matricule une seule fois (US-041, docs/06 §4). Appelé par Validation, qui tient le verrou de la
 * séquence. Aucun objet n'est modifié avant la dernière vérification : un refus ne laisse rien à enregistrer.
 */
final readonly class GenerationMatricule
{
    public function __construct(
        private EntityManagerInterface $em,
        private Sequence $sequence,
        private ReglesCodeType $regles,
        private Calendrier $calendrier,
        private Libelleur $libelleur,
        private AlertesSequence $alertes,
        private Controles $controles,
    ) {
    }

    /** @param int|null $annee corrigée par le validateur ; vide : celle de l'arrêté d'ouverture */
    public function generer(Etablissement $e, ?int $annee): void
    {
        $this->exigerSansMatricule($e);
        $sequence = $this->sequence->verrouiller(); // E07
        $numero = $sequence->getDerniereValeur() + 1;
        if ($numero > SequenceMatricule::MAXIMUM) {
            throw new ErreurMetier(AlertesSequence::EPUISEE, ['maximum' => SequenceMatricule::MAXIMUM], 409);
        }
        if ($this->em->getRepository(Etablissement::class)->count(['numeroOrdre' => $numero]) > 0) {
            throw new ErreurMetier(AlertesSequence::INCOHERENTE, ['numero' => $numero], 409);
        }
        $compose = $this->composer($e, $annee ?? $this->anneeOuverture($e), $numero);

        $sequence->attribuer($numero);
        $e->immatriculer($compose, $this->calendrier->aujourdhui());
        $this->em->flush();
        $this->alertes->surveiller($numero);
    }

    /** Calcule sans rien écrire. Le dossier doit être complet, sauf pour ce que relève obstacles(). */
    public function composer(Etablissement $e, ?int $annee, int $numero): MatriculeCompose
    {
        // Les codes ont pu changer depuis le début de la requête.
        foreach ([$e->arrondissement, $e->arrondissement?->departement, $e->arrondissement?->departement->region, $e->getOrdre(), $e->sousSysteme, $e->modeFonctionnement, $e->cycle] as $element) {
            if (null !== $element) {
                $this->em->refresh($element);
            }
        }
        $refus = $this->obstacles($e, $annee)[0] ?? null;
        if (null !== $refus) {
            throw $refus;
        }
        $regle = $this->regles->trouver($e->getTypeEnseignement(), $e->getNatures());
        if (null === $regle || null === $annee || null === $e->arrondissement?->codeMatricule || null === $e->sousSysteme || null === $e->modeFonctionnement || null === $e->cycle) {
            throw new \LogicException('Dossier incomplet : le contrôler avant de calculer le matricule.');
        }
        $composantes = new ComposantesMatricule(
            $e->arrondissement->codeMatricule, $e->getOrdre()->codeMatricule, $regle->codeMatricule, $e->sousSysteme->codeMatricule,
            $e->modeFonctionnement->codeMatricule, $e->cycle->codeMatricule, $numero, $annee,
        );
        $version = $this->em->getRepository(CodificationVersion::class)->findOneBy([], ['numero' => 'DESC']);
        $departement = $e->arrondissement->departement;

        return new MatriculeCompose($composantes->matricule(), $numero, $annee, [
            'region' => self::figer($departement->region, $departement->region->codeMatricule),
            'departement' => self::figer($departement, $departement->codeMatricule),
            'arrondissement' => self::figer($e->arrondissement, $composantes->localisation),
            'ordre' => self::figer($e->getOrdre(), $composantes->ordre),
            'type' => [
                ...self::figer($e->getTypeEnseignement(), $composantes->type),
                'regle' => $regle->getSignatureNatures(),
                'natures' => array_map(static fn (NatureTechnique $n): string => $n->getCode(), $e->getNatures()),
            ],
            'sous_systeme' => self::figer($e->sousSysteme, $composantes->sousSysteme),
            'mode' => self::figer($e->modeFonctionnement, $composantes->mode),
            'cycles' => self::figer($e->cycle, $composantes->cycles),
            'numero_ordre' => $numero,
            'annee' => ['annee' => $annee, 'code' => ComposantesMatricule::codeAnnee($annee)],
            'genere_le' => $this->calendrier->maintenant()->format(\DATE_ATOM),
            'version_codification' => $version?->getNumero() ?? 0,
        ], $version);
    }

    /** Année saisie : de 1900 à l'année suivante (docs/12, 27/12/2026). */
    public function exigerAnnee(?int $annee): void
    {
        $maximum = (int) $this->calendrier->aujourdhui()->format('Y') + 1;
        if (null !== $annee && ($annee < ComposantesMatricule::PREMIERE_ANNEE || $annee > $maximum)) {
            $controle = $this->controles->ouvrir();
            $controle->refuser('annee', 'dossier.annee', ['{{ minimum }}' => (string) ComposantesMatricule::PREMIERE_ANNEE, '{{ maximum }}' => (string) $maximum]);
            $controle->terminer($annee);
        }
    }

    /** E04 : un matricule est définitif. */
    public function exigerSansMatricule(Etablissement $e): void
    {
        if (null !== $e->getMatricule()) {
            throw new ErreurMetier('matricule.deja_genere', ['matricule' => $e->getMatricule()], 409);
        }
    }

    /**
     * Ce qui empêche de coder ce dossier : codes absents (E01, E02) ou année sans code. Signalé dès la saisie.
     *
     * @return list<ErreurMetier>
     */
    public function obstacles(Etablissement $e, ?int $annee): array
    {
        $obstacles = [];
        $type = $e->getTypeEnseignement();
        if ((!$type->necessiteNatures || [] !== $e->getNatures()) && null === $this->regles->trouver($type, $e->getNatures())) {
            $natures = ReglesCodeType::signature($e->getNatures());
            $obstacles[] = new ErreurMetier('matricule.sans_code_type', ['type' => $this->libelleur->libelle($type), 'natures' => '' === $natures ? $type->getCode() : $natures], 409);
        }
        if (null !== $e->arrondissement && null === $e->arrondissement->codeMatricule) {
            $obstacles[] = new ErreurMetier('matricule.sans_code_arrondissement', ['arrondissement' => $this->libelleur->libelle($e->arrondissement)], 409);
        }
        if (null !== $annee && ($annee < ComposantesMatricule::PREMIERE_ANNEE || $annee > ComposantesMatricule::DERNIERE_ANNEE)) {
            $obstacles[] = new ErreurMetier('matricule.annee_sans_code', ['annee' => $annee, 'minimum' => ComposantesMatricule::PREMIERE_ANNEE], 409);
        }

        return $obstacles;
    }

    public function anneeOuverture(Etablissement $e): ?int
    {
        $ouverture = $this->em->getRepository(Acte::class)->findOneBy(['etablissement' => $e, 'unicite' => Acte::OUVERTURE]);

        return null === $ouverture ? null : (int) $ouverture->getDateActe()->format('Y');
    }

    /** @return array{code: string, code_matricule: string|null, libelle_fr: string, libelle_en: string|null} */
    private static function figer(Referentiel $element, ?string $codeMatricule): array
    {
        return ['code' => $element->getCode(), 'code_matricule' => $codeMatricule, 'libelle_fr' => $element->getLibelleFr(), 'libelle_en' => $element->getLibelleEn()];
    }
}

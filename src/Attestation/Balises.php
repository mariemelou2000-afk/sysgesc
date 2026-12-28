<?php

declare(strict_types=1);

namespace App\Attestation;

use App\Attestation\Entity\Attestation;
use App\Commun\Langue\Langue;
use App\Commun\Langue\Libelleur;
use App\Etablissement\Entity\Acte;
use App\Etablissement\Entity\Etablissement;
use App\Etablissement\Entity\Fondateur;
use App\Referentiel\Entity\NatureTechnique;
use App\Referentiel\Entity\Referentiel;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Valeur de chaque balise du gabarit (docs/09 §3). Le document est toujours bilingue. */
final readonly class Balises
{
    public const string QR = 'QR';
    private const int CASES = 20;
    /** Sans elles, l'attestation ne se rattache plus à l'établissement ou ne se vérifie plus. */
    public const array INDISPENSABLES = [self::QR, 'ETAB_NOM', 'MATRICULE_C01', 'NUMERO_ATTESTATION'];
    private const array SIMPLES = [
        'ENTETE_DIRECTION_FR', 'ENTETE_DIRECTION_EN', 'ENTETE_SOUS_DIRECTION_FR', 'ENTETE_SOUS_DIRECTION_EN', 'ENTETE_SERVICE_FR', 'ENTETE_SERVICE_EN',
        'NUMERO_ATTESTATION', 'ETAB_NOM', 'CREATION_REF', 'CREATION_DATE', 'OUVERTURE_REF', 'OUVERTURE_DATE', 'CYCLES_FR', 'CYCLES_EN',
        'TYPE_ENSEIGNEMENT_FR', 'TYPE_ENSEIGNEMENT_EN', 'SOUS_SYSTEME_FR', 'SOUS_SYSTEME_EN', 'ORDRE_FR', 'ORDRE_EN', 'MODE_FR', 'MODE_EN', 'REGIME_FR', 'REGIME_EN',
        'VILLE', 'CHEFFERIE', 'ARRONDISSEMENT', 'DEPARTEMENT', 'REGION', 'FONDATEUR', 'RN_NUMERO', 'RN_DATE', 'MATRICULE', 'VILLE_EMISSION', 'DATE_EMISSION', self::QR,
    ];
    /** À compléter à la main sur le document imprimé. */
    private const string DATE_VIDE = '____/____/______';

    public function __construct(
        private EntityManagerInterface $em,
        private Entete $entete,
        private Libelleur $libelleur,
        private TranslatorInterface $traducteur,
    ) {
    }

    /** @return list<string> toutes les balises permises dans un gabarit */
    public static function connues(): array
    {
        return [...self::SIMPLES, ...array_map(self::caseMatricule(...), range(1, self::CASES))];
    }

    /** @return array<string, string> tout sauf le QR code */
    public function valeurs(Attestation $attestation): array
    {
        $e = $attestation->getEtablissement();
        $matricule = (string) $e->getMatricule();
        $valeurs = [
            ...$this->entete->balises($e, $attestation->getUnite()),
            'NUMERO_ATTESTATION' => $attestation->getNumeroAttestation(),
            'ETAB_NOM' => $e->getNom(),
            ...$this->acte($e, Acte::CREATION),
            ...$this->acte($e, Acte::OUVERTURE),
            ...$this->bilingue('CYCLES', $e->cycle),
            'TYPE_ENSEIGNEMENT_FR' => $this->type($e, Langue::Francais),
            'TYPE_ENSEIGNEMENT_EN' => $this->type($e, Langue::Anglais),
            ...$this->bilingue('SOUS_SYSTEME', $e->sousSysteme),
            ...$this->bilingue('ORDRE', $e->getOrdre()),
            ...$this->bilingue('MODE', $e->modeFonctionnement),
            ...$this->bilingue('REGIME', $e->regime),
            'VILLE' => (string) $e->ville,
            'CHEFFERIE' => (string) $e->chefferie,
            'ARRONDISSEMENT' => (string) $e->arrondissement?->getLibelleFr(),
            'DEPARTEMENT' => (string) $e->arrondissement?->departement->getLibelleFr(),
            'REGION' => (string) $e->arrondissement?->departement->region->getLibelleFr(),
            'FONDATEUR' => $this->fondateur($e),
            'RN_NUMERO' => (string) $e->getNumeroRn(),
            'RN_DATE' => self::date($e->getDateRn()),
            'MATRICULE' => $matricule,
            'VILLE_EMISSION' => $attestation->getVilleEmission(),
            'DATE_EMISSION' => self::date($attestation->getDateAttestation()),
        ];
        for ($rang = 1; $rang <= self::CASES; ++$rang) {
            $valeurs[self::caseMatricule($rang)] = $matricule[$rang - 1] ?? '';
        }

        return $valeurs;
    }

    /**
     * Ce que le document affirme de l'établissement, hors matricule. Les éléments de liste comptent par leur identifiant :
     * corriger un libellé ne rend pas les documents déjà imprimés inexacts.
     *
     * @return array<string, string>
     */
    public function donnees(Etablissement $e): array
    {
        $natures = array_map(static fn (NatureTechnique $n): string => (string) $n->getId(), $e->getNatures());
        sort($natures);

        return [
            'nom' => $e->getNom(),
            'creation' => implode(' ', $this->acte($e, Acte::CREATION)),
            'ouverture' => implode(' ', $this->acte($e, Acte::OUVERTURE)),
            'cycle' => (string) $e->cycle?->getId(),
            'type_enseignement' => implode(' ', [(string) $e->getTypeEnseignement()->getId(), ...$natures]),
            'sous_systeme' => (string) $e->sousSysteme?->getId(),
            'ordre' => (string) $e->getOrdre()->getId(),
            'mode_fonctionnement' => (string) $e->modeFonctionnement?->getId(),
            'regime' => (string) $e->regime?->getId(),
            'ville' => (string) $e->ville,
            'chefferie' => (string) $e->chefferie,
            'arrondissement' => (string) $e->arrondissement?->getId(),
            'fondateur' => $this->fondateur($e),
            'rn' => $e->getNumeroRn().' '.self::date($e->getDateRn()),
        ];
    }

    private function fondateur(Etablissement $e): string
    {
        $fondateur = $this->em->getRepository(Fondateur::class)->findOneBy(['etablissement' => $e]);

        return $fondateur?->getNom() ?? $fondateur?->getRaisonSociale() ?? '';
    }

    /** @return array<string, string> */
    private function acte(Etablissement $e, string $type): array
    {
        $acte = $this->em->getRepository(Acte::class)->findOneBy(['etablissement' => $e, 'unicite' => $type]);

        return ["{$type}_REF" => (string) $acte?->getReference(), "{$type}_DATE" => self::date($acte?->getDateActe())];
    }

    /** @return array<string, string> */
    private function bilingue(string $balise, ?Referentiel $element): array
    {
        return [
            "{$balise}_FR" => null === $element ? '' : $this->libelleur->libelle($element, Langue::Francais),
            "{$balise}_EN" => null === $element ? '' : $this->libelleur->libelle($element, Langue::Anglais),
        ];
    }

    /** « Enseignement technique commercial » (docs/09 §6). */
    private function type(Etablissement $e, Langue $langue): string
    {
        $type = $this->libelleur->libelle($e->getTypeEnseignement(), $langue);
        if ([] === $e->getNatures()) {
            return $type;
        }
        $natures = array_map(fn (NatureTechnique $n): string => mb_strtolower($this->libelleur->libelle($n, $langue)), $e->getNatures());

        return $this->traducteur->trans('attestation.type_et_natures', ['%type%' => $type, '%natures%' => implode(', ', $natures)], locale: $langue->value);
    }

    private static function date(?\DateTimeImmutable $date): string
    {
        return $date?->format('d/m/Y') ?? self::DATE_VIDE;
    }

    private static function caseMatricule(int $rang): string
    {
        return \sprintf('MATRICULE_C%02d', $rang);
    }
}

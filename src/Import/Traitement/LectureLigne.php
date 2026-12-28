<?php

declare(strict_types=1);

namespace App\Import\Traitement;

use App\Codification\DecodeurMatricule;
use App\Commun\Normalisation;
use App\Etablissement\Sexe;
use App\Etablissement\TypePersonne;
use App\Import\Modele\Colonne;
use App\Import\Rapprochement\Element;
use App\Import\Rapprochement\IndexListes;
use App\Import\Rapprochement\Resultat;

/**
 * Comprend une ligne sans rien lire en base (docs/08 §4, étapes 1 à 4). Bloquant : ce que fixe docs/12 du 28/12/2026 ;
 * une donnée secondaire illisible n'est pas reprise, avec un avertissement.
 */
final readonly class LectureLigne
{
    public const int MATRICULE_MAXIMUM = 20;
    /** Tailles des colonnes en base. */
    private const array LONGUEURS = [
        'nom' => 255, 'ref_creation' => 150, 'ref_ouverture' => 150, 'ref_transformation' => 150, 'ville' => 150, 'chefferie' => 150, 'adresse' => 500,
        'fondateur_nom' => 200, 'fondateur_profession' => 150, 'chef_nom' => 200, 'numero_rn' => 20, 'raison_non_fonctionnel' => 500,
    ];
    private const array TEXTES = [Colonne::Ville, Colonne::Chefferie, Colonne::Adresse, Colonne::NumeroRn, Colonne::FondateurNom, Colonne::FondateurProfession, Colonne::ChefNom];
    private const array ACTES = [
        'creation' => [Colonne::RefCreation, Colonne::DateCreation], 'ouverture' => [Colonne::RefOuverture, Colonne::DateOuverture],
        'transformation' => [Colonne::RefTransformation, Colonne::DateTransformation],
    ];
    /** Code de la raison qui s'accompagne d'un texte (RG-21). */
    private const string AUTRE = 'AUTRE';
    /** Ces deux listes sont fixées dans le code (docs/12, 27/12/2026). */
    private const array PERSONNES = [
        'PHYSIQUE' => TypePersonne::Physique, 'PERSONNE PHYSIQUE' => TypePersonne::Physique, 'INDIVIDUAL' => TypePersonne::Physique,
        'MORALE' => TypePersonne::Morale, 'PERSONNE MORALE' => TypePersonne::Morale, 'ORGANISATION' => TypePersonne::Morale, 'ORGANIZATION' => TypePersonne::Morale,
    ];
    private const array SEXES = [
        'F' => Sexe::Feminin, 'FEMININ' => Sexe::Feminin, 'FEMALE' => Sexe::Feminin, 'FEMME' => Sexe::Feminin,
        'M' => Sexe::Masculin, 'MASCULIN' => Sexe::Masculin, 'MALE' => Sexe::Masculin, 'HOMME' => Sexe::Masculin,
    ];

    /** @param array{latitude: array{float, float}, longitude: array{float, float}} $emprise */
    public function __construct(private IndexListes $index, private DecodeurMatricule $decodeur, private \DateTimeImmutable $aujourdhui, private array $emprise)
    {
    }

    /** @param array<string, string> $valeurs cellules remplies, par colonne du modèle */
    public function lire(array $valeurs): DonneesLigne
    {
        $d = new DonneesLigne();
        $this->matricule($d, $valeurs);
        $d->nom = $this->texte($d, $valeurs, Colonne::Nom);
        if (null === $d->nom && !isset($valeurs[Colonne::Nom->value])) {
            $d->refuser('requis', Colonne::Nom);
        }
        foreach ([Colonne::Ordre, Colonne::TypeEnseignement, Colonne::Branche, Colonne::SousSysteme, Colonne::Cycles, Colonne::ModeFonctionnement, Colonne::Regime, Colonne::Zone, Colonne::Statut, Colonne::DirectionCreation] as $colonne) {
            $this->choisir($d, $valeurs, $colonne);
        }
        foreach ([Colonne::Ordre, Colonne::TypeEnseignement] as $colonne) {
            if (!isset($valeurs[$colonne->value])) {
                $d->refuser('requis', $colonne);
            }
        }
        $this->natures($d, $valeurs[Colonne::NaturesTechniques->value] ?? '');
        $this->geographie($d, $valeurs);
        $this->raison($d, $valeurs);
        foreach (self::TEXTES as $colonne) {
            $texte = $this->texte($d, $valeurs, $colonne);
            if (null !== $texte) {
                $d->textes[$colonne->value] = $texte;
            }
        }
        $this->contacts($d, $valeurs);
        $this->actes($d, $valeurs);
        $this->position($d, $valeurs);
        $this->personnes($d, $valeurs);
        $d->dateStatut = $this->date($d, $valeurs, Colonne::DateStatut);
        $d->dateRn = $this->date($d, $valeurs, Colonne::DateRn);

        return $d;
    }

    /** @param array<string, string> $valeurs */
    private function matricule(DonneesLigne $d, array $valeurs): void
    {
        $matricule = $valeurs[Colonne::Matricule->value] ?? null;
        if (null === $matricule) {
            $d->refuser('requis', Colonne::Matricule);
        } elseif (mb_strlen($matricule) > self::MATRICULE_MAXIMUM) {
            $d->refuser('trop_long', Colonne::Matricule, ['maximum' => self::MATRICULE_MAXIMUM]);
        } else {
            $d->matricule = $this->decodeur->decoder($matricule);
        }
    }

    /** @param array<string, string> $valeurs */
    private function choisir(DonneesLigne $d, array $valeurs, Colonne $colonne): void
    {
        $valeur = $valeurs[$colonne->value] ?? null;
        $element = null === $valeur ? null : $this->rapprocher($d, $colonne, $valeur);
        if (null !== $element) {
            $d->elements[$colonne->value] = $element;
        }
    }

    private function rapprocher(DonneesLigne $d, Colonne $colonne, string $valeur): ?Element
    {
        $resultat = $this->index->trouver((string) $colonne->liste(), $valeur);
        if (null === $resultat->element) {
            $this->inconnue($d, $colonne, $valeur, $resultat);
        }

        return $resultat->element;
    }

    private function inconnue(DonneesLigne $d, Colonne $colonne, string $valeur, Resultat $resultat, bool $bloquante = true): void
    {
        $cle = match (true) {
            $resultat->ambigu => 'valeur_ambigue',
            [] === $resultat->propositions => 'valeur_inconnue',
            $resultat->complet => 'valeur_hors_liste',
            default => 'valeur_proche',
        };
        $parametres = ['valeur' => mb_substr($valeur, 0, 100)] + ([] === $resultat->propositions ? [] : ['propositions' => $resultat->enTexte()]);
        $bloquante ? $d->refuser($cle, $colonne, $parametres) : $d->avertir($cle, $colonne, $parametres);
    }

    private function natures(DonneesLigne $d, string $valeur): void
    {
        foreach (preg_split('/[;+,\/|]/', $valeur) ?: [] as $morceau) {
            $morceau = trim($morceau);
            $nature = '' === $morceau ? null : $this->rapprocher($d, Colonne::NaturesTechniques, $morceau);
            if (null !== $nature && !\in_array($nature, $d->natures, true)) {
                $d->natures[] = $nature;
            }
        }
    }

    /**
     * L'arrondissement suffit (RG-30) ; la région et le département lèvent les homonymes et servent de contrôle.
     *
     * @param array<string, string> $valeurs
     */
    private function geographie(DonneesLigne $d, array $valeurs): void
    {
        $parents = [];
        foreach ([Colonne::Region, Colonne::Departement] as $colonne) {
            $valeur = $valeurs[$colonne->value] ?? null;
            $resultat = null === $valeur ? null : $this->index->trouver((string) $colonne->liste(), $valeur);
            if (null !== $valeur && null === $resultat->element) {
                $this->inconnue($d, $colonne, $valeur, $resultat, bloquante: false);
            }
            $parents[$colonne->value] = $resultat?->element;
        }
        $valeur = $valeurs[Colonne::Arrondissement->value] ?? null;
        if (null === $valeur) {
            return;
        }
        [$region, $departement] = [$parents[Colonne::Region->value], $parents[Colonne::Departement->value]];
        $resultat = $this->index->arrondissement($valeur, $departement, $region);
        $arrondissement = $resultat->element;
        if (null === $arrondissement) {
            $this->inconnue($d, Colonne::Arrondissement, $valeur, $resultat);

            return;
        }
        $d->elements[Colonne::Arrondissement->value] = $arrondissement;
        foreach ([[Colonne::Region, $region, $arrondissement->region], [Colonne::Departement, $departement, $arrondissement->departement]] as [$colonne, $lu, $reel]) {
            if (null !== $lu && $lu->code !== $reel) {
                $vrai = null === $reel ? null : $this->index->parCode((string) $colonne->liste(), $reel);
                $d->avertir('geographie', $colonne, ['valeur' => $valeurs[$colonne->value] ?? '', 'arrondissement' => $arrondissement->libelleFr, 'retenu' => $vrai->libelleFr ?? '']);
            }
        }
    }

    /** @param array<string, string> $valeurs */
    private function raison(DonneesLigne $d, array $valeurs): void
    {
        $valeur = $this->texte($d, $valeurs, Colonne::RaisonNonFonctionnel);
        if (null === $valeur) {
            return;
        }
        $raison = $this->index->trouver('raison_non_fonctionnel', $valeur)->element;
        $autre = $this->index->parCode('raison_non_fonctionnel', self::AUTRE);
        if (null === $raison && null !== $autre) {
            $d->avertir('raison_libre', Colonne::RaisonNonFonctionnel, ['valeur' => mb_substr($valeur, 0, 100), 'raison' => ['fr' => $autre->libelleFr, 'en' => $autre->libelleEn]]);
        }
        $raison ??= $autre;
        if (null === $raison) {
            $this->rapprocher($d, Colonne::RaisonNonFonctionnel, $valeur);

            return;
        }
        $d->elements[Colonne::RaisonNonFonctionnel->value] = $raison;
        $d->raisonAutre = self::AUTRE === $raison->code ? $valeur : null;
    }

    /** @param array<string, string> $valeurs */
    private function contacts(DonneesLigne $d, array $valeurs): void
    {
        foreach ([Colonne::Telephone, Colonne::FondateurTelephone, Colonne::ChefTelephone] as $colonne) {
            $valeur = $valeurs[$colonne->value] ?? null;
            // Même règle qu'à la saisie, une fois les points, tirets et parenthèses remplacés.
            $numero = trim((string) preg_replace('/[\s.()\-]+/', ' ', (string) $valeur));
            $this->siValide($d, $colonne, $valeur, 1 === preg_match('/^\+?[0-9 ]{6,29}$/D', $numero) ? $numero : null, 'telephone');
        }
        foreach ([Colonne::Email, Colonne::FondateurEmail, Colonne::ChefEmail] as $colonne) {
            $valeur = $valeurs[$colonne->value] ?? null;
            $adresse = filter_var(mb_strtolower((string) $valeur), \FILTER_VALIDATE_EMAIL);
            $this->siValide($d, $colonne, $valeur, false !== $adresse && \strlen($adresse) <= 180 ? $adresse : null, 'email');
        }
        $site = $valeurs[Colonne::SiteWeb->value] ?? null;
        $adresse = filter_var(1 === preg_match('#^https?://#i', (string) $site) ? $site : "http://$site", \FILTER_VALIDATE_URL);
        $this->siValide($d, Colonne::SiteWeb, $site, false !== $adresse && \strlen($adresse) <= 255 && str_contains($adresse, '.') ? $adresse : null, 'site');
    }

    private function siValide(DonneesLigne $d, Colonne $colonne, ?string $recu, ?string $valide, string $refus): void
    {
        if (null !== $recu && null !== $valide) {
            $d->textes[$colonne->value] = $valide;
        } elseif (null !== $recu) {
            $d->avertir($refus, $colonne, ['valeur' => mb_substr($recu, 0, 100)]);
        }
    }

    /** @param array<string, string> $valeurs */
    private function actes(DonneesLigne $d, array $valeurs): void
    {
        foreach (self::ACTES as $nom => [$colonneReference, $colonneDate]) {
            $reference = $this->texte($d, $valeurs, $colonneReference);
            $date = $this->date($d, $valeurs, $colonneDate);
            if (null !== $reference && null !== $date) {
                $d->actes[$nom] = ['reference' => $reference, 'date' => $date];
            } elseif (isset($valeurs[$colonneReference->value]) !== isset($valeurs[$colonneDate->value])) {
                // RG-02 : l'un sans l'autre ne s'enregistre pas.
                $d->avertir('acte_incomplet', isset($valeurs[$colonneDate->value]) ? $colonneReference : $colonneDate);
            }
        }
        // RG-06.
        if (isset($d->actes['creation'], $d->actes['ouverture']) && $d->actes['ouverture']['date'] < $d->actes['creation']['date']) {
            $d->refuser('ouverture_avant_creation', Colonne::DateOuverture);
        }
    }

    /** @param array<string, string> $valeurs */
    private function position(DonneesLigne $d, array $valeurs): void
    {
        $lus = [];
        foreach (['latitude' => Colonne::Latitude, 'longitude' => Colonne::Longitude] as $axe => $colonne) {
            $valeur = str_replace(',', '.', $valeurs[$colonne->value] ?? '');
            if (is_numeric($valeur) && (float) $valeur >= $this->emprise[$axe][0] && (float) $valeur <= $this->emprise[$axe][1]) {
                $lus[] = number_format((float) $valeur, 6, '.', '');
            }
        }
        if (2 === \count($lus)) {
            $d->position = [$lus[0], $lus[1]];
        } elseif (isset($valeurs[Colonne::Latitude->value]) || isset($valeurs[Colonne::Longitude->value])) {
            $d->avertir('position', Colonne::Latitude);
        }
    }

    /** @param array<string, string> $valeurs */
    private function personnes(DonneesLigne $d, array $valeurs): void
    {
        foreach ([[Colonne::FondateurType, self::PERSONNES], [Colonne::FondateurSexe, self::SEXES]] as [$colonne, $connus]) {
            $valeur = $valeurs[$colonne->value] ?? null;
            $lu = null === $valeur ? null : $connus[Normalisation::cle($valeur)] ?? null;
            if (null !== $valeur && null === $lu) {
                $d->refuser(Colonne::FondateurSexe === $colonne ? 'sexe' : 'type_personne', $colonne, ['valeur' => mb_substr($valeur, 0, 100)]);
            }
            $lu instanceof Sexe ? $d->fondateurSexe = $lu : $d->fondateurType = $lu ?? $d->fondateurType;
        }
        // Une nomination peut être enregistrée à l'avance (docs/12, 27/12/2026).
        $d->chefPriseFonction = $this->date($d, $valeurs, Colonne::ChefPriseFonction, future: true);
    }

    /** @param array<string, string> $valeurs */
    private function texte(DonneesLigne $d, array $valeurs, Colonne $colonne): ?string
    {
        $texte = $valeurs[$colonne->value] ?? null;
        if (null === $texte) {
            return null;
        }
        $maximum = self::LONGUEURS[$colonne->value] ?? throw new \LogicException("Taille inconnue : $colonne->value.");
        if (mb_strlen($texte) > $maximum) {
            $d->refuser('trop_long', $colonne, ['maximum' => $maximum]);

            return null;
        }
        if (Normalisation::estAbime($texte)) {
            $d->avertir('caracteres_perdus', $colonne, ['valeur' => mb_substr($texte, 0, 100)]);
        }

        return $texte;
    }

    /** @param array<string, string> $valeurs */
    private function date(DonneesLigne $d, array $valeurs, Colonne $colonne, bool $future = false): ?\DateTimeImmutable
    {
        $valeur = $valeurs[$colonne->value] ?? null;
        if (null === $valeur) {
            return null;
        }
        $date = null;
        if (1 === preg_match('#^(\d{1,2})[/.\-](\d{1,2})[/.\-](\d{4})$#', $valeur, $m)) {
            $date = [(int) $m[3], (int) $m[2], (int) $m[1]];
        } elseif (1 === preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $valeur, $m)) {
            $date = [(int) $m[1], (int) $m[2], (int) $m[3]];
        }
        // Avant 1800, c'est une faute de frappe, comme à la saisie.
        if (null === $date || $date[0] < 1800 || !checkdate($date[1], $date[2], $date[0])) {
            $d->refuser('date', $colonne, ['valeur' => mb_substr($valeur, 0, 100)]);

            return null;
        }
        $lue = new \DateTimeImmutable(\sprintf('%04d-%02d-%02d', ...$date), new \DateTimeZone('UTC'));
        if (!$future && $lue > $this->aujourdhui) {
            $d->refuser('date_future', $colonne, ['valeur' => $valeur]);

            return null;
        }

        return $lue;
    }
}

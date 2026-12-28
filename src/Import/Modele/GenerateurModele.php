<?php

declare(strict_types=1);

namespace App\Import\Modele;

use App\Commun\Langue\Langue;
use App\Etablissement\ChoixPermis;
use App\Import\Rapprochement\Listes;
use App\Referentiel\Entity\Arrondissement;
use App\Referentiel\Entity\Branche;
use App\Referentiel\Entity\Direction;
use App\Referentiel\Entity\Ordre;
use App\Referentiel\Entity\Referentiel;
use App\Referentiel\Entity\StatutEtablissement;
use App\Referentiel\Entity\TypeEnseignement;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Style\Protection;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Modèle d'import, construit à chaque téléchargement avec les listes du jour et le périmètre du compte
 * (US-050, docs/08 §3 bis). Aucune cellule n'est une formule.
 */
final readonly class GenerateurModele
{
    /** En-têtes, puis ligne d'exemple. */
    private const int PREMIERE_LIGNE = 3;
    private const string VERT = 'FF14532D';
    private const string GRIS = 'FF4B5563';
    private const array INSTRUCTIONS = ['etapes', 'obligatoires', 'dates', 'matricule', 'listes', 'natures', 'exemple', 'vides', 'reimport', 'erreurs'];

    public function __construct(
        private EntityManagerInterface $em,
        private ChoixPermis $choix,
        private TranslatorInterface $traducteur,
        #[Autowire(param: 'app.import.lignes_maximum')]
        private int $lignesMaximum,
    ) {
    }

    public function generer(Utilisateur $compte, Langue $langue): Spreadsheet
    {
        $listes = $this->listes($compte);
        $classeur = new Spreadsheet();
        $this->instructions($classeur->getActiveSheet(), $langue);
        $saisie = $classeur->createSheet()->setTitle($this->texte('modele.feuille.etablissements', $langue));
        $plages = $this->feuilleListes($classeur->createSheet(), $listes, $langue);
        $plages['arrondissement'] = $this->geographie($classeur->createSheet(), $listes['arrondissement'], $langue);
        $this->saisie($saisie, $listes, $plages, $langue);
        $this->version($classeur->createSheet());
        $classeur->setActiveSheetIndex(0);

        return $classeur;
    }

    /**
     * Listes actives ; types, ordres, branches et directions limités à ce que le compte peut enregistrer (RG-63).
     *
     * @return array<string, list<Referentiel>>
     */
    private function listes(Utilisateur $compte): array
    {
        $types = $this->choix->types($compte);
        $listes = [];
        foreach (Listes::CLASSES as $nom => $classe) {
            $elements = $this->em->getRepository($classe)->findBy(['actif' => true], ['rang' => 'ASC', 'id' => 'ASC']);
            $listes[$nom] = array_values(array_filter($elements, fn (Referentiel $e): bool => match (true) {
                $e instanceof TypeEnseignement => \in_array($e, $types, true),
                $e instanceof Ordre => array_any($types, fn (TypeEnseignement $t): bool => $this->choix->couvre($compte, $t->direction, $e->secteur)),
                $e instanceof Branche => \in_array($e->typeEnseignement, $types, true) && $this->choix->couvre($compte, $e->typeEnseignement->direction, null, $e),
                $e instanceof StatutEtablissement => $e->selectionnableCreation,
                // Origine d'un polyvalent : la DESG aussi peut l'être.
                $e instanceof Direction => array_any($types, static fn (TypeEnseignement $t): bool => TypeEnseignement::POLYVALENT === $t->getCode()),
                default => true,
            }));
        }
        if (!array_any($types, static fn (TypeEnseignement $t): bool => $t->necessiteNatures)) {
            $listes['nature_technique'] = [];
        }

        return $listes;
    }

    private function instructions(Worksheet $feuille, Langue $langue): void
    {
        $feuille->setTitle($this->texte('modele.feuille.instructions', $langue));
        $feuille->getColumnDimension('A')->setWidth(110);
        $ligne = 0;
        // D'abord dans la langue de l'utilisateur.
        foreach ([$langue, ...array_filter(Langue::cases(), static fn (Langue $l): bool => $l !== $langue)] as $l) {
            $ecrire = static function (string $texte) use ($feuille, &$ligne): string {
                $feuille->setCellValueExplicit('A'.++$ligne, $texte, DataType::TYPE_STRING)->getStyle("A$ligne")->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);

                return "A$ligne";
            };
            $feuille->getStyle($ecrire($this->texte('modele.titre', $l)))->getFont()->setBold(true)->setSize(16)->getColor()->setARGB(self::VERT);
            $ecrire($this->texte('modele.version', $l, ['%version%' => (string) VersionModele::COURANTE]));
            $obligatoires = implode(', ', array_map(fn (Colonne $c): string => $this->texte("colonne.$c->value", $l), array_filter(Colonne::cases(), static fn (Colonne $c): bool => $c->estAttendue())));
            foreach (self::INSTRUCTIONS as $sujet) {
                $feuille->getStyle($ecrire($this->texte("modele.instruction.$sujet.titre", $l)))->getFont()->setBold(true);
                $ecrire($this->texte("modele.instruction.$sujet.texte", $l, ['%colonnes%' => $obligatoires, '%maximum%' => (string) $this->lignesMaximum, '%exemple%' => VersionModele::EXEMPLES[$l->value]]));
            }
            $ligne += 2;
        }
        $feuille->getProtection()->setSheet(true);
    }

    /**
     * @param array<string, list<Referentiel>> $listes
     * @param array<string, string>            $plages liste => plage de ses libellés
     */
    private function saisie(Worksheet $feuille, array $listes, array $plages, Langue $langue): void
    {
        $derniere = Coordinate::stringFromColumnIndex(\count(Colonne::cases()));
        // Sur les colonnes entières : styler chaque cellule rendrait le fichier très lourd.
        $colonnes = $feuille->getStyle("A:$derniere");
        $colonnes->getProtection()->setLocked(Protection::PROTECTION_UNPROTECTED);
        $colonnes->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);

        foreach (Colonne::cases() as $rang => $colonne) {
            $lettre = Coordinate::stringFromColumnIndex($rang + 1);
            $entete = $feuille->setCellValueExplicit($lettre.'1', $this->entete($colonne), DataType::TYPE_STRING)->getStyle($lettre.'1');
            $entete->getFont()->setBold(true)->getColor()->setARGB('FFFFFFFF');
            $entete->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB($colonne->estAttendue() ? self::VERT : self::GRIS);
            $entete->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_CENTER);
            $entete->getProtection()->setLocked(Protection::PROTECTION_PROTECTED);
            $feuille->getColumnDimension($lettre)->setWidth(24);
            if ($colonne->estDate()) {
                $feuille->getStyle("$lettre:$lettre")->getNumberFormat()->setFormatCode('dd/mm/yyyy');
            }
            $exemple = $this->exemple($colonne, $listes, $langue);
            if ('' !== $exemple) {
                $feuille->setCellValueExplicit($lettre.'2', $exemple, DataType::TYPE_STRING);
            }
            $liste = $colonne->liste();
            $plage = null === $liste ? null : $plages[$liste] ?? null;
            if (null !== $plage) {
                $this->deroulante($feuille, $lettre, $plage, Colonne::NaturesTechniques !== $colonne, $langue);
            }
            foreach ([[Colonne::FondateurType, 'fondateur_type', ['PHYSIQUE', 'MORALE']], [Colonne::FondateurSexe, 'sexe', ['F', 'M']]] as [$fixe, $groupe, $codes]) {
                if ($fixe === $colonne) {
                    $this->deroulante($feuille, $lettre, '"'.implode(',', array_map(fn (string $c): string => $this->texte("$groupe.$c", $langue), $codes)).'"', true, $langue);
                }
            }
        }
        $feuille->getStyle("A2:{$derniere}2")->getFont()->setItalic(true)->getColor()->setARGB(self::GRIS);
        $feuille->getRowDimension(1)->setRowHeight(48);
        $feuille->freezePane('C2');
        // Sans mot de passe : évite seulement de casser les en-têtes par erreur.
        $feuille->getProtection()->setSheet(true)->setFormatCells(false)->setFormatColumns(false)->setFormatRows(false)->setInsertRows(false)->setDeleteRows(false)->setSort(false)->setAutoFilter(false);
    }

    private function deroulante(Worksheet $feuille, string $lettre, string $source, bool $stricte, Langue $langue): void
    {
        $regle = (new DataValidation())->setType(DataValidation::TYPE_LIST)->setFormula1($source)->setAllowBlank(true)->setShowDropDown(true)
            ->setErrorStyle(DataValidation::STYLE_WARNING)->setShowErrorMessage($stricte)
            ->setErrorTitle($this->texte('modele.liste.titre', $langue))->setError($this->texte('modele.liste.erreur', $langue));
        if (!$stricte) {
            $regle->setShowInputMessage(true)->setPrompt($this->texte('modele.liste.plusieurs', $langue));
        }
        $feuille->setDataValidation($lettre.'2:'.$lettre.($this->lignesMaximum + self::PREMIERE_LIGNE - 1), $regle);
    }

    /** @param array<string, list<Referentiel>> $listes */
    private function exemple(Colonne $colonne, array $listes, Langue $langue): string
    {
        $liste = $colonne->liste();
        if (null !== $liste) {
            // Raison et direction d'origine : seulement pour des cas particuliers.
            $premier = \in_array($colonne, [Colonne::RaisonNonFonctionnel, Colonne::DirectionCreation], true) ? null : $listes[$liste][0] ?? null;
            if ($premier instanceof Arrondissement || Colonne::Region === $colonne || Colonne::Departement === $colonne) {
                $a = $listes['arrondissement'][0] ?? null;
                $premier = $a instanceof Arrondissement ? match ($colonne) {
                    Colonne::Region => $a->departement->region, Colonne::Departement => $a->departement, default => $a,
                } : null;
            }

            return null === $premier ? '' : self::libelle($premier, $langue);
        }

        return match ($colonne) {
            Colonne::Matricule => VersionModele::EXEMPLES[$langue->value],
            Colonne::Nom => $this->texte('modele.exemple.nom', $langue),
            Colonne::RefCreation, Colonne::RefOuverture => $this->texte('modele.exemple.reference', $langue),
            Colonne::DateCreation => '15/03/1998',
            Colonne::DateOuverture, Colonne::DateStatut => '07/09/1998',
            Colonne::Telephone => '600000000',
            Colonne::FondateurType => $this->texte('fondateur_type.MORALE', $langue),
            default => '',
        };
    }

    /**
     * Trois colonnes par liste : code, français, anglais.
     *
     * @param array<string, list<Referentiel>> $listes
     *
     * @return array<string, string> plage des libellés, dans la langue du modèle
     */
    private function feuilleListes(Worksheet $feuille, array $listes, Langue $langue): array
    {
        $feuille->setTitle($this->texte('modele.feuille.listes', $langue));
        $plages = [];
        $rang = 1;
        foreach ($listes as $nom => $elements) {
            if ('arrondissement' === $nom || [] === $elements) {
                continue;
            }
            $feuille->setCellValueExplicit([$rang, 1], $this->traducteur->trans("referentiel.liste.$nom", locale: $langue->value), DataType::TYPE_STRING);
            foreach (['code', 'francais', 'anglais'] as $i => $titre) {
                $feuille->setCellValueExplicit([$rang + $i, 2], $this->texte("modele.colonne_liste.$titre", $langue), DataType::TYPE_STRING);
                $feuille->getColumnDimensionByColumn($rang + $i)->setWidth(26);
            }
            foreach ($elements as $i => $e) {
                foreach ([$e->getCode(), self::libelle($e, Langue::Francais), self::libelle($e, Langue::Anglais)] as $j => $valeur) {
                    $feuille->setCellValueExplicit([$rang + $j, $i + 3], $valeur, DataType::TYPE_STRING);
                }
            }
            $lettre = Coordinate::stringFromColumnIndex($rang + (Langue::Anglais === $langue ? 2 : 1));
            $plages[$nom] = self::plage($feuille, $lettre, 3, \count($elements) + 2);
            $rang += 3;
        }
        $feuille->getStyle('1:2')->getFont()->setBold(true);
        $feuille->freezePane('A3');
        $feuille->getProtection()->setSheet(true);

        return $plages;
    }

    /** @param list<Referentiel> $arrondissements */
    private function geographie(Worksheet $feuille, array $arrondissements, Langue $langue): string
    {
        $feuille->setTitle($this->texte('modele.feuille.geographie', $langue));
        foreach ([Colonne::Region, Colonne::Departement, Colonne::Arrondissement] as $i => $colonne) {
            $feuille->setCellValueExplicit([$i + 1, 1], $this->entete($colonne, false), DataType::TYPE_STRING);
            $feuille->getColumnDimensionByColumn($i + 1)->setWidth(30);
        }
        $ligne = 1;
        foreach ($arrondissements as $a) {
            \assert($a instanceof Arrondissement);
            ++$ligne;
            foreach ([$a->departement->region, $a->departement, $a] as $i => $element) {
                $feuille->setCellValueExplicit([$i + 1, $ligne], self::libelle($element, $langue), DataType::TYPE_STRING);
            }
        }
        $feuille->getStyle('1:1')->getFont()->setBold(true);
        $feuille->freezePane('A2');
        // Le filtre reste utilisable malgré la protection : il sert à chercher un arrondissement.
        $feuille->setAutoFilter('A1:C'.max(2, $ligne));
        $feuille->getProtection()->setSheet(true)->setAutoFilter(false);

        return self::plage($feuille, 'C', 2, max(2, $ligne));
    }

    private function version(Worksheet $feuille): void
    {
        $feuille->setTitle(VersionModele::FEUILLE)->setSheetState(Worksheet::SHEETSTATE_HIDDEN);
        $feuille->setCellValueExplicit('A1', VersionModele::SIGNATURE, DataType::TYPE_STRING);
        $feuille->setCellValueExplicit('B1', VersionModele::COURANTE, DataType::TYPE_NUMERIC);
    }

    /** « Nom / Name * ». */
    private function entete(Colonne $colonne, bool $marquer = true): string
    {
        $textes = array_unique(array_map(fn (Langue $l): string => $this->texte("colonne.$colonne->value", $l), Langue::cases()));

        return implode(' / ', $textes).($marquer && $colonne->estAttendue() ? ' *' : '');
    }

    private static function libelle(Referentiel $e, Langue $langue): string
    {
        $anglais = trim((string) $e->getLibelleEn());

        return Langue::Anglais === $langue && '' !== $anglais ? $anglais : $e->getLibelleFr();
    }

    private static function plage(Worksheet $feuille, string $lettre, int $debut, int $fin): string
    {
        return \sprintf("'%s'!$%s$%d:$%s$%d", str_replace("'", "''", $feuille->getTitle()), $lettre, $debut, $lettre, $fin);
    }

    /** @param array<string, string> $parametres */
    private function texte(string $cle, Langue $langue, array $parametres = []): string
    {
        return $this->traducteur->trans($cle, $parametres, 'import', $langue->value);
    }
}

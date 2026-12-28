<?php

declare(strict_types=1);

/*
 * Refait gabarit-provisoire.docx (docs/12, 27/12/2026) : php ressources/attestation/construire-gabarit-provisoire.php
 *
 * Limité aux textes cités dans docs/09. Aucun texte officiel n'est inventé : la mention « gabarit provisoire » reste
 * imprimée tant que le super-administrateur n'a pas déposé le modèle de sa direction.
 */
require dirname(__DIR__, 2).'/vendor/autoload.php';

use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Shared\Converter;
use PhpOffice\PhpWord\SimpleType\Jc;

$mm = static fn (float $valeur): int => (int) round(Converter::cmToTwip($valeur / 10));
$word = new PhpWord();
$word->setDefaultFontName('Times New Roman');
$word->setDefaultFontSize(10);
$word->setDefaultParagraphStyle(['spaceAfter' => 0]);
$page = $word->addSection(['paperSize' => 'A4', 'marginLeft' => $mm(15), 'marginRight' => $mm(15), 'marginTop' => $mm(12), 'marginBottom' => $mm(12)]);

$centre = ['alignment' => Jc::CENTER];
$entete = $page->addTable(['width' => 100 * 50, 'unit' => 'pct']);
$entete->addRow();
foreach ([
    'FR' => ['REPUBLIQUE DU CAMEROUN', 'Paix-Travail-Patrie', 'MINISTERE DES ENSEIGNEMENTS SECONDAIRES', 'SECRETARIAT GENERAL'],
    'EN' => ['REPUBLIC OF CAMEROON', 'Peace-Work-Fatherland', 'MINISTRY OF SECONDARY EDUCATION', 'SECRETARIAT GENERAL'],
] as $langue => [$pays, $devise, $ministere, $secretariat]) {
    $colonne = $entete->addCell($mm(90));
    $colonne->addText($pays, ['bold' => true], $centre);
    $colonne->addText($devise, ['italic' => true], $centre);
    foreach ([$ministere, $secretariat, '${ENTETE_DIRECTION_'.$langue.'}', '${ENTETE_SOUS_DIRECTION_'.$langue.'}', '${ENTETE_SERVICE_'.$langue.'}'] as $ligne) {
        $colonne->addText($ligne, ['size' => 9], $centre);
    }
}

$page->addTextBreak();
$page->addText('GABARIT PROVISOIRE : texte officiel à fournir / PROVISIONAL TEMPLATE: official text to be supplied', ['size' => 8, 'color' => 'B00020'], $centre);
$page->addText("ATTESTATION D'IMMATRICULATION", ['bold' => true, 'size' => 15], [...$centre, 'spaceBefore' => 120]);
$page->addText('${NUMERO_ATTESTATION}', ['bold' => true], [...$centre, 'spaceAfter' => 160]);
$page->addText('Décision n° 90/11/MINESEC/CAB du 21 mars 2011', ['italic' => true], [...$centre, 'spaceAfter' => 160]);

$trait = ['borderSize' => 4, 'borderColor' => '999999', 'cellMargin' => 60];
$corps = $page->addTable([...$trait, 'width' => 100 * 50, 'unit' => 'pct']);
$ligne = static function (string $fr, string $en, string ...$valeurs) use ($corps, $mm): void {
    $corps->addRow();
    $titre = $corps->addCell($mm(65));
    $titre->addText($fr, ['bold' => true]);
    $titre->addText($en, ['italic' => true, 'size' => 9]);
    $contenu = $corps->addCell($mm(115));
    foreach ($valeurs as $valeur) {
        $contenu->addText($valeur);
    }
};
$ligne("Nom de l'établissement", 'Name of the school', '${ETAB_NOM}');
$ligne('Arrêté de création', 'Creation order', '${CREATION_REF}, ${CREATION_DATE}');
$ligne("Arrêté d'ouverture", 'Opening order', '${OUVERTURE_REF}, ${OUVERTURE_DATE}');
$ligne("Cycles et type d'enseignement", 'Cycles and type of education', '${CYCLES_FR} — ${TYPE_ENSEIGNEMENT_FR}', '${CYCLES_EN} — ${TYPE_ENSEIGNEMENT_EN}');
$ligne('Sous-système', 'Subsystem', '${SOUS_SYSTEME_FR} / ${SOUS_SYSTEME_EN}');
$ligne("Ordre d'enseignement", 'Ownership', '${ORDRE_FR} / ${ORDRE_EN}');
$ligne('Mode de fonctionnement et régime', 'Mode of operation and boarding', '${MODE_FR}, ${REGIME_FR}', '${MODE_EN}, ${REGIME_EN}');
$ligne('Situé à', 'Located at', '${VILLE}, ${CHEFFERIE}', '${ARRONDISSEMENT}, ${DEPARTEMENT}, ${REGION}');
$ligne('Fondateur', 'Founder', '${FONDATEUR}');
$ligne('RN', 'RN', 'RN ${RN_NUMERO} du ${RN_DATE}');

$page->addText('Matricule / Registration number', ['bold' => true], [...$centre, 'spaceBefore' => 200, 'spaceAfter' => 60]);
$cases = $page->addTable(['borderSize' => 8, 'borderColor' => '000000', 'alignment' => Jc::CENTER, 'layout' => 'fixed']);
$cases->addRow($mm(9), ['exactHeight' => true]);
for ($rang = 1; $rang <= 20; ++$rang) {
    // Une petite taille : la balise est plus large que la case ; la valeur reprend la mise en forme.
    $cases->addCell($mm(8.5), ['valign' => 'center'])->addText(sprintf('${MATRICULE_C%02d}', $rang), ['bold' => true, 'size' => 12], $centre);
}

$page->addTextBreak();
$pied = $page->addTable(['width' => 100 * 50, 'unit' => 'pct']);
$pied->addRow();
$pied->addCell($mm(60))->addText('${QR}');
$signature = $pied->addCell($mm(120));
$signature->addText('${VILLE_EMISSION}, le ${DATE_EMISSION}', [], $centre);

$word->getDocInfo()->setTitle("Attestation d'immatriculation : gabarit provisoire");
$word->save(__DIR__.'/gabarit-provisoire.docx');

<?php

declare(strict_types=1);

namespace App\Attestation;

use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\ErrorCorrectionLevel;
use PhpOffice\PhpWord\Settings;
use PhpOffice\PhpWord\TemplateProcessor;
use Symfony\Component\Filesystem\Filesystem;

/** Remplit un gabarit Word. */
final readonly class DocumentWord
{
    /** Côté du QR code imprimé, en points : environ 3 cm. */
    private const string COTE_QR = '85pt';

    /** @return list<string> balises trouvées dans un gabarit */
    public static function balises(string $gabarit): array
    {
        $noms = array_map(
            // « ${QR:90:90} » précise une taille.
            static fn (string $balise): string => explode(':', $balise)[0],
            (new TemplateProcessor($gabarit))->getVariables(),
        );

        return array_values(array_unique($noms));
    }

    /**
     * @param array<string, string> $valeurs balise => texte
     *
     * @return string contenu du .docx
     */
    public static function remplir(string $gabarit, array $valeurs, string $adresseQr): string
    {
        $systeme = new Filesystem();
        $image = $systeme->tempnam(sys_get_temp_dir(), 'qr', '.png');
        $sortie = $systeme->tempnam(sys_get_temp_dir(), 'attestation', '.docx');
        $echappement = Settings::isOutputEscapingEnabled();
        try {
            $systeme->dumpFile($image, (new Builder(data: $adresseQr, errorCorrectionLevel: ErrorCorrectionLevel::Medium, size: 600, margin: 20))->build()->getString());
            // Sans échappement, un « & » dans un nom rendrait le document illisible.
            Settings::setOutputEscapingEnabled(true);
            $modele = new TemplateProcessor($gabarit);
            foreach ($valeurs as $balise => $texte) {
                $modele->setValue($balise, self::nettoyer($texte));
            }
            $modele->setImageValue(Balises::QR, ['path' => $image, 'width' => self::COTE_QR, 'height' => self::COTE_QR]);
            $modele->saveAs($sortie);

            return $systeme->readFile($sortie);
        } finally {
            Settings::setOutputEscapingEnabled($echappement);
            $systeme->remove([$image, $sortie]);
        }
    }

    /** Un nom ne doit ni contenir une balise, ni un caractère interdit en XML. */
    private static function nettoyer(string $texte): string
    {
        return str_replace('${', '$ {', (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $texte));
    }
}

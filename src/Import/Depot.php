<?php

declare(strict_types=1);

namespace App\Import;

use App\Audit\ActionAudit;
use App\Audit\Journal;
use App\Commun\Calendrier;
use App\Commun\Erreur\ErreurMetier;
use App\Commun\Saisie\Controle;
use App\Commun\Saisie\Controles;
use App\Fichier\Stockage;
use App\Import\Entity\ImportLot;
use App\Import\Lecture\Entetes;
use App\Import\Lecture\FichierIllisible;
use App\Import\Lecture\LecteurFichier;
use App\Import\Modele\Colonne;
use App\Import\Modele\VersionModele;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** Réception d'un fichier d'import : format, version du modèle, reconnaissance des colonnes (US-050, RG-63). */
final readonly class Depot
{
    private const array MIMES = [LecteurFichier::XLSX => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', LecteurFichier::CSV => 'text/csv'];
    /** Un .xlsx est une archive : sa taille une fois ouverte est limitée aussi. */
    private const int OUVERT_MO_MAXIMUM = 400;

    public function __construct(
        private EntityManagerInterface $em,
        private Controles $controles,
        private Stockage $stockage,
        private Entetes $entetes,
        private Calendrier $calendrier,
        private Journal $journal,
        #[Autowire(param: 'app.import.fichier_mo_maximum')]
        private int $maximum,
        #[Autowire(param: 'app.import.version_minimale')]
        private int $versionMinimale,
    ) {
    }

    public function deposer(?UploadedFile $recu, Utilisateur $auteur): ImportLot
    {
        $controle = $this->controles->ouvrir();
        $format = $this->format($recu, $controle);
        $controle->terminer($recu);
        \assert(null !== $recu && null !== $format);

        $lecteur = new LecteurFichier($recu->getPathname(), $format);
        try {
            $version = $lecteur->versionModele();
            $trouve = $this->entetes->trouver($lecteur);
        } catch (FichierIllisible) {
            $controle->refuser('fichier', 'import.illisible');
            $controle->terminer($recu);
            throw new \LogicException('Refus sans effet.');
        }
        if (null !== $version && $version < $this->versionMinimale) {
            $controle->refuser('fichier', 'import.modele_ancien');
        } elseif (null === $trouve) {
            $controle->refuser('fichier', 'import.vide');
        }
        $controle->terminer($recu);
        \assert(null !== $trouve);

        $depose = $this->stockage->ranger((string) file_get_contents($recu->getPathname()), 'imports', $recu->getClientOriginalName(), $format, self::MIMES[$format]);
        $lot = new ImportLot($depose, $version, $trouve['feuille'], $trouve['ligne'], $trouve['colonnes'], $auteur, $this->calendrier->maintenant());
        $lot->avertir(match (true) {
            null === $version => [new Message('fichier.sans_version')],
            VersionModele::COURANTE !== $version => [new Message('fichier.version_differente')],
            default => [],
        });
        // Ancien modèle : accepté seulement si ses colonnes se reconnaissent (docs/08 §3 bis).
        if (null !== $version && VersionModele::COURANTE !== $version && [] !== $lot->getManquantes()) {
            $this->stockage->abandonner($depose);
            $controle->refuser('fichier', 'import.modele_ancien');
            $controle->terminer($recu);
        }
        try {
            $this->em->wrapInTransaction(function () use ($lot, $depose): void {
                $this->em->persist($lot);
                $this->em->flush();
                $this->journal->noter(ActionAudit::Import, 'import_lot', (string) $lot->getId(), ['etape' => 'depot', 'fichier' => $depose->nom, 'empreinte' => $depose->empreinte]);
            });
        } catch (\Throwable $erreur) {
            $this->stockage->abandonner($depose);
            throw $erreur;
        }

        return $lot;
    }

    /** @param array<array-key, mixed> $recus position de la colonne => champ ; vide : colonne ignorée */
    public function correspondre(ImportLot $lot, array $recus): void
    {
        if ($lot->estEfface() || StatutLot::EnCours === $lot->getStatut() || !$lot->estSimulation()) {
            throw new ErreurMetier('import.etat_incompatible', statut: 409);
        }
        $controle = $this->controles->ouvrir();
        $positions = array_column($lot->getCorrespondance(), 'position');
        $champs = $pris = [];
        foreach ($recus as $position => $champ) {
            $colonne = \is_string($champ) ? Colonne::tryFrom($champ) : null;
            if (!\in_array($position, $positions, true) || (null !== $champ && null === $colonne)) {
                $controle->refuser("colonnes[$position]", 'referentiel.valeur_inconnue');
            } elseif (null !== $colonne && isset($pris[$colonne->value])) {
                $controle->refuser("colonnes[$position]", 'import.colonne_en_double');
            }
            $champs[(int) $position] = $colonne;
            $pris[$colonne->value ?? ''] = true;
        }
        $controle->terminer($recus);
        $lot->correspondre($champs + array_fill_keys($positions, null));
        $this->journal->noter(ActionAudit::Import, 'import_lot', (string) $lot->getId(), ['etape' => 'correspondance', 'colonnes' => array_column($lot->getCorrespondance(), 'champ', 'entete')]);
    }

    private function format(?UploadedFile $recu, Controle $controle): ?string
    {
        if (null === $recu || \UPLOAD_ERR_NO_FILE === $recu->getError()) {
            $controle->refuser('fichier', 'fichier.requis');
        } elseif ($recu->getSize() > $this->maximum * 1024 * 1024 || \in_array($recu->getError(), [\UPLOAD_ERR_INI_SIZE, \UPLOAD_ERR_FORM_SIZE], true)) {
            $controle->refuser('fichier', 'fichier.trop_lourd', ['{{ maximum }}' => (string) $this->maximum]);
        } elseif (!$recu->isValid()) {
            $controle->refuser('fichier', 'import.illisible');
        } elseif (self::estClasseur($recu->getPathname())) {
            return LecteurFichier::XLSX;
        } elseif (str_starts_with((string) $recu->getMimeType(), 'text/') && \in_array(strtolower($recu->getClientOriginalExtension()), ['csv', 'txt'], true)) {
            return LecteurFichier::CSV;
        } else {
            $controle->refuser('fichier', 'import.format');
        }

        return null;
    }

    private static function estClasseur(string $chemin): bool
    {
        $archive = new \ZipArchive();
        if (true !== $archive->open($chemin, \ZipArchive::RDONLY)) {
            return false;
        }
        try {
            $taille = 0;
            for ($i = 0; $i < $archive->numFiles; ++$i) {
                $taille += $archive->statIndex($i)['size'] ?? 0;
            }

            // Un classeur avec macros (.xlsm) porte un autre type.
            return $taille <= self::OUVERT_MO_MAXIMUM * 1024 * 1024
                && str_contains((string) $archive->getFromName('[Content_Types].xml', 1024 * 1024), self::MIMES[LecteurFichier::XLSX].'.main+xml');
        } finally {
            $archive->close();
        }
    }
}

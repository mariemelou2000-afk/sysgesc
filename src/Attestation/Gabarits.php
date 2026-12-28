<?php

declare(strict_types=1);

namespace App\Attestation;

use App\Attestation\Entity\GabaritAttestation;
use App\Audit\ActionAudit;
use App\Audit\Journal;
use App\Commun\Calendrier;
use App\Commun\Saisie\Controle;
use App\Commun\Saisie\Controles;
use App\Etablissement\Entity\Etablissement;
use App\Etablissement\Liens;
use App\Fichier\Stockage;
use App\Referentiel\Entity\Direction;
use App\Referentiel\Secteur;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Modèles Word par direction et par secteur (docs/09 §2), gérés par le super-administrateur. */
final readonly class Gabarits
{
    public const string MIME = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
    /** Un .docx est une archive : sa taille une fois ouverte est limitée aussi. */
    private const int OUVERT_MO_MAXIMUM = 60;

    public function __construct(
        private EntityManagerInterface $em,
        private Controles $controles,
        private Stockage $stockage,
        private Calendrier $calendrier,
        private Journal $journal,
        private Liens $liens,
        /** Utilisé tant qu'aucun modèle n'est déposé [À CONFIRMER] (docs/12, 27/12/2026). */
        #[Autowire(param: 'app.attestation.gabarit_provisoire')]
        private string $provisoire,
        #[Autowire(param: 'app.attestation.gabarit_mo_maximum')]
        private int $maximum,
    ) {
    }

    /** Vide : le gabarit provisoire sert. */
    public function actif(Direction $direction, Secteur $secteur): ?GabaritAttestation
    {
        return $this->em->getRepository(GabaritAttestation::class)->findOneBy(['direction' => $direction, 'secteur' => $secteur, 'actif' => true]);
    }

    public function pour(Etablissement $e): ?GabaritAttestation
    {
        return $this->actif($e->getDirectionCourante(), $e->getSecteur());
    }

    public function chemin(?GabaritAttestation $gabarit): string
    {
        return null === $gabarit ? $this->provisoire : $this->stockage->chemin($gabarit->getFichierDocx());
    }

    /** @return array<string, mixed> */
    public function lister(): array
    {
        $gabarits = [];
        foreach ($this->em->getRepository(Direction::class)->findBy(['actif' => true], ['rang' => 'ASC', 'id' => 'ASC']) as $direction) {
            foreach (Secteur::cases() as $secteur) {
                $actif = $this->actif($direction, $secteur);
                $gabarits[] = [
                    'direction' => $this->liens->lien($direction),
                    'secteur' => $secteur->value,
                    'actif' => null === $actif ? null : [
                        'id' => $actif->getId(), 'version' => $actif->getVersion(), 'nom' => $actif->getNomOriginal(),
                        'auteur' => $actif->getCreePar()->getEmail(), 'depose_le' => $actif->getCreeLe()->format(\DATE_ATOM),
                    ],
                ];
            }
        }

        return ['gabarits' => $gabarits, 'balises' => Balises::connues(), 'indispensables' => Balises::INDISPENSABLES, 'maximum_mo' => $this->maximum];
    }

    public function deposer(?int $direction, ?string $secteur, ?UploadedFile $recu, Utilisateur $auteur): void
    {
        $controle = $this->controles->ouvrir();
        $choisie = $controle->choisir(Direction::class, $direction, 'direction', requis: true);
        $portee = Secteur::tryFrom((string) $secteur);
        if (null === $portee) {
            $controle->refuser('secteur', 'referentiel.valeur_inconnue');
        }
        $this->controler($recu, $controle);
        $controle->terminer($recu);
        if (null === $choisie || null === $portee || null === $recu) {
            throw new \LogicException('Gabarit accepté sans contenu.');
        }

        $depose = $this->stockage->ranger((string) file_get_contents($recu->getPathname()), 'gabarits', $recu->getClientOriginalName(), 'docx', self::MIME);
        try {
            $this->em->getConnection()->transactional(function () use ($choisie, $portee, $depose, $auteur): void {
                // Deux dépôts simultanés reçoivent deux versions, et un seul reste actif.
                $this->em->refresh($choisie, LockMode::PESSIMISTIC_WRITE);
                $anciens = $this->em->getRepository(GabaritAttestation::class)->findBy(['direction' => $choisie, 'secteur' => $portee]);
                array_walk($anciens, static fn (GabaritAttestation $ancien) => $ancien->archiver());
                $this->em->persist(new GabaritAttestation($choisie, $portee, \count($anciens) + 1, $depose, $auteur, $this->calendrier->maintenant()));
                $this->em->flush();
            });
        } catch (\Throwable $erreur) {
            $this->stockage->abandonner($depose);
            throw $erreur;
        }
    }

    public function telecharger(int $id): Response
    {
        $gabarit = $this->em->find(GabaritAttestation::class, $id) ?? throw new NotFoundHttpException();
        $this->journal->noter(ActionAudit::Telechargement, 'gabarit_attestation', (string) $id, ['empreinte' => $gabarit->getEmpreinte()]);

        return $this->stockage->servir($gabarit->getFichierDocx(), $gabarit->getNomOriginal(), self::MIME);
    }

    private function controler(?UploadedFile $recu, Controle $controle): void
    {
        if (null === $recu || \UPLOAD_ERR_NO_FILE === $recu->getError()) {
            $controle->refuser('fichier', 'fichier.requis');
        } elseif ($recu->getSize() > $this->maximum * 1024 * 1024 || \in_array($recu->getError(), [\UPLOAD_ERR_INI_SIZE, \UPLOAD_ERR_FORM_SIZE], true)) {
            $controle->refuser('fichier', 'fichier.trop_lourd', ['{{ maximum }}' => (string) $this->maximum]);
        } elseif (!$recu->isValid() || !self::estDocumentSimple($recu->getPathname())) {
            $controle->refuser('fichier', 'gabarit.document');
        } else {
            $balises = DocumentWord::balises($recu->getPathname());
            foreach (['gabarit.balises_inconnues' => array_diff($balises, Balises::connues()), 'gabarit.balises_absentes' => array_diff(Balises::INDISPENSABLES, $balises)] as $cle => $noms) {
                if ([] !== $noms) {
                    $controle->refuser('fichier', $cle, ['{{ balises }}' => implode(', ', array_map(static fn (string $n): string => '${'.$n.'}', $noms))]);
                }
            }
        }
    }

    /** Un .docx sans macro, sans objet incorporé et sans lien vers l'extérieur : il est ensuite ouvert par d'autres. */
    private static function estDocumentSimple(string $chemin): bool
    {
        $archive = new \ZipArchive();
        if (true !== $archive->open($chemin, \ZipArchive::RDONLY)) {
            return false;
        }
        try {
            $taille = 0;
            for ($i = 0; $i < $archive->numFiles; ++$i) {
                $fiche = $archive->statIndex($i);
                $taille += false === $fiche ? 0 : $fiche['size'];
                if (false === $fiche || $taille > self::OUVERT_MO_MAXIMUM * 1024 * 1024 || 1 === preg_match('#vbaProject|vbaData|activeX/|embeddings/|oleObject#i', $fiche['name'])) {
                    return false;
                }
            }
            for ($i = 0; $i < $archive->numFiles; ++$i) {
                $nom = (string) $archive->getNameIndex($i);
                if (1 !== preg_match('/\.(xml|rels)$/i', $nom)) {
                    continue;
                }
                $contenu = (string) $archive->getFromIndex($i);
                // Un document Word est en UTF-8 : une autre écriture cacherait ce que l'on cherche ici.
                if (!mb_check_encoding($contenu, 'UTF-8') || false !== stripos($contenu, '<!DOCTYPE') || (str_ends_with(strtolower($nom), '.rels') && false !== stripos($contenu, 'External'))) {
                    return false;
                }
            }

            return str_contains((string) $archive->getFromName('[Content_Types].xml'), self::MIME.'.main+xml') && false !== $archive->locateName('word/document.xml');
        } finally {
            $archive->close();
        }
    }
}

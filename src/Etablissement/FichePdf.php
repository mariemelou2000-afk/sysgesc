<?php

declare(strict_types=1);

namespace App\Etablissement;

use App\Audit\ActionAudit;
use App\Audit\Journal;
use App\Commun\Calendrier;
use App\Commun\Memoire;
use App\Etablissement\Entity\Etablissement;
use App\Fichier\Image;
use App\Fichier\Stockage;
use App\Referentiel\Entity\CategorieMedia;
use App\Utilisateur\Entity\Utilisateur;
use Dompdf\Dompdf;
use Dompdf\Options;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\String\Slugger\SluggerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * Fiche d'un établissement en PDF, dans la langue de l'écran. Elle part des données présentées au compte
 * (LectureEtablissements) : ce qu'il ne voit pas à l'écran n'y figure jamais (RG-103).
 */
final readonly class FichePdf
{
    private const string MEMOIRE = '384M';
    private const string POLICE = 'DejaVu Sans';
    /** Bandeau de la largeur de la page (210 × 60 mm), à environ 150 points par pouce. */
    private const array COUVERTURE = [1260, 360];

    public function __construct(
        private LectureEtablissements $lecture,
        private Medias $medias,
        private Stockage $stockage,
        private Environment $twig,
        private TranslatorInterface $traducteur,
        private SluggerInterface $simplificateur,
        private Calendrier $calendrier,
        private Journal $journal,
        #[Autowire('%kernel.cache_dir%/pdf')]
        private string $cache,
    ) {
    }

    public function produire(Etablissement $etablissement, Utilisateur $compte): Response
    {
        $octets = $this->composer($this->twig->render('fiche_etablissement.html.twig', [
            'fiche' => $this->lecture->presenter($etablissement, $compte),
            'couverture' => $this->image($etablissement, CategorieMedia::COUVERTURE),
            'logo' => $this->image($etablissement, CategorieMedia::LOGO),
            'edite_le' => $this->calendrier->maintenant(),
        ]));
        $this->journal->noter(ActionAudit::Export, 'etablissement', (string) $etablissement->getId(), ['format' => 'pdf']);
        $nom = $this->simplificateur->slug($this->traducteur->trans('fiche_pdf.fichier').' '.$etablissement->getNom())->lower()->truncate(100);

        return new Response($octets, headers: [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $nom.'.pdf'),
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function composer(string $html): string
    {
        Memoire::garantir(self::MEMOIRE);
        (new Filesystem())->mkdir($this->cache);
        // Images fournies dans la page : rien n'est lu ailleurs, ni sur le disque, ni sur le réseau.
        $pdf = new Dompdf(new Options(['defaultFont' => self::POLICE, 'fontCache' => $this->cache, 'tempDir' => $this->cache, 'isRemoteEnabled' => false, 'isPhpEnabled' => false]));
        $pdf->setPaper('A4');
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->render();
        // Le nombre de pages n'est connu qu'à la fin.
        $police = $pdf->getFontMetrics()->getFont(self::POLICE) ?? throw new \LogicException('Police absente de dompdf.');
        $toile = $pdf->getCanvas();
        $toile->page_text($toile->get_width() - 96, $toile->get_height() - 30, $this->traducteur->trans('fiche_pdf.page').' {PAGE_NUM} / {PAGE_COUNT}', $police, 7, [0.33, 0.33, 0.33]);

        return (string) $pdf->output();
    }

    /** Une photo illisible ou disparue n'empêche pas d'imprimer la fiche. */
    private function image(Etablissement $etablissement, string $categorie): ?string
    {
        $media = $this->medias->publiee($etablissement, $categorie);
        if (null === $media) {
            return null;
        }
        $octets = CategorieMedia::COUVERTURE === $categorie
            ? Image::recadrer($this->stockage->chemin($media->getFichier()), $media->getMime(), ...self::COUVERTURE)
            : (@file_get_contents($this->stockage->chemin($media->getMiniature())) ?: null);

        return null === $octets ? null : 'data:'.(CategorieMedia::COUVERTURE === $categorie ? 'image/jpeg' : $media->getMime()).';base64,'.base64_encode($octets);
    }
}

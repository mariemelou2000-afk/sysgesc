<?php

declare(strict_types=1);

namespace App\Import;

use App\Audit\ActionAudit;
use App\Audit\Journal;
use App\Codification\BlocMatricule;
use App\Codification\CodesMatricule;
use App\Codification\DecodeurMatricule;
use App\Commun\Erreur\ErreurMetier;
use App\Import\Entity\ImportLigne;
use App\Import\Entity\ImportLot;
use App\Import\Modele\Colonne;
use App\Import\Traitement\Traitement;
use Doctrine\ORM\EntityManagerInterface;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Résultat d'une simulation ou d'un import, ligne par ligne : à l'écran et dans un classeur (RG-62, docs/08 §5). */
final readonly class Rapport
{
    private const int LECTURE = 500;

    public function __construct(
        private EntityManagerInterface $em,
        private TranslatorInterface $traducteur,
        private CodesMatricule $codes,
        private Journal $journal,
        #[Autowire(param: 'app.administration.lignes_par_page')]
        private int $parPage,
    ) {
    }

    /** @return array<string, mixed> */
    public function page(ImportLot $lot, ?string $filtre, int $page): array
    {
        $requete = $this->em->createQueryBuilder()->select('l')->from(ImportLigne::class, 'l')->where('l.lot = :lot AND l.resultat IS NOT NULL')->setParameter('lot', $lot);
        $resultat = ResultatLigne::tryFrom((string) $filtre);
        if (null !== $resultat) {
            $requete->andWhere('l.resultat = :resultat')->setParameter('resultat', $resultat->value);
        } elseif (Traitement::AVERTISSEMENT === $filtre) {
            $requete->andWhere('l.avertissements IS NOT NULL');
        }
        $total = (int) (clone $requete)->select('COUNT(l)')->getQuery()->getSingleScalarResult();
        $pages = max(1, (int) ceil($total / $this->parPage));
        $page = max(1, min($pages, $page));
        /** @var list<ImportLigne> $lignes */
        $lignes = $requete->orderBy('l.rang')->setFirstResult(($page - 1) * $this->parPage)->setMaxResults($this->parPage)->getQuery()->getResult();
        $decodeur = $this->codes->decodeur();

        return ['lignes' => array_map(fn (ImportLigne $l): array => $this->presenter($l, $decodeur), $lignes), 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    /** Ne change le sort que d'une ligne ignorée pour homonymie, avant l'exécution. */
    public function decider(ImportLot $lot, int $rang, bool $creer): void
    {
        $ligne = $this->em->getRepository(ImportLigne::class)->findOneBy(['lot' => $lot, 'rang' => $rang]) ?? throw new NotFoundHttpException();
        if (!$lot->estSimule() || ResultatLigne::Ignoree !== $ligne->getResultat() || null === $ligne->getHomonyme()) {
            throw new ErreurMetier('import.etat_incompatible', statut: 409);
        }
        $ligne->creerQuandMeme = $creer;
        $this->journal->noter(ActionAudit::Import, 'import_lot', (string) $lot->getId(), ['etape' => 'decision', 'ligne' => $ligne->getNumeroLigne(), 'matricule' => $ligne->getMatricule(), 'creer_quand_meme' => $creer]);
    }

    public function exporter(ImportLot $lot): BinaryFileResponse
    {
        if ($lot->estEfface()) {
            throw new ErreurMetier('import.efface', statut: 410);
        }
        $this->journal->noter(ActionAudit::Export, 'import_lot', (string) $lot->getId(), ['format' => 'xlsx', 'lignes' => $lot->getPosition()]);
        $chemin = tempnam(sys_get_temp_dir(), 'rapport') ?: throw new \RuntimeException('Fichier temporaire indisponible.');
        $classeur = new Writer();
        $classeur->openToFile($chemin);
        $blocs = [...array_column(BlocMatricule::cases(), 'value'), 'numero_ordre', 'annee'];
        $classeur->addRow(self::rangee([
            $this->texte('rapport.ligne'), $this->texte('colonne.matricule'), $this->texte('colonne.nom'), $this->texte('rapport.resultat'), $this->texte('rapport.erreurs'),
            $this->texte('rapport.avertissements'), $this->texte('rapport.changements'), $this->texte('rapport.conforme'), ...array_map(fn (string $b): string => $this->texte("bloc.$b"), $blocs),
        ], (new Style())->setFontBold()));
        $decodeur = $this->codes->decodeur();
        for ($rang = 0;;) {
            /** @var list<ImportLigne> $lignes */
            $lignes = $this->em->createQuery('SELECT l FROM '.ImportLigne::class.' l WHERE l.lot = :lot AND l.rang > :rang AND l.resultat IS NOT NULL ORDER BY l.rang')
                ->setParameter('lot', $lot->getId())->setParameter('rang', $rang)->setMaxResults(self::LECTURE)->getResult();
            foreach ($lignes as $l) {
                $lu = null === $l->getMatricule() ? null : $decodeur->decoder($l->getMatricule());
                $classeur->addRow(self::rangee([
                    (string) $l->getNumeroLigne(), (string) $l->getMatricule(), $l->getDonnees()[Colonne::Nom->value] ?? '', $this->texte('resultat.'.($l->getResultat()->value ?? '')),
                    $this->reunir($l->getErreurs()), $this->reunir($l->getAvertissements()), implode(', ', array_map(fn (string $c): string => $this->texte("colonne.$c"), $l->getChangements())),
                    null === $lu ? '' : $this->texte($lu->estConforme() ? 'rapport.oui' : 'rapport.non'),
                    ...array_map(static fn (BlocMatricule $b): string => $lu->codes[$b->value] ?? '', BlocMatricule::cases()),
                    null === $lu?->numero ? '' : \sprintf('%04d', $lu->numero), (string) $lu?->annee,
                ]));
                $rang = $l->getRang();
                $this->em->detach($l);
            }
            if (\count($lignes) < self::LECTURE) {
                break;
            }
        }
        $classeur->close();

        return (new BinaryFileResponse($chemin, headers: [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $this->texte('rapport.fichier').'-'.$lot->getId().'.xlsx'),
            'Cache-Control' => 'private, no-store',
        ], public: false))->deleteFileAfterSend();
    }

    /** @return array<string, mixed> */
    private function presenter(ImportLigne $l, DecodeurMatricule $decodeur): array
    {
        $lu = null === $l->getMatricule() ? null : $decodeur->decoder($l->getMatricule());
        $message = fn (Message $m): array => ['champ' => null === $m->champ ? null : $this->texte("colonne.$m->champ"), 'message' => $m->traduire($this->traducteur)];

        return [
            'rang' => $l->getRang(),
            'numero_ligne' => $l->getNumeroLigne(),
            'matricule' => $l->getMatricule(),
            'nom' => $l->getDonnees()[Colonne::Nom->value] ?? null,
            'resultat' => $l->getResultat()?->value,
            'erreurs' => array_map($message, $l->getErreurs()),
            'avertissements' => array_map($message, $l->getAvertissements()),
            'changements' => array_map(fn (string $c): string => $this->texte("colonne.$c"), $l->getChangements()),
            // Vide si le matricule est illisible.
            'matricule_decode' => null === $lu || [] === $lu->codes ? null : [
                ...array_map(fn (BlocMatricule $b): array => ['bloc' => $this->texte("bloc.$b->value"), 'valeur' => $lu->codes[$b->value], 'reconnu' => !\in_array($b->value, $lu->inconnus, true)], BlocMatricule::cases()),
                ['bloc' => $this->texte('bloc.numero_ordre'), 'valeur' => null === $lu->numero ? '?' : \sprintf('%04d', $lu->numero), 'reconnu' => null !== $lu->numero],
                ['bloc' => $this->texte('bloc.annee'), 'valeur' => (string) ($lu->annee ?? '?'), 'reconnu' => null !== $lu->annee],
            ],
            // Le nom existe déjà dans l'arrondissement : l'utilisateur peut décider de créer quand même.
            'homonyme' => ResultatLigne::Ignoree === $l->getResultat() && null !== $l->getHomonyme(),
            'creer_quand_meme' => $l->creerQuandMeme,
            'etablissement' => $l->getEtablissement()?->getId(),
        ];
    }

    /** @param list<Message> $messages */
    private function reunir(array $messages): string
    {
        return implode("\n", array_map(fn (Message $m): string => null === $m->champ ? $m->traduire($this->traducteur) : $this->traducteur->trans('rapport.message', ['%champ%' => $this->texte("colonne.$m->champ"), '%message%' => $m->traduire($this->traducteur)], 'import'), $messages));
    }

    private function texte(string $cle): string
    {
        return $this->traducteur->trans($cle, domain: 'import');
    }

    /**
     * Du texte seulement : une valeur du fichier ne devient jamais une formule.
     *
     * @param array<string> $valeurs
     */
    private static function rangee(array $valeurs, ?Style $style = null): Row
    {
        return new Row(array_map(static fn (string $v): StringCell => new StringCell(mb_substr($v, 0, 32_000), $style), array_values($valeurs)));
    }
}

<?php

declare(strict_types=1);

namespace App\Commun\Command;

use App\CompteEtablissement\PurgeInscriptions;
use App\Etablissement\Medias;
use App\Import\PurgeImports;
use App\Recherche\Export\Exports;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Tâche planifiée, chaque jour. Durées réglables dans config/services.yaml. */
#[AsCommand('app:donnees:purger', 'Efface les photos rejetées, les fichiers exportés, le contenu des imports, les justificatifs sans suite, le journal des inscriptions et les codes qui ont dépassé leur durée de conservation.')]
final readonly class PurgerDonneesCommand
{
    public function __construct(private Medias $medias, private PurgeInscriptions $inscriptions, private Exports $exports, private PurgeImports $imports, private TranslatorInterface $traducteur)
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $io->success($this->traducteur->trans('commande.donnees_purgees', [
            '%photos%' => $this->medias->purgerRejetees(),
            '%exports%' => $this->exports->purger(),
            '%imports%' => $this->imports->purger(),
            '%justificatifs%' => $this->inscriptions->justificatifs(),
            '%inscriptions%' => $this->inscriptions->journal(),
            '%codes%' => $this->inscriptions->codes(),
        ]));

        return Command::SUCCESS;
    }
}

<?php

declare(strict_types=1);

namespace App\CompteEtablissement\Command;

use App\CompteEtablissement\Demandes;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Tâche planifiée, chaque jour. Une demande trop ancienne est de toute façon refusée à l'approbation. */
#[AsCommand('app:compte-etablissement:expirer-demandes', 'Clôt les demandes manuelles de compte trop anciennes et prévient leurs auteurs.')]
final readonly class ExpirerDemandesCommand
{
    public function __construct(private Demandes $demandes, private TranslatorInterface $traducteur)
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $io->success($this->traducteur->trans('commande.demandes_expirees', ['%nombre%' => $this->demandes->expirer()]));

        return Command::SUCCESS;
    }
}

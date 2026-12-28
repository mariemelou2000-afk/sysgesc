<?php

declare(strict_types=1);

namespace App\CompteEtablissement\Command;

use App\CompteEtablissement\RappelsProfil;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Tâche planifiée, chaque jour : chaque établissement n'est rappelé qu'une fois par période (US-064). */
#[AsCommand('app:compte-etablissement:rappeler-profils', 'Rappelle aux établissements ce qui manque à leur profil.')]
final readonly class RappelerProfilsCommand
{
    public function __construct(private RappelsProfil $rappels, private TranslatorInterface $traducteur)
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $io->success($this->traducteur->trans('commande.profils_rappeles', ['%nombre%' => $this->rappels->envoyer()]));

        return Command::SUCCESS;
    }
}

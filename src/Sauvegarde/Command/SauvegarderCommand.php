<?php

declare(strict_types=1);

namespace App\Sauvegarde\Command;

use App\Sauvegarde\SauvegardeInvalide;
use App\Sauvegarde\Sauvegardes;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Tâche planifiée, chaque jour. */
#[AsCommand('app:sauvegarde:creer', 'Sauvegarde la base et les fichiers téléversés, puis efface les sauvegardes trop anciennes.')]
final readonly class SauvegarderCommand
{
    public function __construct(private Sauvegardes $sauvegardes, private TranslatorInterface $traducteur)
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        try {
            $fiche = $this->sauvegardes->creer();
        } catch (SauvegardeInvalide $erreur) {
            $io->error($this->traducteur->trans('commande.sauvegarde.non_creee', ['%raison%' => $this->traducteur->trans("commande.sauvegarde.raison.$erreur->cle", ['%objet%' => $erreur->objet])]));

            return Command::FAILURE;
        }
        $io->success($this->traducteur->trans('commande.sauvegarde.creee', ['%nom%' => $fiche['nom'], '%lignes%' => array_sum($fiche['tables']), '%fichiers%' => \count($fiche['fichiers'])]));

        return Command::SUCCESS;
    }
}

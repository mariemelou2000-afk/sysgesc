<?php

declare(strict_types=1);

namespace App\Sauvegarde\Command;

use App\Sauvegarde\SauvegardeInvalide;
use App\Sauvegarde\Sauvegardes;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\Translation\TranslatorInterface;

#[AsCommand('app:sauvegarde:verifier', 'Contrôle qu\'une sauvegarde est complète et intacte.')]
final readonly class VerifierSauvegardeCommand
{
    public function __construct(private Sauvegardes $sauvegardes, private TranslatorInterface $traducteur)
    {
    }

    public function __invoke(SymfonyStyle $io, #[Argument('Nom de la sauvegarde ; par défaut, la plus récente')] ?string $nom = null): int
    {
        $io->listing($this->sauvegardes->lister());
        $nom ??= $this->sauvegardes->lister()[0] ?? '';
        try {
            $fiche = $this->sauvegardes->verifier($nom);
        } catch (SauvegardeInvalide $erreur) {
            $io->error($this->traducteur->trans('commande.sauvegarde.abimee', ['%raison%' => $this->traducteur->trans("commande.sauvegarde.raison.$erreur->cle", ['%objet%' => $erreur->objet])]));

            return Command::FAILURE;
        }
        $abimes = $this->sauvegardes->abimes($fiche);
        if ([] !== $abimes) {
            $io->error($this->traducteur->trans('commande.sauvegarde.fichiers_abimes', ['%nom%' => $nom, '%nombre%' => \count($abimes)]));
            $io->listing($abimes);

            return Command::FAILURE;
        }
        $io->success($this->traducteur->trans('commande.sauvegarde.intacte', ['%nom%' => $nom, '%lignes%' => array_sum($fiche['tables']), '%fichiers%' => \count($fiche['fichiers'])]));

        return Command::SUCCESS;
    }
}

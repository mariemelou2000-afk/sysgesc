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

#[AsCommand('app:sauvegarde:restaurer', 'Remet une sauvegarde dans la base configurée, qui doit être vide, et dans le stockage.')]
final readonly class RestaurerCommand
{
    public function __construct(private Sauvegardes $sauvegardes, private TranslatorInterface $traducteur)
    {
    }

    public function __invoke(SymfonyStyle $io, #[Argument('Nom de la sauvegarde')] string $nom): int
    {
        try {
            [$fiche, $perdus, $differents] = $this->sauvegardes->restaurer($nom);
        } catch (SauvegardeInvalide $erreur) {
            $io->error($this->traducteur->trans('commande.sauvegarde.non_restauree', ['%raison%' => $this->traducteur->trans("commande.sauvegarde.raison.$erreur->cle", ['%objet%' => $erreur->objet])]));

            return Command::FAILURE;
        }
        $io->success($this->traducteur->trans('commande.sauvegarde.restauree', ['%nom%' => $nom, '%lignes%' => array_sum($fiche['tables']), '%fichiers%' => \count($fiche['fichiers']) - \count($perdus)]));
        foreach (['fichiers_perdus' => $perdus, 'fichiers_differents' => $differents] as $cle => $fichiers) {
            if ([] !== $fichiers) {
                $io->warning($this->traducteur->trans("commande.sauvegarde.$cle", ['%nombre%' => \count($fichiers)]));
                $io->listing($fichiers);
            }
        }
        $io->warning($this->traducteur->trans('commande.sauvegarde.sequence', ['%valeur%' => $fiche['derniere_valeur']]));

        return Command::SUCCESS;
    }
}

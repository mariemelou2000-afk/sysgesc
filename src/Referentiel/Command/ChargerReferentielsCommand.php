<?php

declare(strict_types=1);

namespace App\Referentiel\Command;

use App\Commun\Erreur\ErreurMetier;
use App\Commun\Langue\Langue;
use App\Referentiel\Chargement\ChargeurReferentiels;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Contracts\Translation\TranslatorInterface;

#[AsCommand('app:referentiels:charger', 'Ajoute les éléments manquants des listes de référence, sans modifier les autres.')]
final class ChargerReferentielsCommand extends Command
{
    public function __construct(
        private readonly ChargeurReferentiels $chargeur,
        private readonly TranslatorInterface $traducteur,
        private readonly LocaleSwitcher $langues,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('langue', null, InputOption::VALUE_REQUIRED, 'Langue des messages : fr ou en', Langue::PAR_DEFAUT->value);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $option = $input->getOption('langue');
        $langue = \is_string($option) ? Langue::tryFrom($option) : null;
        if (null === $langue) {
            $io->error($this->traducteur->trans('commande.langue_inconnue'));

            return Command::FAILURE;
        }
        $this->langues->setLocale($langue->value);

        try {
            $bilan = $this->chargeur->charger();
        } catch (ErreurMetier $erreur) {
            $parametres = [];
            foreach ($erreur->parametres as $nom => $valeur) {
                $parametres["%$nom%"] = (string) $valeur;
            }
            $io->error($this->traducteur->trans($erreur->cle, $parametres));

            return Command::FAILURE;
        } catch (UniqueConstraintViolationException $erreur) {
            $io->error([$this->traducteur->trans('commande.referentiels.doublon'), $erreur->getMessage()]);

            return Command::FAILURE;
        }

        $lignes = [];
        foreach ($bilan->parFichier() as $fichier => $nombres) {
            $lignes[] = [$fichier, $nombres['ajoutes'], $nombres['presents']];
        }
        $io->table([
            $this->traducteur->trans('commande.referentiels.fichier'),
            $this->traducteur->trans('commande.referentiels.ajoutes'),
            $this->traducteur->trans('commande.referentiels.presents'),
        ], $lignes);
        $io->success($this->traducteur->trans('commande.referentiels.termine', ['%nombre%' => (string) $bilan->totalAjoutes()]));

        return Command::SUCCESS;
    }
}

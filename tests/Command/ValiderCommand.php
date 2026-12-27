<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Etablissement\Entity\Etablissement;
use App\Immatriculation\Validation;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

/** Un validateur parmi plusieurs, dans son propre processus (ValidationsSimultaneesTest). */
#[AsCommand('essai:valider')]
final readonly class ValiderCommand
{
    public function __construct(private EntityManagerInterface $em, private Validation $validation)
    {
    }

    /** @param list<string> $fiches */
    public function __invoke(OutputInterface $sortie, #[Argument] int $compte, #[Argument] array $fiches): int
    {
        $auteur = $this->em->find(Utilisateur::class, $compte) ?? throw new \LogicException('Compte absent.');
        $aValider = array_map(fn (string $id): Etablissement => $this->em->find(Etablissement::class, $id) ?? throw new \LogicException('Fiche absente.'), $fiches);

        // Attend une ligne pour partir en même temps que les autres.
        $sortie->writeln('prêt');
        fgets(\STDIN);
        foreach ($aValider as $fiche) {
            $this->validation->valider($fiche, null, $auteur);
            $sortie->writeln((string) $fiche->getMatricule());
        }

        return Command::SUCCESS;
    }
}

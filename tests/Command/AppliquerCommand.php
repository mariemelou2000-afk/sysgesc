<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Acces\Permission;
use App\Commun\Erreur\ErreurMetier;
use App\Etablissement\Entity\Acte;
use App\Etablissement\Rubriques;
use App\Extension\Applications;
use App\Extension\PassagesPolyvalents;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

/** Un responsable parmi plusieurs, dans son propre processus (ApplicationsSimultaneesTest). */
#[AsCommand('essai:appliquer')]
final readonly class AppliquerCommand
{
    public function __construct(private EntityManagerInterface $em, private Rubriques $rubriques, private Applications $applications, private PassagesPolyvalents $passages)
    {
    }

    public function __invoke(OutputInterface $sortie, #[Argument] int $compte, #[Argument] int $acte): int
    {
        $auteur = $this->em->find(Utilisateur::class, $compte) ?? throw new \LogicException('Compte absent.');
        $extension = $this->em->find(Acte::class, $acte) ?? throw new \LogicException('Acte absent.');
        $e = $extension->getEtablissement();

        // Lue avant le départ, avec son type et sa direction, comme par le contrôleur : deux demandes arrivent en même temps.
        $e->getNom();
        $e->getTypeEnseignement()->getCode();
        $e->getDirectionCourante()->getCode();
        $sortie->writeln('prêt');
        fgets(\STDIN);
        try {
            PassagesPolyvalents::estPassage($extension)
                ? $this->passages->appliquer($extension, $auteur)
                : $this->rubriques->enregistrer('actes', $e, $auteur, Permission::ActeAppliquer, fn () => $this->applications->appliquer($e, $acte, $auteur));
            $sortie->writeln('appliquée');
        } catch (ErreurMetier $refus) {
            $sortie->writeln($refus->cle);
        }

        return Command::SUCCESS;
    }
}

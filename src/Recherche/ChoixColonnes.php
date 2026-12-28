<?php

declare(strict_types=1);

namespace App\Recherche;

use App\Acces\Droits;
use App\Acces\Permission;
use App\Recherche\Champ\Champ;
use App\Recherche\Entity\PreferenceColonnes;
use App\Recherche\Requete\Colonnes;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** Colonnes de la liste gardées avec le compte (US-092). */
final readonly class ChoixColonnes
{
    /** @param non-empty-list<int> $parPage */
    public function __construct(
        private EntityManagerInterface $em,
        private Droits $droits,
        private Colonnes $colonnes,
        #[Autowire(param: 'app.recherche.lignes_par_page')]
        private array $parPage,
    ) {
    }

    /** @return array<string, mixed> */
    public function decrire(Utilisateur $compte): array
    {
        $this->droits->exiger($compte, Permission::EtablissementVoir);

        return [
            'colonnes' => $this->colonnes->decrire(array_values($this->colonnes->permises($compte))),
            'choisies' => array_column($this->choisies($compte), 'code'),
            'par_defaut' => Colonnes::PAR_DEFAUT,
            'lignes_par_page' => $this->parPage,
        ];
    }

    /** @return list<Champ> sans celles que le compte n'a plus le droit de lire */
    public function choisies(Utilisateur $compte): array
    {
        $permises = $this->colonnes->permises($compte);
        $codes = $this->preference($compte)->colonnes ?? Colonnes::PAR_DEFAUT;

        return array_values(array_intersect_key($permises, array_flip($codes)));
    }

    /** @param list<string> $codes */
    public function enregistrer(array $codes, Utilisateur $compte): void
    {
        $this->droits->exiger($compte, Permission::EtablissementVoir);
        $codes = array_column($this->colonnes->choisir($codes, $compte), 'code');
        $preference = $this->preference($compte);
        if (null === $preference) {
            $this->em->persist(new PreferenceColonnes($compte, PreferenceColonnes::ETABLISSEMENTS, $codes));
        } else {
            $preference->colonnes = $codes;
        }
        $this->em->flush();
    }

    private function preference(Utilisateur $compte): ?PreferenceColonnes
    {
        return $this->em->getRepository(PreferenceColonnes::class)->findOneBy(['utilisateur' => $compte, 'vue' => PreferenceColonnes::ETABLISSEMENTS]);
    }
}

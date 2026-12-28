<?php

declare(strict_types=1);

namespace App\Etablissement;

use App\Commun\Calendrier;
use App\Commun\Erreur\ErreurMetier;
use App\Commun\Saisie\Controle;
use App\Commun\Saisie\Controles;
use App\CompteEtablissement\ChangementChef;
use App\Etablissement\Dto\SaisieChefs;
use App\Etablissement\Entity\ChefEtablissement;
use App\Etablissement\Entity\Etablissement;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;

/** Chefs d'établissement successifs (US-034, RG-36). Les droits sont vérifiés par l'appelant. */
final readonly class Chefs
{
    public function __construct(
        private EntityManagerInterface $em,
        private Controles $controles,
        private Calendrier $calendrier,
        private ChangementChef $changement,
    ) {
    }

    public function enregistrer(Etablissement $etablissement, SaisieChefs $saisie, Utilisateur $auteur): void
    {
        $connus = [];
        foreach ($this->de($etablissement) as $chef) {
            $connus[(int) $chef->getId()] = $chef;
        }
        // Dates des chefs que la saisie ne touche pas ; les autres s'y ajoutent une à une.
        $recus = array_column($saisie->chefs, 'id');
        $dates = array_map(static fn (ChefEtablissement $c): string => $c->datePriseFonction->format('Y-m-d'), array_filter($connus, static fn (int $id): bool => !\in_array($id, $recus, true), \ARRAY_FILTER_USE_KEY));

        $controle = $this->controles->ouvrir();
        $lus = [];
        foreach ($saisie->chefs as $rang => $recu) {
            if ($recu->estVide()) {
                continue;
            }
            $champ = "chefs[$rang]";
            if (null !== $recu->id && !isset($connus[$recu->id])) {
                $controle->refuser($champ, 'referentiel.valeur_inconnue');
                continue;
            }
            $nom = Controle::texte($recu->nom);
            if (null === $nom) {
                $controle->refuser("$champ.nom", 'referentiel.requis');
            }
            // Une date future est permise : le chef nommé ne sera « en cours » que ce jour-là.
            $date = $controle->date($recu->datePriseFonction, "$champ.date_prise_fonction");
            if (null !== $date) {
                if (\in_array($date->format('Y-m-d'), $dates, true)) {
                    $controle->refuser("$champ.date_prise_fonction", 'chef.date_deja_prise');
                }
                $dates[] = $date->format('Y-m-d');
            }
            $lus[] = [$recu, $nom, $date];
        }
        $controle->terminer($saisie);
        if ([] === $lus) {
            return;
        }

        $avant = $this->dernier($etablissement);
        foreach ($lus as [$recu, $nom, $date]) {
            \assert(null !== $nom && null !== $date);
            $chef = null === $recu->id ? new ChefEtablissement($etablissement, $nom, $date) : $connus[$recu->id];
            $chef->nom = $nom;
            // Une nouvelle date égale ne doit pas passer pour une modification.
            if ($chef->datePriseFonction != $date) {
                $chef->datePriseFonction = $date;
            }
            $chef->telephone = Controle::texte($recu->telephone);
            $chef->email = null === $recu->email ? null : Controle::texte(mb_strtolower($recu->email));
            $this->em->persist($chef);
        }
        $etablissement->marquerModifie($auteur, $this->calendrier->maintenant());
        try {
            $this->em->wrapInTransaction(function () use ($etablissement, $auteur, $avant): void {
                $this->em->flush();
                if ($avant !== $this->dernier($etablissement)) {
                    $this->changement->signaler($etablissement, $auteur);
                }
            });
        } catch (UniqueConstraintViolationException) {
            throw new ErreurMetier('erreur.conflit', statut: 409);
        }
    }

    /** Nom et date du chef le plus récent, en poste ou nommé : s'ils changent, le représentant de l'établissement aussi. */
    private function dernier(Etablissement $etablissement): ?string
    {
        $chef = $this->de($etablissement)[0] ?? null;

        return null === $chef ? null : $chef->datePriseFonction->format('Y-m-d ').$chef->nom;
    }

    /** @return list<array<string, mixed>> du plus récent au plus ancien */
    public function lister(Etablissement $etablissement): array
    {
        $chefs = $this->de($etablissement);
        $enCours = $this->enCours($chefs);

        return array_map(static fn (ChefEtablissement $c): array => [
            'id' => $c->getId(),
            'nom' => $c->nom,
            'date_prise_fonction' => $c->datePriseFonction->format('Y-m-d'),
            'telephone' => $c->telephone,
            'email' => $c->email,
            'en_cours' => $c === $enCours,
        ], $chefs);
    }

    /** Chef en poste aujourd'hui (RG-36). */
    public function actuel(Etablissement|int $etablissement): ?ChefEtablissement
    {
        return $this->enCours($this->de($etablissement));
    }

    /** @param list<ChefEtablissement> $chefs du plus récent au plus ancien */
    private function enCours(array $chefs): ?ChefEtablissement
    {
        $aujourdhui = $this->calendrier->aujourdhui()->format('Y-m-d');

        return array_find($chefs, static fn (ChefEtablissement $c): bool => $c->datePriseFonction->format('Y-m-d') <= $aujourdhui);
    }

    /** @return list<ChefEtablissement> */
    private function de(Etablissement|int $etablissement): array
    {
        return $this->em->getRepository(ChefEtablissement::class)->findBy(['etablissement' => $etablissement], ['datePriseFonction' => 'DESC']);
    }
}

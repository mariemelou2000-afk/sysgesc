<?php

declare(strict_types=1);

namespace App\Etablissement;

use App\Commun\Calendrier;
use App\Commun\Erreur\ErreurMetier;
use App\Commun\Saisie\Controle;
use App\Commun\Saisie\Controles;
use App\Etablissement\Dto\SaisieFondateur;
use App\Etablissement\Entity\Etablissement;
use App\Etablissement\Entity\Fondateur;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** Fondateur d'un établissement (US-033, RG-35). Les droits sont vérifiés par l'appelant. */
final readonly class Fondateurs
{
    public function __construct(
        private EntityManagerInterface $em,
        private Controles $controles,
        private Calendrier $calendrier,
        #[Autowire(param: 'app.fondateur.telephone_requis')]
        private bool $telephoneRequis,
        #[Autowire(param: 'app.fondateur.email_requis')]
        private bool $emailRequis,
    ) {
    }

    public function enregistrer(Etablissement $etablissement, SaisieFondateur $saisie, Utilisateur $auteur): void
    {
        $fondateur = $this->de($etablissement);
        // Rien de saisi : le dossier est simplement incomplet. Un fondateur enregistré, lui, ne s'efface pas.
        if (null === $fondateur && $saisie->estVide()) {
            return;
        }
        $controle = $this->controles->ouvrir();
        $morale = TypePersonne::Morale === $saisie->typePersonne;
        $nom = Controle::texte($morale ? $saisie->raisonSociale : $saisie->nom);
        $telephone = Controle::texte($saisie->telephone);
        $email = null === $saisie->email ? null : Controle::texte(mb_strtolower($saisie->email));
        foreach ([
            'type_personne' => null === $saisie->typePersonne,
            $morale ? 'raison_sociale' : 'nom' => null !== $saisie->typePersonne && null === $nom,
            'telephone' => $this->telephoneRequis && null === $telephone,
            'email' => $this->emailRequis && null === $email,
        ] as $champ => $manque) {
            if ($manque) {
                $controle->refuser($champ, 'referentiel.requis');
            }
        }
        $controle->terminer($saisie);

        $fondateur ??= new Fondateur($etablissement);
        if ($morale) {
            $fondateur->definirPersonneMorale((string) $nom, Controle::texte($saisie->representantLegal));
        } else {
            $fondateur->definirPersonnePhysique((string) $nom, $saisie->sexe, Controle::texte($saisie->profession));
        }
        $fondateur->telephone = $telephone;
        $fondateur->email = $email;
        $fondateur->adresse = Controle::texte($saisie->adresse);
        $this->em->persist($fondateur);
        $etablissement->marquerModifie($auteur, $this->calendrier->maintenant());
        try {
            $this->em->flush();
        } catch (UniqueConstraintViolationException) {
            throw new ErreurMetier('erreur.conflit', statut: 409);
        }
    }

    /** @return array<string, string|null>|null */
    public function presenter(Etablissement $etablissement): ?array
    {
        $fondateur = $this->de($etablissement);

        return null === $fondateur ? null : [
            'type_personne' => $fondateur->getTypePersonne()->value,
            'nom' => $fondateur->getNom(),
            'sexe' => $fondateur->getSexe()?->value,
            'profession' => $fondateur->getProfession(),
            'raison_sociale' => $fondateur->getRaisonSociale(),
            'representant_legal' => $fondateur->getRepresentantLegal(),
            'telephone' => $fondateur->telephone,
            'email' => $fondateur->email,
            'adresse' => $fondateur->adresse,
        ];
    }

    private function de(Etablissement $etablissement): ?Fondateur
    {
        return $this->em->getRepository(Fondateur::class)->findOneBy(['etablissement' => $etablissement]);
    }
}

<?php

declare(strict_types=1);

namespace App\Extension;

use App\Acces\Droits;
use App\Acces\Permission;
use App\Etablissement\Entity\Acte;
use App\Etablissement\Entity\Etablissement;
use App\Notification\Destinataires;
use App\Notification\Evenement;
use App\Notification\Notifier;
use App\Utilisateur\Entity\Utilisateur;

/** Qui prévenir à chaque étape d'une extension, jamais l'auteur de l'action. */
final readonly class Avis
{
    public function __construct(private Notifier $notifier, private Destinataires $destinataires, private Droits $droits)
    {
    }

    public function aAppliquer(Etablissement $e, Utilisateur $auteur): void
    {
        $this->notifier->notifierPerimetre(self::surFiche('EXTENSION_A_APPLIQUER', $e), $e, $auteur);
    }

    public function appliquee(Acte $acte, Utilisateur $auteur): void
    {
        $agent = $acte->getSaisiPar();
        if (null !== $agent && $agent !== $auteur) {
            $this->notifier->notifierComptes(self::surFiche('EXTENSION_APPLIQUEE', $acte->getEtablissement()), $agent);
        }
    }

    /** La DESG est informée, sans pouvoir s'y opposer [À CONFIRMER : docs/12, question 19]. */
    public function passageAAppliquer(Acte $acte, Utilisateur $auteur, bool $nouveau): void
    {
        $e = $acte->getEtablissement();
        $comptes = array_filter(
            $this->destinataires->pour(Permission::ExtensionTechniqueInitier, $e, superAdmin: false),
            fn (Utilisateur $compte): bool => $compte !== $auteur && $this->droits->peutAppliquerExtensionTechnique($compte, $e),
        );
        // La fiche leur est encore fermée : l'avis mène à l'extension, et ne cite pas l'identifiant de l'établissement.
        $this->notifier->notifierComptes(new Evenement('EXTENSION_TECHNIQUE_A_APPLIQUER', self::parametres($e), '/extensions-techniques/'.$acte->getId(), 'acte', $acte->getId()), ...$comptes);
        if ($nouveau) {
            $this->notifier->notifierPerimetre(self::surFiche('EXTENSION_TECHNIQUE_SAISIE', $e), $e, $auteur);
        }
    }

    public function passageRetire(Etablissement $e, Utilisateur $auteur): void
    {
        $this->notifier->notifierPerimetre(self::surFiche('EXTENSION_TECHNIQUE_RETIREE', $e), $e, $auteur);
    }

    /** À appeler avant le transfert : ensuite, la DESG n'est plus la direction qui gère. */
    public function passageApplique(Etablissement $e, Utilisateur $auteur): void
    {
        $this->notifier->notifierPerimetre(self::surFiche('EXTENSION_TECHNIQUE_APPLIQUEE', $e), $e, $auteur);
    }

    private static function surFiche(string $type, Etablissement $e): Evenement
    {
        return new Evenement($type, self::parametres($e), '/etablissements/'.$e->getId(), 'etablissement', $e->getId());
    }

    /** @return array<string, string> */
    private static function parametres(Etablissement $e): array
    {
        return ['nom' => $e->getNom(), 'matricule' => (string) $e->getMatricule()];
    }
}

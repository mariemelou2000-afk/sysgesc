<?php

declare(strict_types=1);

namespace App\Import\Traitement;

use App\Codification\MatriculeDecode;
use App\Etablissement\Sexe;
use App\Etablissement\TypePersonne;
use App\Import\Message;
use App\Import\Modele\Colonne;
use App\Import\Rapprochement\Element;

/** Ligne comprise : valeurs rapprochées des listes, avec ce qui a été refusé ou signalé. Une valeur vide n'était pas renseignée. */
final class DonneesLigne
{
    /** @var list<Message> */
    public array $erreurs = [];
    /** @var list<Message> */
    public array $avertissements = [];

    public ?MatriculeDecode $matricule = null;
    public ?string $nom = null;
    /** @var array<string, Element> par colonne à liste, natures exceptées */
    public array $elements = [];
    /** @var list<Element> */
    public array $natures = [];
    /** @var array<string, string> colonnes de texte simple, déjà contrôlées */
    public array $textes = [];
    /** @var array<string, array{reference: string, date: \DateTimeImmutable}> creation, ouverture, transformation */
    public array $actes = [];
    /** @var array{numeric-string, numeric-string}|null */
    public ?array $position = null;
    public ?\DateTimeImmutable $dateStatut = null;
    /** Texte de la raison « Autres ». */
    public ?string $raisonAutre = null;
    /** Raison absente de la liste, reprise comme texte si le statut en demande une. */
    public ?string $raisonLibre = null;
    public ?TypePersonne $fondateurType = null;
    public ?Sexe $fondateurSexe = null;
    public ?\DateTimeImmutable $chefPriseFonction = null;
    public ?\DateTimeImmutable $dateRn = null;

    public function element(Colonne $colonne): ?Element
    {
        return $this->elements[$colonne->value] ?? null;
    }

    public function texte(Colonne $colonne): ?string
    {
        return $this->textes[$colonne->value] ?? null;
    }

    /** @param array<string, string|int|array{fr: string, en: string}> $parametres */
    public function refuser(string $cle, ?Colonne $colonne = null, array $parametres = []): void
    {
        $this->erreurs[] = new Message("ligne.$cle", $parametres, $colonne?->value);
    }

    /** @param array<string, string|int|array{fr: string, en: string}> $parametres */
    public function avertir(string $cle, ?Colonne $colonne = null, array $parametres = []): void
    {
        $this->avertissements[] = new Message("ligne.$cle", $parametres, $colonne?->value);
    }
}

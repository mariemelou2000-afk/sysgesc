<?php

declare(strict_types=1);

namespace App\Tests;

use App\Etablissement\Entity\Acte;
use App\Etablissement\Entity\Etablissement;
use App\Etablissement\Entity\Fondateur;
use App\Etablissement\Entity\PieceJointe;
use App\Fichier\FichierDepose;
use App\Referentiel\EffetExtension;
use App\Referentiel\Entity\Arrondissement;
use App\Referentiel\Entity\Branche;
use App\Referentiel\Entity\Cycle;
use App\Referentiel\Entity\Departement;
use App\Referentiel\Entity\ModeFonctionnement;
use App\Referentiel\Entity\NatureTechnique;
use App\Referentiel\Entity\Ordre;
use App\Referentiel\Entity\RaisonNonFonctionnel;
use App\Referentiel\Entity\Referentiel;
use App\Referentiel\Entity\Regime;
use App\Referentiel\Entity\Region;
use App\Referentiel\Entity\SousSysteme;
use App\Referentiel\Entity\StatutEtablissement;
use App\Referentiel\Entity\TypeActe;
use App\Referentiel\Entity\TypeEnseignement;
use App\Referentiel\Entity\TypeExtension;
use App\Referentiel\Entity\TypePiece;
use App\Referentiel\Entity\Zone;
use App\Referentiel\Secteur;
use App\Utilisateur\Entity\Utilisateur;
use App\Utilisateur\Role;

/** Listes nécessaires à une fiche, avec les codes livrés, et de vraies fiches. */
trait JeuEtablissements
{
    use JeuDirections;

    protected const string ADRESSE = '/api/etablissements';

    protected function creerListes(): void
    {
        $this->creerDirections();
        $general = new TypeEnseignement('GENERAL', 'Général', 'General', $this->directions['DESG']);
        $technique = new TypeEnseignement('TECHNIQUE', 'Technique', 'Technical', $this->directions['DESTP']);
        $polyvalent = new TypeEnseignement('POLYVALENT', 'Polyvalent', 'Comprehensive', $this->directions['DESTP']);
        $technique->necessiteNatures = $polyvalent->necessiteNatures = true;
        $this->branches['NORMAL_GENERAL']->typeEnseignement->necessiteBranche = true;

        $ouvert = new StatutEtablissement('OUVERT_FONCTIONNEL', 'Ouvert et fonctionnel', 'Open');
        $ouvert->defautCreation = $ouvert->selectionnableCreation = true;
        $nonFonctionnel = new StatutEtablissement('NON_FONCTIONNEL', 'Non fonctionnel', 'Non functional');
        $nonFonctionnel->selectionnableCreation = $nonFonctionnel->raisonRequise = true;

        $clandestin = new StatutEtablissement('CLANDESTIN', 'Clandestin', 'Not approved');
        $clandestin->excluProximite = true;

        $centre = new Region('CENTRE', 'Centre', 'Centre', '2');
        $mfoundi = new Departement('MFOUNDI', 'Mfoundi', 'Mfoundi', $centre);
        $littoral = new Region('LITTORAL', 'Littoral', 'Littoral', '5');
        $wouri = new Departement('WOURI', 'Wouri', 'Wouri', $littoral);

        foreach ([
            $general, $technique, $polyvalent, $ouvert, $nonFonctionnel, $clandestin,
            new RaisonNonFonctionnel('INSECURITE', 'Insécurité', 'Insecurity'), new RaisonNonFonctionnel('AUTRE', 'Autres', 'Others'),
            new Ordre('PUBLIC', 'Public', 'Government', Secteur::Public, '1'), new Ordre('PRIVE_LAIC', 'Privé laïc', 'Lay private', Secteur::Prive, '2'),
            new NatureTechnique('COMMERCIAL', 'Commercial', 'Commercial'), new NatureTechnique('INDUSTRIEL', 'Industriel', 'Industrial'),
            new SousSysteme('FRANCOPHONE', 'Francophone', 'French-speaking', 'F'), new SousSysteme('ANGLOPHONE', 'Anglophone', 'English-speaking', 'A'),
            new Cycle('PREMIER_CYCLE', 'Premier cycle', 'First cycle', 'P1'), new ModeFonctionnement('JOUR', 'Cours du jour', 'Day', 'J'),
            new Regime('EXTERNAT', 'Externat', 'Day school'), new Zone('URBAINE', 'Urbaine', 'Urban'),
            new TypePiece('ARRETE_CREATION', 'Arrêté de création', 'Creation order'), new TypePiece('ARRETE_OUVERTURE', "Arrêté d'ouverture", 'Opening order'), new TypePiece('ATTESTATION_SIGNEE', 'Attestation signée', 'Signed certificate'),
            new TypeActe('CREATION', 'Arrêté de création', 'Creation order'), new TypeActe('OUVERTURE', "Arrêté d'ouverture", 'Opening order'), new TypeActe('EXTENSION', "Arrêté d'extension", 'Extension order'),
            new TypeExtension('NOUVEAU_CYCLE', 'Nouveau cycle', 'New cycle', EffetExtension::Cycles), new TypeExtension('AUTRE', 'Autre extension', 'Other extension', EffetExtension::Aucun),
            new TypeExtension('AJOUT_ENSEIGNEMENT_TECHNIQUE', "Ajout de l'enseignement technique", 'Addition of technical education', EffetExtension::PassagePolyvalent),
            $centre, $littoral, $mfoundi, $wouri,
            new Arrondissement('YAOUNDE_1', 'Yaoundé 1', 'Yaoundé 1', $mfoundi), new Arrondissement('YAOUNDE_2', 'Yaoundé 2', 'Yaoundé 2', $mfoundi),
            new Arrondissement('DOUALA_1', 'Douala 1', 'Douala 1', $wouri),
        ] as $element) {
            $this->em()->persist($element);
        }
        $this->em()->flush();
    }

    /**
     * @template T of Referentiel
     *
     * @param class-string<T> $classe
     *
     * @return T
     */
    protected function element(string $classe, string $code): Referentiel
    {
        return $this->em()->getRepository($classe)->findOneBy(['code' => $code]) ?? self::fail("Élément absent : $code");
    }

    /** @param class-string<Referentiel> $classe */
    protected function idDe(string $classe, string $code): int
    {
        return (int) $this->element($classe, $code)->getId();
    }

    /** Fiche écrite « GENERAL », « GENERAL/PRIVE_LAIC » ou « NORMAL/PUBLIC/NORMAL_TECHNIQUE ». */
    protected function creerFiche(string $genre = 'GENERAL/PUBLIC', string $nom = 'Lycée de Test', ?string $arrondissement = null): Etablissement
    {
        [$type, $ordre, $branche] = [...explode('/', $genre), 'PUBLIC', ''];
        $type = $this->element(TypeEnseignement::class, $type);
        $fiche = new Etablissement(
            $nom, $type, $this->element(Ordre::class, $ordre),
            '' === $branche || !$type->necessiteBranche ? null : $this->element(Branche::class, $branche),
            $type->necessiteNatures ? [$this->element(NatureTechnique::class, 'COMMERCIAL')] : [],
            $this->element(StatutEtablissement::class, 'OUVERT_FONCTIONNEL'), new \DateTimeImmutable('2020-09-01'), null, new \DateTimeImmutable(),
        );
        if (null !== $arrondissement) {
            $fiche->arrondissement = $this->element(Arrondissement::class, $arrondissement);
        }
        $this->em()->persist($fiche);
        $this->em()->flush();

        return $fiche;
    }

    /** Fiche à laquelle rien ne manque pour être soumise ; l'arrêté de création est la seule pièce exigée. */
    protected function creerFicheComplete(string $genre = 'GENERAL/PUBLIC', string $nom = 'Lycée Complet', string $ouverture = '2026-09-01'): Etablissement
    {
        $fiche = $this->creerFiche($genre, $nom, 'YAOUNDE_1');
        \assert(null !== $fiche->arrondissement);
        $fiche->arrondissement->codeMatricule ??= '2FA';
        $fiche->sousSysteme = $this->element(SousSysteme::class, 'FRANCOPHONE');
        $fiche->cycle = $this->element(Cycle::class, 'PREMIER_CYCLE');
        $fiche->modeFonctionnement = $this->element(ModeFonctionnement::class, 'JOUR');
        $fiche->regime = $this->element(Regime::class, 'EXTERNAT');
        if ($fiche->aUnFondateur()) {
            $fondateur = new Fondateur($fiche);
            $fondateur->definirPersonneMorale('Groupe Essai', null);
            $this->em()->persist($fondateur);
        }
        $type = $this->element(TypePiece::class, 'ARRETE_CREATION');
        $type->obligatoireValidation = true;
        $deposant = $this->em()->getRepository(Utilisateur::class)->findOneBy(['email' => 'depot@minesec.test']) ?? $this->creerUtilisateur('depot@minesec.test');
        $piece = new PieceJointe($fiche, $type, new FichierDepose('pieces/essai.pdf', 'essai.pdf', 1, 'application/pdf', str_repeat('0', 64)), $deposant, new \DateTimeImmutable());
        $direction = $fiche->getDirectionCourante();
        array_map($this->em()->persist(...), [
            $piece,
            new Acte($fiche, $this->element(TypeActe::class, 'CREATION'), null, $direction, 'N° 1', new \DateTimeImmutable('1890-09-01'), null, $piece),
            new Acte($fiche, $this->element(TypeActe::class, 'OUVERTURE'), null, $direction, 'N° 2', new \DateTimeImmutable($ouverture), null, null),
        ]);
        $this->em()->flush();

        return $fiche;
    }

    /** Champs que l'API n'écrit pas encore : matricule, transfert… */
    protected function forcer(Etablissement $fiche, string $sql): void
    {
        $this->em()->getConnection()->executeStatement("UPDATE etablissement SET $sql WHERE id = ".$fiche->getId());
        $this->em()->refresh($fiche);
    }

    /** Compte connecté, au périmètre écrit comme dans delimiter() ; le même à chaque appel identique. */
    protected function agir(Role $role, string ...$lignes): Utilisateur
    {
        $email = strtolower($role->value).crc32(implode('', $lignes)).'@minesec.test';
        $compte = $this->em()->getRepository(Utilisateur::class)->findOneBy(['email' => $email])
            ?? $this->delimiter($this->creerUtilisateur($email, role: $role), ...$lignes);
        $this->client->getCookieJar()->clear();
        $this->connecter($compte->getEmail());
        self::assertResponseIsSuccessful();

        return $compte;
    }

    /** Compte de cet établissement, connecté. */
    protected function agirPourEtablissement(Etablissement $fiche): Utilisateur
    {
        $compte = $this->creerUtilisateur('etablissement@minesec.test', role: Role::Etablissement);
        $compte->lierEtablissement((int) $fiche->getId());
        $this->em()->flush();
        $this->client->getCookieJar()->clear();
        $this->connecter($compte->getEmail());

        return $compte;
    }

    /** Valeur de la réponse, par exemple « statut.raison.code ». */
    protected function lu(string $chemin): mixed
    {
        $valeur = $this->corps();
        foreach (explode('.', $chemin) as $cle) {
            if (!\is_array($valeur) || !\array_key_exists($cle, $valeur)) {
                self::fail("Absent de la réponse : $chemin");
            }
            $valeur = $valeur[$cle];
        }

        return $valeur;
    }

    protected function idRecu(): int
    {
        $id = $this->lu('id');

        return \is_int($id) ? $id : self::fail('Identifiant absent.');
    }

    /** @return list<mixed> une colonne d'une liste de la réponse */
    protected function colonne(string $liste, string $cle = 'code'): array
    {
        $lignes = $this->lu($liste);

        return \is_array($lignes) ? array_column($lignes, $cle) : self::fail("Pas une liste : $liste");
    }

    /** @param array<string, string> $attendu champ => clé */
    protected function verifierRefus(array $attendu): void
    {
        self::assertResponseStatusCodeSame(422, (string) $this->client->getResponse()->getContent());
        self::assertSame($attendu, array_column((array) $this->corps()['violations'], 'cle', 'champ'));
    }
}

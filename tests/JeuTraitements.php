<?php

declare(strict_types=1);

namespace App\Tests;

use App\Etablissement\Entity\Etablissement;
use App\Referentiel\Entity\Arrondissement;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

/** Imports menés jusqu'au bout, avec la tâche planifiée. */
trait JeuTraitements
{
    use JeuImports;

    protected const string MATRICULE = '2FA1GSFJP14000099';

    /** Codes d'arrondissement : 2FA (Yaoundé 1), 2FB (Yaoundé 2), 5AA (Douala 1). */
    protected function creerCodesImport(): void
    {
        $this->creerCodes();
        foreach (['YAOUNDE_1' => '2FA', 'YAOUNDE_2' => '2FB', 'DOUALA_1' => '5AA'] as $code => $matricule) {
            $this->element(Arrondissement::class, $code)->codeMatricule = $matricule;
        }
        $this->em()->flush();
    }

    /**
     * Ligne complète et conforme, avec quelques colonnes différentes.
     *
     * @param array<string, string> $changements
     *
     * @return array<string, string>
     */
    protected static function ligne(array $changements = []): array
    {
        return [...[
            'matricule' => self::MATRICULE, 'nom' => 'Lycée Importé', 'ordre' => 'Public', 'type_enseignement' => 'Général', 'sous_systeme' => 'Francophone',
            'cycles' => 'Premier cycle', 'mode_fonctionnement' => 'Cours du jour', 'regime' => 'Externat', 'ref_creation' => 'N° 1/C', 'date_creation' => '15/03/1998',
            'ref_ouverture' => 'N° 2/O', 'date_ouverture' => '07/09/1999', 'arrondissement' => 'Yaoundé 1', 'fondateur_type' => 'Personne morale', 'fondateur_nom' => 'État',
        ], ...$changements];
    }

    /** @param array<string, string> ...$lignes toutes les colonnes citées par au moins une ligne */
    protected function deposer(array ...$lignes): string
    {
        $colonnes = array_keys(array_merge(...$lignes));
        $this->envoyerFichier($this->xlsx([$colonnes, ...array_map(static fn (array $l): array => array_map(static fn (string $c): string => $l[$c] ?? '', $colonnes), array_values($lignes))]));
        self::assertResponseStatusCodeSame(201, (string) $this->client->getResponse()->getContent());

        return self::IMPORTS.'/'.$this->idRecu();
    }

    /** @param array<string, string> ...$lignes */
    protected function simuler(array ...$lignes): string
    {
        $adresse = $this->deposer(...$lignes);
        $this->lancer($adresse, 'simulation');

        return $adresse;
    }

    /** @param array<string, string> ...$lignes */
    protected function importer(array ...$lignes): string
    {
        $adresse = $this->simuler(...$lignes);
        $this->lancer($adresse, 'execution');

        return $adresse;
    }

    protected function lancer(string $adresse, string $traitement): void
    {
        $this->envoyer('POST', "$adresse/$traitement");
        self::assertResponseStatusCodeSame(202, (string) $this->client->getResponse()->getContent());
        self::assertSame('EN_COURS', $this->lu('statut'));
        $this->consommer();
        $this->client->request('GET', $adresse);
        self::assertSame('TERMINE', $this->lu('statut'), (string) $this->client->getResponse()->getContent());
    }

    protected function consommer(int $messages = 1, string $file = 'imports'): void
    {
        \assert(null !== self::$kernel);
        $commande = new CommandTester((new Application(self::$kernel))->find('messenger:consume'));
        $commande->execute(['receivers' => [$file], '--limit' => $messages, '--time-limit' => 60, '--no-reset' => true]);
        $commande->assertCommandIsSuccessful();
    }

    /** @return array<string, int> */
    protected function compteurs(): array
    {
        $lus = $this->lu('compteurs');

        return \is_array($lus) ? array_filter(array_filter($lus, is_int(...)), is_string(...), \ARRAY_FILTER_USE_KEY) : self::fail();
    }

    /** @return list<array<string, mixed>> */
    protected function lignes(string $adresse, string $resultat = ''): array
    {
        $this->client->request('GET', "$adresse/lignes", ['resultat' => $resultat]);
        self::assertResponseIsSuccessful();
        /** @var list<array<string, mixed>> $lignes */
        $lignes = $this->lu('lignes');

        return $lignes;
    }

    /** Messages d'une ligne, réunis. */
    protected static function textes(mixed $messages): string
    {
        return implode("\n", array_map(strval(...), array_filter(array_column((array) $messages, 'message'), is_string(...))));
    }

    protected function fiche(string $matricule = self::MATRICULE): Etablissement
    {
        $this->em()->clear();

        return $this->em()->getRepository(Etablissement::class)->findOneBy(['matricule' => $matricule]) ?? self::fail("Absent : $matricule");
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Audit\Entity\JournalAudit;
use App\Tests\ApiTestCase;
use App\Tests\JeuRecherche;
use App\Utilisateur\Role;
use PHPUnit\Framework\Attributes\TestWith;

/** US-093 : filtres enregistrés et partagés. */
final class FiltresEnregistresTest extends ApiTestCase
{
    use JeuRecherche;

    private const string FILTRES = '/api/filtres';

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerListes();
    }

    public function testEnregistrerModifierSupprimer(): void
    {
        $this->agir(Role::Agent, 'DESG');
        $prives = self::filtre('SECTEUR', 'parmi', ['PRIVE']);
        $id = $this->enregistrer('Privés', $prives);
        self::assertSame(['Privés', $prives, 'PRIVE', true, null, true], array_map(fn (string $c): mixed => $this->lu("0.$c"), ['nom', 'filtre', 'portee', 'sien', 'auteur', 'utilisable']));

        $this->envoyer('POST', self::FILTRES, ['nom' => ' Privés ', 'filtre' => $prives]);
        $this->verifierRefus(['nom' => 'filtre_enregistre.nom_pris']);
        $this->envoyer('POST', self::FILTRES, ['nom' => ' ', 'filtre' => $prives]);
        $this->verifierRefus(['nom' => 'referentiel.requis']);
        $this->envoyer('PUT', self::FILTRES."/$id", ['nom' => 'Privés', 'recherche' => 'lycée']);
        self::assertResponseIsSuccessful();
        self::assertSame(['lycée', null], [$this->lu('0.recherche'), $this->lu('0.filtre')]);
        foreach (['filtre_enregistre.vide' => [], 'recherche.filtre_inconnu' => ['filtre' => self::filtre('INCONNU', 'oui')]] as $cle => $saisie) {
            $this->envoyer('POST', self::FILTRES, ['nom' => 'Autre'] + $saisie);
            self::assertResponseStatusCodeSame(422);
            self::assertSame($cle, $this->lu('cle'));
        }
        $this->envoyer('DELETE', self::FILTRES."/$id");
        self::assertSame([], $this->corps());
        self::assertCount(3, $this->em()->getRepository(JournalAudit::class)->findBy(['entite' => 'filtre_enregistre']));
    }

    /**
     * @param list<string> $lecteur périmètre de celui qui cherche
     */
    #[TestWith(['PERIMETRE', ['DESG/PRIVE'], true])]
    #[TestWith(['PERIMETRE', ['DESG'], true])]
    #[TestWith(['PERIMETRE', ['DESG/PRIVE', 'DEN'], false])]
    #[TestWith(['PERIMETRE', ['*'], false])]
    #[TestWith(['PERIMETRE', ['DESTP'], false])]
    #[TestWith(['PERIMETRE', [], false])]
    #[TestWith(['DIRECTION', ['DESG/PUBLIC', 'DEN'], true])]
    #[TestWith(['DIRECTION', ['DESTP'], false])]
    #[TestWith(['PRIVE', ['DESG'], false])]
    public function testPartage(string $portee, array $lecteur, bool $visible): void
    {
        $this->agir(Role::Directeur, 'DESG');
        $id = $this->enregistrer('Partagé', self::filtre('NOM', 'rempli'), $portee);
        $this->agir(Role::Agent, ...$lecteur);
        $this->client->request('GET', self::FILTRES);
        self::assertSame($visible ? ['Partagé'] : [], array_column($this->corps(), 'nom'));
        // Partagé ou non, seul l'auteur le modifie.
        foreach (['PUT', 'DELETE'] as $methode) {
            $this->envoyer($methode, self::FILTRES."/$id", ['nom' => 'Volé', 'recherche' => 'x']);
            self::assertResponseStatusCodeSame(404);
        }
    }

    /** CA : un filtre partagé n'élargit jamais les droits de celui qui l'ouvre. */
    public function testLePerimetreDuLecteurSApplique(): void
    {
        $this->creerFiche('GENERAL/PUBLIC', 'Public');
        $this->creerFiche('GENERAL/PRIVE_LAIC', 'Privé');
        $this->creerFiche('TECHNIQUE', 'Technique');
        $this->agir(Role::SuperAdmin);
        $this->enregistrer('Tous', self::filtre('NOM', 'rempli'), 'PERIMETRE');
        $this->enregistrer('Par fondateur', self::filtre('FONDATEUR_NOM', 'contient', 'Abena'), 'PERIMETRE');
        self::assertCount(3, $this->rechercher(self::filtre('NOM', 'rempli')));

        $this->agir(Role::Agent, 'DESG/PRIVE');
        $this->client->request('GET', self::FILTRES);
        self::assertSame(['Par fondateur', 'Tous'], array_column($this->corps(), 'nom'));
        /** @var array<string, mixed> $filtre */
        $filtre = $this->lu('1.filtre');
        self::assertSame(['Privé'], $this->rechercher($filtre));

        // Sans accès aux données personnelles, le nom cherché ne se lit pas non plus.
        $this->agir(Role::Consultation, 'DESG');
        $this->client->request('GET', self::FILTRES);
        self::assertSame(['Tous'], array_column($this->corps(), 'nom'));
    }

    public function testDroits(): void
    {
        $saisie = ['nom' => 'Test', 'recherche' => 'x'];
        $this->agir(Role::Agent, 'DESG');
        foreach (['PERIMETRE', 'DIRECTION'] as $portee) {
            $this->envoyer('POST', self::FILTRES, ['portee' => $portee] + $saisie);
            self::assertResponseStatusCodeSame(403);
        }
        $this->agir(Role::SuperAdmin);
        $this->envoyer('POST', self::FILTRES, ['portee' => 'DIRECTION'] + $saisie);
        self::assertSame('filtre_enregistre.sans_direction', $this->lu('cle'));

        $this->agirPourEtablissement($this->creerFiche());
        $appels = [['GET', ''], ['POST', ''], ['PUT', '/1'], ['DELETE', '/1']];
        foreach ($appels as [$methode, $suite]) {
            $this->envoyer($methode, self::FILTRES.$suite, $saisie);
            self::assertResponseStatusCodeSame(403, $methode);
        }
        $this->client->getCookieJar()->clear();
        $this->client->request('GET', self::FILTRES);
        self::assertResponseStatusCodeSame(401);
    }

    /** @param array<string, mixed> $filtre */
    private function enregistrer(string $nom, array $filtre, string $portee = 'PRIVE'): int
    {
        $this->envoyer('POST', self::FILTRES, ['nom' => $nom, 'filtre' => $filtre, 'portee' => $portee]);
        self::assertResponseStatusCodeSame(201);
        foreach ($this->corps() as $enregistre) {
            if (\is_array($enregistre) && $nom === $enregistre['nom'] && \is_int($enregistre['id'])) {
                return $enregistre['id'];
            }
        }
        self::fail('Filtre absent.');
    }
}

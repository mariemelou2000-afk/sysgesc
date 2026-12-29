<?php

declare(strict_types=1);

namespace App\Tests\Recette;

use App\CompteEtablissement\Entity\DemandeCompte;
use App\Notification\Entity\Notification;
use App\Referentiel\Entity\StatutEtablissement;
use App\Tests\ApiTestCase;
use App\Tests\JeuInscriptions;
use App\Tests\JeuRecette;
use App\Utilisateur\Role;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** US-084, scénario 11 de docs/11. */
final class CompteEtablissementTest extends ApiTestCase
{
    use JeuInscriptions;
    use JeuRecette;

    private string $matricule = '';

    #[TestWith(['PUBLIC'])]
    #[TestWith(['PRIVE_LAIC'])]
    public function testScenario11CreationFermetureReouverture(string $ordre): void
    {
        $adresse = $this->immatriculerAvecChef($ordre);
        $this->sePresenter();
        $this->reussir('identification');
        $this->envoyer('POST', self::INSCRIPTION.'/code', ['code' => $this->codeRecu()]);
        $this->reussir('code');
        $this->demanderCompte();
        $this->reussir('compte');
        $this->client->getCookieJar()->clear();
        $jeton = $this->jetonRecu('/inscription/confirmer');
        $this->envoyer('POST', self::INSCRIPTION.'/confirmation', ['jeton' => $jeton]);
        $this->reussir('confirmation');
        $this->client->getCookieJar()->clear();
        $this->connecter(self::TITULAIRE);
        $this->reussir('connexion');
        $this->lire($adresse);
        $session = $this->client->getCookieJar()->all();

        $this->changerStatut($adresse, 'FERME');
        $this->client->getCookieJar()->clear();
        array_map($this->client->getCookieJar()->set(...), $session);
        $this->client->request('GET', $adresse);
        self::assertResponseStatusCodeSame(401, 'session coupée aussitôt');
        $this->client->getCookieJar()->clear();
        $this->connecter(self::TITULAIRE);
        self::assertResponseStatusCodeSame(401);
        $this->envoyer('POST', '/api/mot-de-passe/demande', ['email' => self::TITULAIRE]);
        self::assertResponseStatusCodeSame(202, 'réponse générique');
        self::assertEmailCount(0);
        $this->sePresenter();
        self::assertResponseStatusCodeSame(422, 'création refusée');

        $this->changerStatut($adresse, 'OUVERT_FONCTIONNEL');
        $this->client->getCookieJar()->clear();
        $this->connecter(self::TITULAIRE);
        $this->reussir('accès rétabli');
        $this->lire($adresse);
    }

    public function testScenario11SixTentatives(): void
    {
        $this->immatriculerAvecChef('PUBLIC');
        $agent = $this->agir(Role::Agent, 'DESG');
        $this->client->getCookieJar()->clear();
        for ($i = 1; $i <= 6; ++$i) {
            $this->sePresenter(['nom' => 'Autre nom']);
            self::assertResponseStatusCodeSame($i < 6 ? 422 : 429);
        }
        $this->sePresenter();
        $this->refuser(429, 'inscription.bloquee');
        self::assertSame(1, $this->em()->getRepository(Notification::class)->count(['type' => 'INSCRIPTION_SUSPECTE', 'destinataire' => $agent->getId()]));
    }

    public function testScenario11SansChef(): void
    {
        $this->immatriculerAvecChef('PUBLIC');
        $this->em()->getConnection()->executeStatement('DELETE FROM chef_etablissement');
        $this->sePresenter();
        self::assertResponseIsUnprocessable('sans chef, l’identité ne se vérifie pas en ligne');
        $chemin = tempnam(sys_get_temp_dir(), 'justif') ?: self::fail();
        file_put_contents($chemin, "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF");
        $preuve = $this->preuve();
        $jeton = $this->session()['jeton_csrf'];
        $this->client->request('POST', self::INSCRIPTION.'/demande', [
            'matricule' => $this->matricule, 'nom' => 'Lycée de Mbalmayo', 'chef' => 'Nouveau Chef', 'reference' => 'O Lycée de Mbalmayo', 'demandeur_nom' => 'Essai', 'demandeur_prenom' => 'Jeanne',
            'email' => self::TITULAIRE, 'telephone' => '699 00 11 22', 'langue' => 'fr', 'conditions' => '1', 'preuve' => $preuve,
        ], ['fichier' => new UploadedFile($chemin, 'nomination.pdf', 'application/pdf', test: true)], ['HTTP_X_CSRF_TOKEN' => \is_string($jeton) ? $jeton : '', 'HTTP_ACCEPT' => 'application/json']);
        self::assertResponseStatusCodeSame(202, (string) $this->client->getResponse()->getContent());
        self::assertSame(1, $this->em()->getRepository(DemandeCompte::class)->count([]));
    }

    /** @return string adresse de la fiche */
    private function immatriculerAvecChef(string $ordre): string
    {
        $this->initialiserSequence(10);
        $this->agir(Role::Agent, 'DESG');
        $id = $this->saisirDossier('Lycée de Mbalmayo', $ordre, '5EM', soumettre: false);
        $adresse = self::ADRESSE."/$id";
        $this->envoyer('PUT', "$adresse/contacts", ['email' => self::CONTACT]);
        $this->reussir('contacts');
        $this->envoyer('PUT', "$adresse/chefs", ['chefs' => [['nom' => 'Mme ESSAI Jeanne Marie', 'date_prise_fonction' => '2026-09-01']]]);
        $this->reussir('chefs');
        $this->envoyer('POST', "$adresse/dossier/soumission");
        $this->reussir('soumission');
        $this->agir(Role::Responsable, 'DESG');
        $this->matricule = $this->validerDossier($id);
        $this->client->getCookieJar()->clear();

        return $adresse;
    }

    /** @param array<string, string> $changements */
    private function sePresenter(array $changements = []): void
    {
        $this->identifier([...['matricule' => $this->matricule, 'reference' => 'O Lycée de Mbalmayo'], ...$changements]);
    }

    private function changerStatut(string $adresse, string $code): void
    {
        $this->agir(Role::Agent, 'DESG');
        $this->envoyer('PUT', "$adresse/statut", ['statut' => $this->idDe(StatutEtablissement::class, $code), 'depuis' => (new \DateTimeImmutable('now', new \DateTimeZone('Africa/Douala')))->format('Y-m-d')]);
        $this->reussir('statut');
    }
}

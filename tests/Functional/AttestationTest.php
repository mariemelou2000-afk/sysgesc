<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Attestation\Entete;
use App\Attestation\Entity\Attestation;
use App\Audit\ActionAudit;
use App\Audit\Entity\JournalAudit;
use App\Commun\Langue\Libelleur;
use App\Etablissement\Entity\Etablissement;
use App\Etablissement\Entity\Fondateur;
use App\Referentiel\Entity\UniteOrganisationnelle;
use App\Referentiel\Secteur;
use App\Tests\ApiTestCase;
use App\Tests\JeuMatricules;
use App\Utilisateur\Role;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Contracts\Translation\TranslatorInterface;

/** US-045 : génération de l'attestation Word (docs/09, RG-80). */
final class AttestationTest extends ApiTestCase
{
    use JeuMatricules;

    private Etablissement $fiche;

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerCodes();
        $this->fiche = $this->immatriculer();
    }

    /** CA : les en-têtes suivent la direction et la sous-direction ; le numéro saisi est conservé. */
    public function testDocumentGenere(): void
    {
        [, $service] = $this->creerUnites();
        $fondateur = new Fondateur($this->fiche); // public : enregistré avant la règle RG-35, il reste imprimé
        $fondateur->definirPersonneMorale('Frères & Sœurs <SARL> ${MATRICULE}', null);
        $this->em()->persist($fondateur);
        $this->em()->flush();
        $this->agir(Role::Agent, 'DESG');
        $this->client->request('GET', '/api/etablissements/'.$this->fiche->getId());
        self::assertTrue($this->lu('droits.attestation'));
        $this->client->request('GET', $this->adresse());
        self::assertSame([true, true, true], [$this->lu('possible'), $this->lu('gabarit_provisoire'), $this->lu('rn_modifiable')]);
        self::assertSame(['N°____/MINESEC/SG/DESG', 'N°____/MINESEC/SG/DESG/SDSGEPUB', 'N°____/MINESEC/SG/DESG/SDSGEPUB/SFS'], $this->colonne('unites', 'numero'), 'sans les unités du privé');

        $this->generer(['numero' => 'N° 0042/MINESEC/SG/DESG/SDSGEPUB/SFS', 'date' => '2026-12-28', 'unite' => $service->getId()]);
        self::assertSame(['N° 0042/MINESEC/SG/DESG/SDSGEPUB/SFS'], $this->colonne('attestations', 'numero'));
        self::assertSame('N° 0042/MINESEC/SG/DESG/SDSGEPUB/SFS', $this->lu('proposition.numero'), 'conservé pour la version suivante');
        self::assertFalse($this->lu('rn_modifiable'));

        $xml = $this->document(1);
        $texte = html_entity_decode((string) preg_replace('/<[^>]+>/', '|', $xml), \ENT_QUOTES | \ENT_XML1);
        foreach ([
            'DESG', 'SOUS-DIRECTION PUBLIQUE', 'PUBLIC SUB-DEPARTMENT', 'SERVICE DU FICHIER', 'RECORDS SERVICE', 'N° 0042/MINESEC/SG/DESG/SDSGEPUB/SFS',
            'Lycée Complet', 'N° 1, 01/09/1890', 'N° 2, 01/09/2026', 'Premier cycle — Général', 'First cycle — General', 'Francophone / French-speaking', 'Public / Government',
            'Cours du jour, Externat', 'Yaoundé 1, Mfoundi, Centre', 'Frères & Sœurs <SARL> $ {MATRICULE}', 'Yaoundé, le 28/12/2026',
            'RN 4526 du '.(new \DateTimeImmutable('now', new \DateTimeZone('Africa/Douala')))->format('d/m/Y'),
        ] as $attendu) {
            self::assertStringContainsString($attendu, $texte);
        }
        // Un caractère par case, dans l'ordre.
        self::assertStringContainsString('2FA1GSFJP14526126', str_replace('|', '', $texte));
        self::assertStringNotContainsString('${', $xml, 'aucune balise oubliée');
        self::assertStringContainsString('<v:imagedata', $xml);
        self::assertTrue((new \DOMDocument())->loadXML($xml));
    }

    /** CA : regénérer crée une version. Le QR code, lui, ne change pas avant la signature. */
    public function testRegenererCreeUneVersion(): void
    {
        $agent = $this->agir(Role::Agent, 'DESG');
        $this->generer(['numero' => 'N° 1']);
        $verification = $this->colonne('attestations', 'verification');
        $premier = $this->document(1);
        $this->generer(['numero' => 'N° 2']);
        self::assertSame([$verification, ['N° 2']], [$this->colonne('attestations', 'verification'), $this->colonne('attestations', 'numero')]);
        self::assertMatchesRegularExpression('#^https://sysgesc\.test/verifier/[0-9a-f]{32}$#', \is_string($verification[0]) ? $verification[0] : '');
        self::assertSame([[2, 1], ['N° 2', 'N° 1']], [$this->colonne('attestations.0.versions', 'numero'), $this->colonne('attestations.0.versions', 'numero_attestation')]);
        self::assertSame($premier, $this->document(1), "l'ancienne version reste archivée");
        self::assertStringContainsString('N° 2', $this->document(2));

        $journal = $this->em()->getRepository(JournalAudit::class);
        self::assertSame(3, $journal->count(['entite' => 'attestation_version', 'action' => ActionAudit::Telechargement, 'utilisateurId' => $agent->getId()]));
        self::assertSame(1, $journal->count(['entite' => 'attestation', 'action' => ActionAudit::Creation]));
        self::assertSame(1, $journal->count(['entite' => 'attestation', 'action' => ActionAudit::Modification]));
    }

    /** Le début du numéro se règle, sans barre en trop. */
    #[TestWith(['MINESEC/CAB', 'N°____/MINESEC/CAB/DESG'])]
    #[TestWith(['/MINESEC/', 'N°____/MINESEC/DESG'])]
    #[TestWith(['', 'N°____/DESG'])]
    public function testPrefixeDuNumero(string $prefixe, string $attendu): void
    {
        $c = self::getContainer();
        $entete = new Entete($this->em(), $c->get(Libelleur::class), $c->get(TranslatorInterface::class), $prefixe);
        self::assertSame($attendu, $entete->numero($this->fiche, null));
    }

    /** RG-15 : le RN se corrige avant la première attestation, plus après. */
    public function testRnModifiableAvantLaPremiereAttestation(): void
    {
        $this->agir(Role::Agent, 'DESG');
        $this->generer(['numero_rn' => '77', 'date_rn' => '2026-12-09']);
        self::assertStringContainsString('RN 77 du 09/12/2026', $this->document(1));
        $this->envoyer('POST', $this->adresse(), ['numero' => 'N° 1', 'ville' => 'Yaoundé', 'numero_rn' => '88', 'date_rn' => '2026-12-10']);
        $this->verifierRefus(['numero_rn' => 'attestation.rn_definitif', 'date_rn' => 'attestation.rn_definitif']);
        self::assertSame('1', $this->em()->getConnection()->fetchOne('SELECT CAST(COUNT(*) AS CHAR) FROM attestation_version'), 'aucun document généré');
        $this->generer(['numero_rn' => '77', 'date_rn' => '2026-12-09']);
        self::assertSame(['77', '2026-12-09'], [$this->lu('proposition.numero_rn'), $this->lu('proposition.date_rn')]);
    }

    /** Date vide : à compléter à la main. Unité absente ou sans anglais : signalée avant la génération. */
    public function testDateVideEtEnTeteIncomplet(): void
    {
        [$sousDirection] = $this->creerUnites();
        $sousDirection->definirLibelles('Sous-direction publique', null);
        $this->em()->flush();
        $this->agir(Role::Agent, 'DESG');
        $this->client->request('GET', $this->adresse());
        $alertes = $this->colonne('unites', 'alertes');
        self::assertIsArray($alertes[0]);
        self::assertCount(2, $alertes[0], 'ni sous-direction, ni service');
        self::assertIsArray($alertes[1]);
        self::assertStringContainsString("n'a pas de libellé anglais", implode(' ', array_filter($alertes[1], is_string(...))));
        $this->generer();
        self::assertStringContainsString('Yaoundé, le ____/____/______', strip_tags($this->document(1)));
    }

    public function testSaisieRefusee(): void
    {
        [, , $prive] = $this->creerUnites();
        $this->agir(Role::Agent, 'DESG');
        $this->envoyer('POST', $this->adresse(), ['numero' => ' ', 'ville' => '']);
        $this->verifierRefus(['numero' => 'referentiel.requis', 'ville' => 'referentiel.requis']);
        $this->envoyer('POST', $this->adresse(), ['numero' => 'N° 1', 'ville' => 'Yaoundé', 'date' => '31/12/2026', 'unite' => $prive->getId()]);
        $this->verifierRefus(['date' => 'date.invalide', 'unite' => 'referentiel.valeur_inconnue']);
        self::assertSame(0, $this->em()->getRepository(Attestation::class)->count());

        $sans = $this->creerFicheComplete(nom: 'Sans matricule');
        $this->envoyer('POST', self::ADRESSE.'/'.$sans->getId().'/attestations', ['numero' => 'N° 1', 'ville' => 'Yaoundé']);
        self::assertSame([409, 'attestation.non_immatricule'], [$this->client->getResponse()->getStatusCode(), $this->lu('cle')]);
    }

    #[TestWith([Role::Directeur, 'DESG', 200])]
    #[TestWith([Role::Responsable, 'DESG/PUBLIC', 200])]
    #[TestWith([Role::Agent, 'DESG', 200])]
    #[TestWith([Role::SuperAdmin, '', 200])]
    #[TestWith([Role::Consultation, '*', 403])]
    #[TestWith([Role::Agent, 'DESG/PRIVE', 404])]
    #[TestWith([Role::Directeur, 'DESTP', 404])]
    public function testAcces(Role $role, string $perimetre, int $attendu): void
    {
        $this->agir(Role::Agent, 'DESG');
        $this->generer();
        $fichier = $this->adresseFichier(1);
        $this->agir($role, ...('' === $perimetre ? [] : [$perimetre]));
        foreach ([$this->adresse(), $fichier] as $adresse) {
            $this->client->request('GET', $adresse);
            self::assertResponseStatusCodeSame($attendu, $adresse);
        }
        $this->envoyer('POST', $this->adresse(), ['numero' => 'N° 9', 'ville' => 'Yaoundé']);
        self::assertResponseStatusCodeSame(200 === $attendu ? 201 : $attendu);
    }

    public function testNiAnonymeNiCompteEtablissement(): void
    {
        $this->client->request('GET', $this->adresse());
        self::assertResponseStatusCodeSame(401);
        $this->agirPourEtablissement($this->fiche);
        $this->client->request('GET', $this->adresse());
        self::assertResponseStatusCodeSame(403);
        $this->envoyer('POST', $this->adresse(), ['numero' => 'N° 9', 'ville' => 'Yaoundé']);
        self::assertResponseStatusCodeSame(403);
    }

    /** L'attestation d'un autre établissement est introuvable. */
    public function testAttestationDUnAutre(): void
    {
        $this->agir(Role::Agent, 'DESG');
        $this->generer();
        $autre = $this->creerFiche('GENERAL', 'Autre');
        $this->client->request('GET', str_replace('/'.$this->fiche->getId().'/', '/'.$autre->getId().'/', $this->adresseFichier(1)));
        self::assertResponseStatusCodeSame(404);
    }

    /** @param array<string, mixed> $saisie */
    private function generer(array $saisie = []): void
    {
        $this->envoyer('POST', $this->adresse(), [...['numero' => 'N° 1', 'ville' => 'Yaoundé'], ...$saisie]);
        self::assertResponseStatusCodeSame(201, (string) $this->client->getResponse()->getContent());
    }

    private function adresse(): string
    {
        return self::ADRESSE.'/'.$this->fiche->getId().'/attestations';
    }

    private function adresseFichier(int $version): string
    {
        $id = $this->em()->getConnection()->fetchOne('SELECT MAX(id) FROM attestation');

        return $this->adresse().'/'.(is_numeric($id) ? $id : 0)."/versions/$version/fichier";
    }

    /** Contenu principal du .docx téléchargé. */
    private function document(int $version): string
    {
        $adresse = $this->adresse();
        $this->client->request('GET', $this->adresseFichier($version));
        self::assertResponseIsSuccessful();
        $reponse = $this->client->getResponse();
        self::assertInstanceOf(BinaryFileResponse::class, $reponse);
        self::assertStringContainsString("attestation-2FA1GSFJP14526126-v$version.docx", (string) $reponse->headers->get('Content-Disposition'));
        $archive = new \ZipArchive();
        self::assertTrue($archive->open($reponse->getFile()->getPathname()));
        $xml = (string) $archive->getFromName('word/document.xml');
        $archive->close();
        // Remet la présentation en réponse courante, pour la suite du test.
        $this->client->request('GET', $adresse);

        return $xml;
    }

    /** @return array{UniteOrganisationnelle, UniteOrganisationnelle, UniteOrganisationnelle} sous-direction publique, son service, sous-direction privée */
    private function creerUnites(): array
    {
        $desg = $this->fiche->getDirectionCourante();
        $publique = new UniteOrganisationnelle('SDPUB', 'Sous-direction publique', 'Public sub-department', $desg);
        $service = new UniteOrganisationnelle('SFS', 'Service du fichier', 'Records service', $desg);
        $privee = new UniteOrganisationnelle('SDPRI', 'Sous-direction privée', 'Private sub-department', $desg);
        $publique->sigle = 'SDSGEPUB';
        $service->sigle = 'SFS';
        $service->parent = $publique;
        $publique->secteur = Secteur::Public;
        $privee->secteur = Secteur::Prive;
        array_map($this->em()->persist(...), [$publique, $service, $privee]);
        $this->em()->flush();

        return [$publique, $service, $privee];
    }
}

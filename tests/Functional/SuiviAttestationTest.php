<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Audit\ActionAudit;
use App\Audit\Entity\JournalAudit;
use App\Etablissement\Entity\Etablissement;
use App\Referentiel\Entity\TypePiece;
use App\Tests\ApiTestCase;
use App\Tests\JeuMatricules;
use App\Utilisateur\Role;
use Doctrine\DBAL\Exception\DriverException;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** US-046 : signature, remise, annulation et page publique de vérification (docs/09 §4 et §5, RG-81 à RG-83). */
final class SuiviAttestationTest extends ApiTestCase
{
    use JeuMatricules;

    private const string PDF = "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF";
    private Etablissement $fiche;

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerCodes();
        $this->fiche = $this->immatriculer();
        $this->agir(Role::Agent, 'DESG');
        $this->envoyer('POST', $this->adresse(), ['numero' => 'N° 1', 'ville' => 'Yaoundé']);
        self::assertResponseStatusCodeSame(201);
    }

    public function testSignerPuisRemettre(): void
    {
        self::assertSame([['GENEREE'], [['scan', 'remise']]], [$this->colonne('attestations', 'statut'), $this->colonne('attestations', 'actions')]);
        $this->scanner('signée.pdf');
        self::assertResponseIsSuccessful();
        self::assertSame(['SIGNEE', 'signée.pdf'], [$this->lu('attestations.0.statut'), $this->lu('attestations.0.scan.nom')]);

        $this->client->request('GET', $this->adresse('/scan'));
        self::assertResponseIsSuccessful();
        self::assertSame(self::PDF, $this->client->getInternalResponse()->getContent());

        $this->scanner('mieux.pdf');
        self::assertSame('mieux.pdf', $this->lu('attestations.0.scan.nom'));
        self::assertSame(1, $this->nombre('SELECT COUNT(*) FROM piece_jointe p JOIN type_piece t ON t.id = p.type_piece_id WHERE t.code = ?', 'ATTESTATION_SIGNEE'));

        $this->envoyer('POST', $this->adresse('/remise'), ['date' => '2026-12-20', 'personne' => 'Marthe Test']);
        self::assertSame(['REMISE', ['date' => '2026-12-20', 'personne' => 'Marthe Test']], [$this->lu('attestations.0.statut'), $this->lu('attestations.0.remise')]);

        // Un scan reçu ensuite ne fait pas revenir en arrière.
        $this->scanner('final.pdf');
        self::assertSame('REMISE', $this->lu('attestations.0.statut'));
        self::assertSame(2, $this->em()->getRepository(JournalAudit::class)->count(['entite' => 'attestation', 'action' => ActionAudit::Modification]), 'signature puis remise');
    }

    /** RG-81 : le scan est facultatif ; la date et la personne aussi. */
    public function testRemettreSansScan(): void
    {
        $this->envoyer('POST', $this->adresse('/remise'), ['date' => '2099-01-01']);
        $this->verifierRefus(['date' => 'date.future']);
        $this->envoyer('POST', $this->adresse('/remise'));
        self::assertResponseIsSuccessful();
        self::assertSame(['REMISE', ['date' => null, 'personne' => null]], [$this->lu('attestations.0.statut'), $this->lu('attestations.0.remise')]);
    }

    /** Une fois signée, le document ne change plus : générer crée une autre attestation, avec son propre QR code. */
    public function testGenererApresSignature(): void
    {
        $this->scanner('signée.pdf');
        $this->envoyer('POST', $this->adresse(), ['numero' => 'N° 2', 'ville' => 'Yaoundé']);
        self::assertSame([['GENEREE', 'SIGNEE'], ['N° 2', 'N° 1']], [$this->colonne('attestations', 'statut'), $this->colonne('attestations', 'numero')]);
        self::assertNotSame($this->lu('attestations.0.verification'), $this->lu('attestations.1.verification'));
    }

    /** RG-83 : motif obligatoire, définitif, journalisé, et visible sur la page publique. */
    public function testAnnuler(): void
    {
        $directeur = $this->agir(Role::Directeur, 'DESG');
        $this->envoyer('POST', $this->adresse('/annulation'), ['motif' => ' ']);
        $this->verifierRefus(['motif' => 'referentiel.requis']);
        $this->envoyer('POST', $this->adresse('/annulation'), ['motif' => 'Nom mal écrit']);
        self::assertResponseIsSuccessful();
        self::assertSame(['ANNULEE', 'Nom mal écrit', []], [$this->lu('attestations.0.statut'), $this->lu('attestations.0.annulation.motif'), $this->lu('attestations.0.actions')]);
        $trace = $this->em()->getRepository(JournalAudit::class)->findOneBy(['entite' => 'attestation', 'action' => ActionAudit::Modification]) ?? self::fail('Annulation absente du journal.');
        self::assertSame($directeur->getId(), $trace->getUtilisateurId());

        foreach (['/annulation' => ['motif' => 'Encore'], '/remise' => []] as $suite => $saisie) {
            $this->envoyer('POST', $this->adresse($suite), $saisie);
            self::assertSame([409, 'attestation.deja_annulee'], [$this->client->getResponse()->getStatusCode(), $this->lu('cle')]);
        }
        $this->scanner('trop-tard.pdf');
        self::assertResponseStatusCodeSame(409);

        $this->verifier($this->jeton());
        self::assertSame('ANNULEE', $this->lu('etat'));
        self::assertStringNotContainsString('Nom mal écrit', (string) $this->client->getResponse()->getContent());
    }

    #[TestWith([Role::SuperAdmin, '', 200, 200])]
    #[TestWith([Role::Directeur, 'DESG', 200, 200])]
    #[TestWith([Role::Responsable, 'DESG/PUBLIC', 200, 403])]
    #[TestWith([Role::Agent, 'DESG', 200, 403])]
    #[TestWith([Role::Consultation, '*', 403, 403])]
    #[TestWith([Role::Directeur, 'DESTP', 404, 404])]
    public function testAcces(Role $role, string $perimetre, int $suivre, int $annuler): void
    {
        $this->scanner('signée.pdf');
        $this->agir($role, ...('' === $perimetre ? [] : [$perimetre]));
        $this->client->request('GET', $this->adresse('/scan'));
        self::assertResponseStatusCodeSame($suivre);
        $this->scanner('autre.pdf');
        self::assertResponseStatusCodeSame($suivre);
        $this->envoyer('POST', $this->adresse('/remise'));
        self::assertResponseStatusCodeSame($suivre);
        $this->envoyer('POST', $this->adresse('/annulation'), ['motif' => 'Erreur']);
        self::assertResponseStatusCodeSame($annuler);
    }

    /** Le scan ne passe pas par les pièces ordinaires, qui ignorent l'état de l'attestation. */
    public function testScanAPartDesAutresPieces(): void
    {
        $this->scanner('signée.pdf');
        $piece = $this->nombre('SELECT piece_signee_id FROM attestation');
        $pieces = self::ADRESSE.'/'.$this->fiche->getId().'/pieces';
        $this->televerser($pieces, 'autre.pdf', ['type_piece' => (string) $this->idDe(TypePiece::class, 'ATTESTATION_SIGNEE')]);
        $this->verifierRefus(['type_piece' => 'referentiel.valeur_inconnue']);
        $this->televerser("$pieces/$piece/remplacement", 'autre.pdf');
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', self::ADRESSE.'/options');
        self::assertSame(['ARRETE_CREATION', 'ARRETE_OUVERTURE'], $this->colonne('types_piece', 'code'));
    }

    /** CA : la page n'affiche aucune donnée personnelle. */
    public function testVerificationPublique(): void
    {
        $jeton = $this->jeton();
        $this->envoyer('POST', $this->adresse('/remise'), ['personne' => 'Marthe Test']);
        $this->verifier($jeton);
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('X-Robots-Tag', 'noindex');
        // Remise ou non, un document sans scan signé n'est pas dit conforme. Liste exacte : toute donnée ajoutée plus tard doit être décidée.
        self::assertSame([
            'etat' => 'NON_SIGNEE', 'nom' => 'Lycée Complet', 'matricule' => '2FA1GSFJP14526126',
            'direction' => $this->fiche->getDirectionCourante()->getLibelleFr(), 'statut_dossier' => 'VALIDE',
            'date_rn' => (new \DateTimeImmutable('now', new \DateTimeZone('Africa/Douala')))->format('Y-m-d'),
        ], $this->corps());
    }

    /** docs/09 §4 : « conforme » seulement une fois signé, et si le répertoire dit encore ce qui est imprimé. */
    #[TestWith(['nom', "UPDATE etablissement SET nom = 'Lycée Renommé'"])]
    #[TestWith(['creation', "UPDATE acte SET reference = 'Autre' WHERE unicite = 'CREATION'"])]
    #[TestWith(['fondateur', "INSERT INTO fondateur (etablissement_id, type_personne, raison_sociale) SELECT id, 'MORALE', 'Autre' FROM etablissement"])]
    public function testDonneesModifieesDepuis(string $donnee, string $changement): void
    {
        $jeton = $this->jeton();
        $this->scanner('signée.pdf');
        self::assertSame([], $this->lu('attestations.0.donnees_modifiees'));
        // Corriger le libellé d'une liste ne rend pas le document inexact.
        $this->em()->getConnection()->executeStatement("UPDATE cycle SET libelle_fr = CONCAT(libelle_fr, ' corrigé')");
        $this->verifier($jeton);
        self::assertSame('CONFORME', $this->lu('etat'));

        self::assertGreaterThan(0, $this->em()->getConnection()->executeStatement($changement));
        $this->verifier($jeton);
        self::assertSame('DONNEES_MODIFIEES', $this->lu('etat'));
        self::assertArrayNotHasKey('donnees_modifiees', $this->corps(), 'la page publique ne dit pas lesquelles');

        $this->agir(Role::Agent, 'DESG');
        $this->client->request('GET', $this->adresse());
        self::assertSame([$donnee], $this->lu('attestations.0.donnees_modifiees'));
        // Une nouvelle attestation reprend les données actuelles ; l'ancienne reste signalée.
        $this->envoyer('POST', $this->adresse(), ['numero' => 'N° 2', 'ville' => 'Yaoundé']);
        self::assertSame([[], [$donnee]], $this->colonne('attestations', 'donnees_modifiees'));
    }

    /** Corrigé avant la signature : l'ancien document ne se signe plus, il faut en générer un autre. */
    public function testMatriculeCorrigeAvantSignature(): void
    {
        $jeton = $this->jeton();
        $this->agir(Role::SuperAdmin);
        $this->corriger();
        self::assertResponseIsSuccessful();
        $this->client->request('GET', $this->adresse());
        self::assertTrue($this->lu('attestations.0.matricule_depasse'));
        $this->verifier($jeton);
        self::assertSame(['MATRICULE_CORRIGE', '2FA1GSFJP14526099'], [$this->lu('etat'), $this->lu('matricule')]);

        $this->agir(Role::Agent, 'DESG');
        $this->scanner('ancien.pdf');
        self::assertSame([409, 'attestation.scan_depasse'], [$this->client->getResponse()->getStatusCode(), $this->lu('cle')]);
        $this->envoyer('POST', $this->adresse(), ['numero' => 'N° 1', 'ville' => 'Yaoundé']);
        self::assertResponseIsSuccessful();
        $this->scanner('nouveau.pdf');
        self::assertResponseIsSuccessful();
    }

    /** RG-10 : dès le dépôt du scan signé, le matricule est définitif, même faux, même pour le super-administrateur. */
    #[TestWith([false])]
    #[TestWith([true])]
    public function testMatriculeDefinitifApresSignature(bool $annulee): void
    {
        $this->scanner('signée.pdf');
        $this->agir(Role::SuperAdmin);
        if ($annulee) {
            $this->envoyer('POST', $this->adresse('/annulation'), ['motif' => 'Nom mal écrit']);
            self::assertResponseIsSuccessful();
        }
        $this->corriger();
        self::assertSame([409, 'matricule.signe'], [$this->client->getResponse()->getStatusCode(), $this->lu('cle')]);
        $matricule = self::ADRESSE.'/'.$this->fiche->getId().'/matricule';
        $this->envoyer('POST', "$matricule/saisie", ['matricule' => 'AUTRE', 'motif' => 'Essai']);
        self::assertSame([409, 'matricule.signe'], [$this->client->getResponse()->getStatusCode(), $this->lu('cle')]);
        $this->client->request('GET', $matricule);
        self::assertSame(['mode' => 'signe', 'matricule' => '2FA1GSFJP14526126', 'historique' => []], $this->corps());
    }

    /** La base refuse aussi, même avec une correction inscrite dans l'historique. */
    public function testLaBaseGardeLeMatriculeSigne(): void
    {
        $this->scanner('signée.pdf');
        $base = $this->em()->getConnection();
        $base->executeStatement("INSERT INTO matricule_historique (etablissement_id, ancien_matricule, nouveau_matricule, motif, cree_par_id, cree_le) SELECT id, matricule, '2FA1GSFJP14526099', 'Essai', (SELECT MIN(id) FROM utilisateur), NOW() FROM etablissement");
        foreach (["UPDATE etablissement SET matricule = '2FA1GSFJP14526099'" => 'attestation signee', 'UPDATE attestation SET piece_signee_id = NULL' => 'ne se retire pas', 'DELETE FROM attestation' => 'ne se supprime pas'] as $sql => $message) {
            try {
                $base->executeStatement($sql);
                self::fail("Accepté : $sql");
            } catch (DriverException $refus) {
                self::assertStringContainsString($message, $refus->getMessage());
            }
        }
    }

    private function corriger(): void
    {
        $this->envoyer('POST', self::ADRESSE.'/'.$this->fiche->getId().'/matricule', ['matricule' => '2FA1GSFJP14526099', 'annee' => 1999, 'motif' => 'Année fausse']);
    }

    /** CA : un jeton invalide donne une réponse neutre, la même qu'il soit inconnu ou mal formé. */
    public function testJetonInvalide(): void
    {
        $reponses = [];
        foreach (['0123456789abcdef0123456789abcdef', 'x', '%27%20OR%201=1'] as $jeton) {
            $this->verifier($jeton);
            self::assertResponseStatusCodeSame(404);
            $reponses[] = $this->corps();
        }
        self::assertCount(1, array_unique($reponses, \SORT_REGULAR));
    }

    /** CA : limitation de débit active. Des jetons inventés n'empêchent pas de vérifier une vraie attestation depuis la même adresse IP. */
    public function testLimiteParAdresseIp(): void
    {
        $jeton = $this->jeton();
        for ($i = 1; $i <= 6; ++$i) {
            $this->verifier("inconnu$i");
            self::assertResponseStatusCodeSame($i <= 5 ? 404 : 429);
        }
        self::assertResponseHasHeader('Retry-After');
        for ($i = 7; $i <= 13; ++$i) {
            $this->verifier($jeton);
            self::assertResponseStatusCodeSame($i <= 12 ? 200 : 429);
        }
        self::assertResponseHasHeader('Retry-After');
    }

    private function verifier(string $jeton): void
    {
        $this->client->getCookieJar()->clear();
        $this->client->request('GET', "/api/verifier/$jeton");
    }

    private function jeton(): string
    {
        $jeton = $this->em()->getConnection()->fetchOne('SELECT jeton_verification FROM attestation');

        return \is_string($jeton) ? $jeton : self::fail('Attestation absente.');
    }

    private function nombre(string $sql, string ...$parametres): int
    {
        $valeur = $this->em()->getConnection()->fetchOne($sql, array_values($parametres));

        return is_numeric($valeur) ? (int) $valeur : 0;
    }

    /** Sans suite : la liste ; sinon, une action sur la seule attestation. */
    private function adresse(string $suite = ''): string
    {
        return self::ADRESSE.'/'.$this->fiche->getId().'/attestations'.('' === $suite ? '' : '/'.$this->nombre('SELECT MIN(id) FROM attestation').$suite);
    }

    private function scanner(string $nom): void
    {
        $this->televerser($this->adresse('/scan'), $nom);
    }

    /** @param array<string, string> $champs */
    private function televerser(string $adresse, string $nom, array $champs = []): void
    {
        $chemin = tempnam(sys_get_temp_dir(), 'scan') ?: self::fail('Fichier temporaire indisponible.');
        file_put_contents($chemin, self::PDF);
        $jeton = $this->session()['jeton_csrf'];
        $this->client->request('POST', $adresse, $champs, ['fichier' => new UploadedFile($chemin, $nom, 'application/pdf', test: true)], [
            'HTTP_X_CSRF_TOKEN' => \is_string($jeton) ? $jeton : '', 'HTTP_ACCEPT' => 'application/json',
        ]);
    }
}

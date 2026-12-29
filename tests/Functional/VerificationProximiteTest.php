<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Audit\ActionAudit;
use App\Audit\Entity\JournalAudit;
use App\Commun\Langue\Libelleur;
use App\Etablissement\Entity\Etablissement;
use App\Immatriculation\ControlesDossier;
use App\Immatriculation\Entity\VerificationProximite;
use App\Immatriculation\EtatProximite;
use App\Tests\ApiTestCase;
use App\Tests\JeuEtablissements;
use App\Utilisateur\Role;

/** US-099 : alerte de proximité dans le dossier d'immatriculation. */
final class VerificationProximiteTest extends ApiTestCase
{
    use JeuEtablissements;

    private const array ICI = ['latitude' => 3.848, 'longitude' => 11.5021];

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerListes();
    }

    /** CA : vérification à la saisie d'une position, visible du validateur, avec commentaire ; relance possible. */
    public function testSaisiePuisRelanceEtCommentaire(): void
    {
        $fiche = $this->creerFicheComplete();
        $this->placer($this->creerFiche(nom: 'Proche'), 0.001);
        $this->placer($this->creerFiche(nom: 'Loin'), 0.018);
        $agent = $this->agir(Role::Agent, 'DESG');
        $adresse = self::ADRESSE.'/'.$fiche->getId();
        $this->client->request('GET', "$adresse/proximite");
        self::assertSame([null, false, false, false], [$this->lu('verification'), $this->lu('position'), $this->lu('droits.relancer'), $this->lu('droits.commenter')]);

        $this->envoyer('PUT', "$adresse/position", self::ICI);
        self::assertResponseIsSuccessful();
        $this->client->request('GET', "$adresse/proximite");
        self::assertSame([['Proche'], 1, 1000, self::ICI], [$this->colonne('verification.resultats', 'nom'), $this->lu('verification.total'), $this->lu('verification.rayon_m'), $this->lu('verification.centre')]);
        self::assertSame([false, true, false], [$this->lu('a_refaire'), $this->lu('droits.relancer'), $this->lu('droits.commenter')]);
        $entree = $this->em()->getRepository(JournalAudit::class)->findOneBy(['action' => ActionAudit::Proximite]);
        self::assertSame([$agent->getId(), (string) $fiche->getId()], [$entree?->getUtilisateurId(), $entree?->getEntiteId()]);
        $copie = $this->em()->getRepository(JournalAudit::class)->findOneBy(['entite' => 'verification_proximite'])?->getApres();
        self::assertSame(['[masqué]', 1], [$copie['resultats'] ?? null, $copie['nombre_trouves'] ?? null]);

        // La même position renvoyée n'ajoute rien ; une autre, si.
        $this->envoyer('PUT', "$adresse/position", self::ICI);
        self::assertSame(1, $this->nombre());
        $this->envoyer('PUT', "$adresse/position", ['latitude' => 3.866] + self::ICI);
        $this->client->request('GET', "$adresse/proximite");
        self::assertSame([2, ['Loin']], [$this->nombre(), $this->colonne('verification.resultats', 'nom')]);

        $this->envoyer('POST', "$adresse/proximite", ['rayon_m' => 5000]);
        self::assertResponseIsSuccessful();
        self::assertSame([3, ['Loin', 'Proche'], 5000], [$this->nombre(), $this->colonne('verification.resultats', 'nom'), $this->lu('verification.rayon_m')]);
        $this->envoyer('POST', "$adresse/proximite", ['rayon_m' => 60000]);
        self::assertSame([422, 'proximite.rayon'], [$this->client->getResponse()->getStatusCode(), $this->lu('cle')]);
        $this->envoyer('PUT', "$adresse/proximite/commentaire", ['commentaire' => 'Non']);
        self::assertResponseStatusCodeSame(403);

        // Non bloquante par défaut.
        $this->envoyer('POST', "$adresse/dossier/soumission", []);
        self::assertResponseIsSuccessful();
        $this->agir(Role::Responsable, 'DESG');
        $this->envoyer('PUT', "$adresse/proximite/commentaire", ['commentaire' => ' Voisins publics : accepté. ']);
        self::assertResponseIsSuccessful();
        self::assertSame(['Voisins publics : accepté.', true], [$this->lu('verification.commentaire'), $this->lu('droits.commenter')]);
        $this->envoyer('POST', "$adresse/proximite", []);
        self::assertSame([4, null, 1000], [$this->nombre(), $this->lu('verification.commentaire'), $this->lu('verification.rayon_m')]);
    }

    /** La première vérification d'un dossier est toujours faite ; ensuite, déplacer le point est une recherche comme une autre. */
    public function testPlafondQuotidien(): void
    {
        $ids = [$this->creerFicheComplete()->getId(), $this->creerFiche(nom: 'Second')->getId()];
        $this->agir(Role::Agent, 'DESG');
        for ($i = 0; $i <= 11; ++$i) {
            $this->envoyer('PUT', self::ADRESSE."/$ids[0]/position", ['latitude' => 3.8 + $i / 100] + self::ICI);
            self::assertResponseIsSuccessful();
        }
        self::assertSame(11, $this->nombre());
        $this->client->request('GET', self::ADRESSE."/$ids[0]/proximite");
        self::assertSame([true, 3.9], [$this->lu('a_refaire'), $this->lu('verification.centre.latitude')]);
        $this->envoyer('POST', self::ADRESSE."/$ids[0]/proximite", []);
        self::assertSame([429, 'proximite.plafond_quotidien'], [$this->client->getResponse()->getStatusCode(), $this->lu('cle')]);

        $this->envoyer('PUT', self::ADRESSE."/$ids[1]/position", self::ICI);
        self::assertSame(12, $this->nombre());
        // La limite par minute, elle, vaut pour tous les dossiers.
        $debit = self::getContainer()->get('limiter.proximite_compte');
        $compte = $this->em()->getRepository(VerificationProximite::class)->findOneBy([], ['id' => 'DESC'])?->getUtilisateur()->getId();
        $debit->create((string) $compte)->consume(60 - 14);
        $troisieme = $this->creerFiche(nom: 'Troisième')->getId();
        $this->envoyer('PUT', self::ADRESSE."/$troisieme/position", self::ICI);
        self::assertResponseIsSuccessful();
        self::assertSame(12, $this->nombre());
    }

    public function testRefuses(): void
    {
        $fiche = $this->placer($this->creerFicheComplete());
        $adresse = self::ADRESSE.'/'.$fiche->getId().'/proximite';
        // Hors du périmètre : introuvable. Lecture seule : voit, sans rien écrire.
        foreach ([[Role::Agent, 'DESTP', 404, 404, 404], [Role::Consultation, 'DESG', 200, 403, 403]] as [$role, $perimetre, $lecture, $relance, $commentaire]) {
            $this->agir($role, $perimetre);
            $this->client->request('GET', $adresse);
            self::assertResponseStatusCodeSame($lecture);
            $this->envoyer('POST', $adresse, []);
            self::assertResponseStatusCodeSame($relance);
            $this->envoyer('PUT', "$adresse/commentaire", ['commentaire' => 'x']);
            self::assertResponseStatusCodeSame($commentaire);
        }
        $this->agir(Role::Responsable, 'DESG');
        $this->envoyer('PUT', "$adresse/commentaire", ['commentaire' => 'x']);
        self::assertSame([422, 'proximite.non_effectuee'], [$this->client->getResponse()->getStatusCode(), $this->lu('cle')]);
        $sans = $this->creerFiche(nom: 'Sans position');
        $this->envoyer('POST', self::ADRESSE.'/'.$sans->getId().'/proximite', []);
        self::assertSame([422, 'proximite.sans_position'], [$this->client->getResponse()->getStatusCode(), $this->lu('cle')]);

        // Une fois l'établissement immatriculé, la vérification reste telle qu'elle a servi à décider.
        $fiche = $this->em()->find(Etablissement::class, $fiche->getId()) ?? self::fail();
        $this->forcer($fiche, "matricule = '2FA1GSFJP14000099', statut_dossier = 'VALIDE'");
        $this->envoyer('POST', $adresse, []);
        self::assertResponseStatusCodeSame(409);
        $this->envoyer('PUT', self::ADRESSE.'/'.$fiche->getId().'/position', ['latitude' => 3.9] + self::ICI);
        self::assertResponseIsSuccessful();
        self::assertSame(0, $this->nombre());
        $this->agirPourEtablissement($fiche);
        $this->client->request('GET', $adresse);
        self::assertResponseStatusCodeSame(403);
    }

    /** CA : voisins privés de même type et sous-système mis en avant pour un établissement privé ; exception A respectée. */
    public function testConcurrenceEtPerimetreDuLecteur(): void
    {
        $prive = $this->creerFicheComplete('GENERAL/PRIVE_LAIC', 'Dossier privé');
        $concurrent = $this->placer($this->creerFiche('GENERAL/PRIVE_LAIC', 'Concurrent'), 0.001);
        $concurrent->sousSysteme = $prive->sousSysteme;
        $this->em()->flush();
        $this->placer($this->creerFiche('GENERAL/PRIVE_LAIC', 'Autre sous-système'), 0.002);
        $public = $this->placer($this->creerFiche(nom: 'Public'), 0.003);
        $public->sousSysteme = $prive->sousSysteme;
        $this->em()->flush();
        $technique = $this->placer($this->creerFiche('TECHNIQUE', 'Technique'), 0.004);
        $this->forcer($technique, "matricule = '2FA1TSFJP14000098', statut_dossier = 'VALIDE'");

        $this->agir(Role::Agent, 'DESG');
        $adresse = self::ADRESSE.'/'.$prive->getId();
        $this->envoyer('PUT', "$adresse/position", self::ICI);
        $this->client->request('GET', "$adresse/proximite");
        /** @var list<array<string, mixed>> $resultats */
        $resultats = $this->lu('verification.resultats');
        self::assertSame(['Concurrent' => true, 'Autre sous-système' => false, 'Public' => false, 'Technique' => false], array_map(static fn (array $r): bool => true === ($r['concurrent'] ?? false), array_column($resultats, null, 'nom')));
        self::assertSame([true, false], [$resultats[3]['hors_perimetre'], \array_key_exists('id', $resultats[3])]);

        // Lu par quelqu'un qui ne voit que le privé : le dossier public en cours, sans matricule, disparaît.
        $this->agir(Role::Responsable, 'DESG/PRIVE');
        $this->client->request('GET', "$adresse/proximite");
        self::assertSame([['Concurrent', 'Autre sous-système', 'Technique'], 3], [$this->colonne('verification.resultats', 'nom'), $this->lu('verification.total')]);
    }

    /** Validée ailleurs, la position rend la vérification ancienne : l'écran le dit. */
    public function testPositionChangee(): void
    {
        $fiche = $this->creerFicheComplete();
        $this->agir(Role::Agent, 'DESG');
        $adresse = self::ADRESSE.'/'.$fiche->getId();
        $this->envoyer('PUT', "$adresse/position", self::ICI);
        $this->em()->getConnection()->executeStatement('UPDATE position_gps SET latitude = 3.9');
        $this->em()->clear();
        $this->client->request('GET', "$adresse/proximite");
        self::assertTrue($this->lu('a_refaire'));
    }

    public function testObligatoireSelonLeReglage(): void
    {
        $fiche = $this->creerFicheComplete();
        $libelleur = self::getContainer()->get(Libelleur::class);
        self::assertSame([], (new ControlesDossier($this->em(), $libelleur, new EtatProximite($this->em()), false))->manques($fiche));
        $obligatoire = new ControlesDossier($this->em(), $libelleur, new EtatProximite($this->em()), true);
        self::assertSame(['dossier.proximite'], array_column($obligatoire->manques($fiche), 'cle'));
        $this->agir(Role::Agent, 'DESG');
        $this->envoyer('PUT', self::ADRESSE.'/'.$fiche->getId().'/position', self::ICI);
        self::assertSame([], $obligatoire->manques($this->em()->find(Etablissement::class, $fiche->getId()) ?? self::fail()));
        // Faite pour une autre position, elle ne suffit plus.
        $this->em()->getConnection()->executeStatement('UPDATE position_gps SET latitude = 3.9');
        $this->em()->clear();
        $obligatoire = new ControlesDossier($this->em(), $libelleur, new EtatProximite($this->em()), true);
        self::assertSame(['dossier.proximite'], array_column($obligatoire->manques($this->em()->find(Etablissement::class, $fiche->getId()) ?? self::fail()), 'cle'));
    }

    private function nombre(): int
    {
        return $this->em()->getRepository(VerificationProximite::class)->count();
    }

    private function placer(Etablissement $fiche, float $ecart = 0): Etablissement
    {
        $this->forcer($fiche, 'latitude_courante = '.(self::ICI['latitude'] + $ecart).', longitude_courante = '.self::ICI['longitude']);

        return $fiche;
    }
}

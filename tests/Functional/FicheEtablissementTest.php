<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Acces\Droits;
use App\Acces\FiltrePerimetre;
use App\Acces\Permission;
use App\Audit\ActionAudit;
use App\Audit\Entity\JournalAudit;
use App\Etablissement\Entity\Etablissement;
use App\Referentiel\Entity\Arrondissement;
use App\Referentiel\Entity\Branche;
use App\Referentiel\Entity\Cycle;
use App\Referentiel\Entity\ModeFonctionnement;
use App\Referentiel\Entity\NatureTechnique;
use App\Referentiel\Entity\Ordre;
use App\Referentiel\Entity\RaisonNonFonctionnel;
use App\Referentiel\Entity\Regime;
use App\Referentiel\Entity\Region;
use App\Referentiel\Entity\SousSysteme;
use App\Referentiel\Entity\StatutEtablissement;
use App\Referentiel\Entity\TypeEnseignement;
use App\Referentiel\Entity\Zone;
use App\Tests\ApiTestCase;
use App\Tests\JeuEtablissements;
use App\Utilisateur\Role;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/** US-030 : création et modification d'une fiche, avec les tests d'accès différés de US-021 et US-023. */
final class FicheEtablissementTest extends ApiTestCase
{
    use ClockSensitiveTrait;
    use JeuEtablissements;

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerListes();
    }

    /** RG-40 : le type se déduit de la direction, le statut est celui par défaut (RG-20). */
    public function testTypeDeduitDeLaDirection(): void
    {
        self::mockTime('2026-12-27 23:30:00 UTC'); // Déjà le 28 à Douala.
        $agent = $this->agir(Role::Agent, 'DESG/PRIVE');
        $this->envoyer('POST', self::ADRESSE, ['nom' => '  Collège   Bilingue ', 'ordre' => $this->idDe(Ordre::class, 'PRIVE_LAIC')]);
        self::assertResponseStatusCodeSame(201);
        self::assertSame(['Collège Bilingue', 'GENERAL', 'DESG', 'PRIVE_LAIC', null, [], 'BROUILLON', null], [
            $this->lu('nom'), $this->lu('type_enseignement.code'), $this->lu('direction.code'), $this->lu('ordre.code'),
            $this->lu('branche'), $this->lu('natures'), $this->lu('statut_dossier'), $this->lu('matricule'),
        ]);
        self::assertSame(['OUVERT_FONCTIONNEL', '2026-12-28'], [$this->lu('statut.statut.code'), $this->lu('statut.depuis')]);

        $fiche = $this->fiche($this->idRecu());
        self::assertSame([$agent->getId(), 'DESG'], [$fiche->getCreePar()?->getId(), $fiche->getDirectionCreation()->getCode()]);
        $entree = $this->em()->getRepository(JournalAudit::class)->findOneBy(['entite' => 'etablissement', 'action' => ActionAudit::Creation]);
        self::assertSame($agent->getId(), $entree?->getUtilisateurId());
    }

    /** RG-40, RG-41 : la DESTP choisit entre technique et polyvalent, avec au moins une nature. */
    public function testDirectionTechnique(): void
    {
        $this->agir(Role::Agent, 'DESTP');
        $saisie = ['nom' => 'Lycée technique', 'ordre' => $this->idDe(Ordre::class, 'PUBLIC')];
        $this->envoyer('POST', self::ADRESSE, $saisie);
        $this->verifierRefus(['type_enseignement' => 'referentiel.requis']);

        $saisie['type_enseignement'] = $this->idDe(TypeEnseignement::class, 'POLYVALENT');
        $this->envoyer('POST', self::ADRESSE, $saisie);
        $this->verifierRefus(['natures' => 'etablissement.natures_requises']);
        $this->envoyer('POST', self::ADRESSE, ['nom' => 'Mal formé', 'type_enseignement' => $this->idDe(TypeEnseignement::class, 'TECHNIQUE'), 'ordre' => $this->idDe(Ordre::class, 'PUBLIC'), 'natures' => ['x']]);
        $this->verifierRefus(['natures[0]' => 'referentiel.valeur_inconnue']);

        $natures = [$this->idDe(NatureTechnique::class, 'COMMERCIAL'), $this->idDe(NatureTechnique::class, 'INDUSTRIEL')];
        $this->envoyer('POST', self::ADRESSE, [...$saisie, 'natures' => [...$natures, $natures[0]]]);
        self::assertResponseStatusCodeSame(201);
        self::assertSame(['COMMERCIAL', 'INDUSTRIEL'], $this->colonne('natures'));
        $id = $this->idRecu();

        // Modifier : passer à technique est permis, passer au général serait un transfert (RG-45).
        $this->envoyer('PUT', self::ADRESSE."/$id/identite", [...$saisie, 'nom' => 'Autre nom', 'type_enseignement' => $this->idDe(TypeEnseignement::class, 'TECHNIQUE'), 'natures' => [$natures[1]]]);
        self::assertResponseIsSuccessful();
        self::assertSame(['Autre nom', 'TECHNIQUE', ['INDUSTRIEL']], [$this->lu('nom'), $this->lu('type_enseignement.code'), $this->colonne('natures')]);
        $this->envoyer('PUT', self::ADRESSE."/$id/identite", [...$saisie, 'type_enseignement' => $this->idDe(TypeEnseignement::class, 'GENERAL')]);
        $this->verifierRefus(['type_enseignement' => 'etablissement.type_autre_direction']);
        $this->envoyer('PUT', self::ADRESSE."/$id/identite", $saisie);
        $this->verifierRefus(['natures' => 'etablissement.natures_requises']);
        self::assertSame('Autre nom', $this->fiche($id)->getNom());
    }

    /** RG-44 : la branche est obligatoire pour le normal, et limitée à celle du périmètre. */
    public function testEnseignementNormal(): void
    {
        $this->agir(Role::Agent, 'DEN//NORMAL_TECHNIQUE');
        $saisie = ['nom' => 'ENIET', 'ordre' => $this->idDe(Ordre::class, 'PUBLIC')];
        $this->envoyer('POST', self::ADRESSE, $saisie);
        $this->verifierRefus(['branche' => 'referentiel.requis']);
        $this->envoyer('POST', self::ADRESSE, [...$saisie, 'branche' => $this->idDe(Branche::class, 'NORMAL_GENERAL')]);
        $this->verifierRefus(['branche' => 'etablissement.hors_perimetre']);
        $this->envoyer('POST', self::ADRESSE, [...$saisie, 'branche' => $this->idDe(Branche::class, 'NORMAL_TECHNIQUE')]);
        self::assertResponseStatusCodeSame(201);
        self::assertSame('NORMAL_TECHNIQUE', $this->lu('branche.code'));
    }

    /** CA : un agent d'un secteur ne peut choisir un ordre d'un autre secteur. */
    public function testChoixHorsPerimetre(): void
    {
        $fiche = $this->creerFiche('GENERAL/PRIVE_LAIC');
        $this->agir(Role::Agent, 'DESG/PRIVE', 'DEN/PUBLIC');
        $public = $this->idDe(Ordre::class, 'PUBLIC');
        $general = $this->idDe(TypeEnseignement::class, 'GENERAL');
        $this->envoyer('POST', self::ADRESSE, ['nom' => 'Lycée', 'ordre' => $public, 'type_enseignement' => $general]);
        $this->verifierRefus(['ordre' => 'etablissement.hors_perimetre']);
        $this->envoyer('PUT', self::ADRESSE.'/'.$fiche->getId().'/identite', ['nom' => 'Lycée', 'ordre' => $public, 'type_enseignement' => $general]);
        $this->verifierRefus(['ordre' => 'etablissement.hors_perimetre']);
        $this->envoyer('POST', self::ADRESSE, ['nom' => 'Lycée', 'ordre' => $public, 'type_enseignement' => $this->idDe(TypeEnseignement::class, 'TECHNIQUE')]);
        $this->verifierRefus(['type_enseignement' => 'etablissement.hors_perimetre']);
        $this->envoyer('POST', self::ADRESSE, ['nom' => ' ', 'type_enseignement' => $general]);
        $this->verifierRefus(['nom' => 'referentiel.requis']);
        $this->envoyer('POST', self::ADRESSE, ['nom' => 'Lycée', 'ordre' => 0, 'type_enseignement' => $general, 'branche' => $this->idDe(Branche::class, 'NORMAL_GENERAL'), 'natures' => [$this->idDe(NatureTechnique::class, 'COMMERCIAL')]]);
        $this->verifierRefus(['ordre' => 'referentiel.valeur_inconnue', 'branche' => 'etablissement.branche_autre_type', 'natures' => 'etablissement.natures_inutiles']);
        self::assertSame(1, $this->em()->getRepository(Etablissement::class)->count([]));
    }

    public function testLesChoixProposesSuiventLePerimetre(): void
    {
        $this->agir(Role::Agent, 'DESG/PRIVE');
        $this->client->request('GET', self::ADRESSE.'/options');
        self::assertSame(['GENERAL'], $this->colonne('types_enseignement'));
        self::assertSame([['direction' => $this->direction('DESG')->getId(), 'secteur' => 'PRIVE', 'branche' => null]], $this->lu('limites'));
        self::assertSame([['PUBLIC', 'PRIVE_LAIC'], ['PUBLIC', 'PRIVE']], [$this->colonne('ordres'), $this->colonne('ordres', 'secteur')]);

        $this->agir(Role::SuperAdmin);
        $this->client->request('GET', self::ADRESSE.'/options');
        self::assertNull($this->lu('limites'));
        self::assertCount(4, $this->colonne('types_enseignement'));
    }

    /** RG-20, RG-21 : statut et raison choisis à la création. */
    public function testStatutChoisiALaCreation(): void
    {
        $this->agir(Role::Agent, 'DESG');
        $saisie = ['nom' => 'Lycée', 'ordre' => $this->idDe(Ordre::class, 'PUBLIC')];
        $statut = fn (string $code, array $autres = []): array => [...$saisie, 'statut' => ['statut' => $this->idDe(StatutEtablissement::class, $code), ...$autres]];

        $this->envoyer('POST', self::ADRESSE, $statut('CLANDESTIN'));
        $this->verifierRefus(['statut.statut' => 'etablissement.statut_creation']);
        $this->envoyer('POST', self::ADRESSE, $statut('NON_FONCTIONNEL', ['depuis' => '2999-01-01']));
        $this->verifierRefus(['statut.depuis' => 'date.future', 'statut.raison' => 'referentiel.requis']);
        $autre = $this->idDe(RaisonNonFonctionnel::class, 'AUTRE');
        $this->envoyer('POST', self::ADRESSE, $statut('NON_FONCTIONNEL', ['depuis' => '2024-02-30', 'raison' => $autre]));
        $this->verifierRefus(['statut.depuis' => 'date.invalide', 'statut.raison_autre' => 'referentiel.requis']);
        $this->envoyer('POST', self::ADRESSE, $statut('NON_FONCTIONNEL', ['raison' => $autre, 'raison_autre' => str_repeat('a', 501)]));
        $this->verifierRefus(['statut.raison_autre' => 'referentiel.trop_long']);
        $this->envoyer('POST', self::ADRESSE, $statut('NON_FONCTIONNEL', ['depuis' => '2024-02-28', 'raison' => $autre, 'raison_autre' => 'Inondation']));
        self::assertResponseStatusCodeSame(201);
        self::assertSame(['2024-02-28', 'AUTRE', 'Inondation'], [$this->lu('statut.depuis'), $this->lu('statut.raison.code'), $this->lu('statut.raison_autre')]);
        // Une raison sans objet n'est pas gardée.
        $this->envoyer('POST', self::ADRESSE, $statut('OUVERT_FONCTIONNEL', ['raison' => $autre, 'raison_autre' => 'Inondation']));
        self::assertNull($this->lu('statut.raison'));
    }

    public function testContactsEtProfil(): void
    {
        $fiche = $this->creerFiche();
        $adresse = self::ADRESSE.'/'.$fiche->getId();
        $this->agir(Role::Agent, 'DESG');
        $contacts = ['adresse' => "BP 12\nYaoundé", 'telephone' => '+237 600 00 00 00', 'email' => 'Lycee@Minesec.test', 'site_web' => 'https://lycee.cm'];
        $this->envoyer('PUT', "$adresse/contacts", $contacts);
        self::assertResponseIsSuccessful();
        self::assertSame([...$contacts, 'email' => 'lycee@minesec.test'], $this->lu('contacts'));
        $this->envoyer('PUT', "$adresse/contacts", ['telephone' => 'abc', 'email' => 'x', 'site_web' => 'javascript:alert(1)']);
        $this->verifierRefus(['telephone' => 'utilisateur.telephone', 'email' => 'email.invalide', 'site_web' => 'etablissement.site_web']);

        $profil = [
            'sous_systeme' => $this->idDe(SousSysteme::class, 'FRANCOPHONE'), 'cycle' => $this->idDe(Cycle::class, 'PREMIER_CYCLE'),
            'mode_fonctionnement' => $this->idDe(ModeFonctionnement::class, 'JOUR'), 'regime' => $this->idDe(Regime::class, 'EXTERNAT'),
            'titre_propriete' => 'TF 123', 'superficie_m2' => 12500,
        ];
        $this->envoyer('PUT', "$adresse/profil", $profil);
        self::assertResponseIsSuccessful();
        self::assertSame(['FRANCOPHONE', 'PREMIER_CYCLE', 'JOUR', 'EXTERNAT', 'TF 123', 12500], [$this->lu('profil.sous_systeme.code'), $this->lu('profil.cycle.code'), $this->lu('profil.mode_fonctionnement.code'), $this->lu('profil.regime.code'), $this->lu('profil.titre_propriete'), $this->lu('profil.superficie_m2')]);
        $this->envoyer('PUT', "$adresse/profil", ['superficie_m2' => 0]);
        $this->verifierRefus(['superficie_m2' => 'etablissement.superficie']);

        // Un dossier incomplet s'enregistre (RG-05) ; une valeur désactivée mais déjà choisie est gardée.
        $this->element(Cycle::class, 'PREMIER_CYCLE')->setActif(false);
        $this->em()->flush();
        $this->envoyer('PUT', "$adresse/profil", ['cycle' => $profil['cycle']]);
        self::assertResponseIsSuccessful();
        self::assertNull($this->lu('profil.sous_systeme'));
    }

    /** US-031, RG-30, RG-31 : l'arrondissement suffit. */
    public function testLocalisation(): void
    {
        $fiche = $this->creerFiche();
        $adresse = self::ADRESSE.'/'.$fiche->getId().'/localisation';
        $this->agir(Role::Agent, 'DESG');
        $this->client->request('GET', '/api/geographie');
        self::assertSame(['Douala 1', 'Yaoundé 1', 'Yaoundé 2'], $this->colonne('arrondissements', 'libelle'));
        self::assertSame([$this->idDe(Region::class, 'CENTRE'), $this->idDe(Region::class, 'LITTORAL')], $this->colonne('departements', 'region'));

        $this->envoyer('PUT', $adresse, ['arrondissement' => $this->idDe(Arrondissement::class, 'DOUALA_1'), 'zone' => $this->idDe(Zone::class, 'URBAINE'), 'ville' => ' Douala ', 'chefferie' => 'Akwa']);
        self::assertResponseIsSuccessful();
        self::assertSame(['DOUALA_1', 'WOURI', 'LITTORAL', 'URBAINE', 'Douala', 'Akwa'], [
            $this->lu('localisation.arrondissement.code'), $this->lu('localisation.departement.code'), $this->lu('localisation.region.code'),
            $this->lu('localisation.zone.code'), $this->lu('localisation.ville'), $this->lu('localisation.chefferie'),
        ]);
        $this->envoyer('PUT', $adresse, ['arrondissement' => 0, 'zone' => 0]);
        $this->verifierRefus(['arrondissement' => 'referentiel.valeur_inconnue', 'zone' => 'referentiel.valeur_inconnue']);
    }

    /** Doublon probable signalé, sans jamais révéler un établissement hors du périmètre. */
    public function testHomonymes(): void
    {
        $fiche = $this->creerFiche('GENERAL/PUBLIC', 'Lycée de la Paix', 'YAOUNDE_1');
        $double = $this->creerFiche('GENERAL/PRIVE_LAIC', 'LYCEE DE LA PAIX', 'YAOUNDE_1');
        $this->creerFiche('GENERAL/PUBLIC', 'Lycée de la Paix', 'YAOUNDE_2');
        $this->creerFiche('GENERAL/PUBLIC', 'Lycée de la Joie', 'YAOUNDE_1');
        foreach (['DESG' => [$double->getId()], 'DESG/PUBLIC' => []] as $perimetre => $attendus) {
            $this->agir(Role::Agent, $perimetre);
            $this->client->request('GET', self::ADRESSE.'/'.$fiche->getId());
            self::assertSame($attendus, $this->colonne('homonymes', 'id'));
        }
    }

    /**
     * Test réel de US-021 : mêmes réponses sur une vraie fiche, par l'API.
     *
     * @param list<string> $lignes
     */
    #[DataProvider('acces')]
    public function testAccesSelonLeRoleEtLePerimetre(Role $role, array $lignes, int $lire, int $modifier): void
    {
        $fiche = $this->creerFiche('NORMAL/PRIVE_LAIC/NORMAL_TECHNIQUE');
        $adresse = self::ADRESSE.'/'.$fiche->getId();
        $this->agir($role, ...$lignes);
        $this->client->request('GET', $adresse);
        self::assertResponseStatusCodeSame($lire);
        if (200 === $lire) {
            self::assertSame(200 === $modifier, $this->lu('droits.modifier'));
            self::assertSame(Role::Consultation === $role, null === $this->lu('contacts'), 'données personnelles');
        }
        foreach (['contacts', 'profil', 'localisation'] as $rubrique) {
            $this->envoyer('PUT', "$adresse/$rubrique");
            self::assertResponseStatusCodeSame($modifier);
        }
        $this->envoyer('PUT', "$adresse/identite", ['nom' => 'X', 'ordre' => $this->idDe(Ordre::class, 'PRIVE_LAIC'), 'branche' => $this->idDe(Branche::class, 'NORMAL_TECHNIQUE')]);
        self::assertResponseStatusCodeSame($modifier);
    }

    /** @return iterable<string, array{Role, list<string>, int, int}> */
    public static function acces(): iterable
    {
        yield 'agent de la branche' => [Role::Agent, ['DEN/PRIVE/NORMAL_TECHNIQUE'], 200, 200];
        yield 'responsable' => [Role::Responsable, ['DEN/PRIVE'], 200, 200];
        yield 'directeur' => [Role::Directeur, ['DEN'], 200, 200];
        yield 'super-administrateur' => [Role::SuperAdmin, [], 200, 200];
        yield 'autre secteur' => [Role::Agent, ['DEN/PUBLIC'], 404, 404];
        yield 'autre branche' => [Role::Agent, ['DEN//NORMAL_GENERAL'], 404, 404];
        yield 'autre direction' => [Role::Directeur, ['DESG', 'DESTP'], 404, 404];
        yield 'sans périmètre' => [Role::Agent, [], 404, 404];
        yield 'global lecture' => [Role::Agent, ['*'], 200, 403];
        yield 'consultation' => [Role::Consultation, ['DEN'], 200, 403];
    }

    /** docs/03 §4 : la direction d'origine garde la lecture seule ; le filtre des listes répond comme le Voter. */
    public function testApresUnTransfert(): void
    {
        $fiche = $this->creerFiche('GENERAL/PUBLIC');
        $autre = $this->creerFiche('GENERAL/PRIVE_LAIC', 'Autre');
        $this->forcer($fiche, 'direction_courante_id = '.$this->direction('DESTP')->getId());
        foreach ([['DESG', 200, 403, [$fiche->getId(), $autre->getId()]], ['DESTP', 200, 200, [$fiche->getId()]]] as [$ligne, $lire, $modifier, $liste]) {
            $compte = $this->agir(Role::Agent, $ligne);
            $this->client->request('GET', self::ADRESSE.'/'.$fiche->getId());
            self::assertResponseStatusCodeSame($lire);
            $this->envoyer('PUT', self::ADRESSE.'/'.$fiche->getId().'/contacts');
            self::assertResponseStatusCodeSame($modifier);

            $compte = $this->relire($compte->getEmail());
            $requete = $this->em()->createQueryBuilder()->select('e')->from(Etablissement::class, 'e')->orderBy('e.id');
            self::getContainer()->get(FiltrePerimetre::class)->appliquer($requete, 'e', $compte, Permission::EtablissementVoir);
            /** @var list<Etablissement> $trouvees */
            $trouvees = $requete->getQuery()->getResult();
            self::assertSame($liste, array_map(static fn (Etablissement $e) => $e->getId(), $trouvees));
            foreach ($trouvees as $trouvee) {
                self::assertTrue(self::getContainer()->get(Droits::class)->permet($compte, Permission::EtablissementVoir, $trouvee));
            }
        }
    }

    /** @param list<string> $lignes */
    #[TestWith([Role::Consultation, ['DESG'], 403])]
    #[TestWith([Role::Agent, ['*'], 422])]
    #[TestWith([Role::Etablissement, [], 403])]
    public function testCreerRefuse(Role $role, array $lignes, int $statut): void
    {
        $this->agir($role, ...$lignes);
        $this->envoyer('POST', self::ADRESSE, ['nom' => 'Lycée', 'ordre' => $this->idDe(Ordre::class, 'PUBLIC'), 'type_enseignement' => $this->idDe(TypeEnseignement::class, 'GENERAL')]);
        self::assertResponseStatusCodeSame($statut);
        $this->client->request('GET', self::ADRESSE.'/options');
        self::assertResponseStatusCodeSame(422 === $statut ? 200 : 403);
    }

    /** Facultative, remplie par l'établissement lui-même ; visible sans accès aux données personnelles, jamais modifiable en lecture seule. */
    public function testDevise(): void
    {
        $fiche = $this->creerFiche();
        $adresse = self::ADRESSE.'/'.$fiche->getId();
        $this->agirPourEtablissement($fiche);
        $this->client->request('GET', $adresse);
        self::assertSame([null, true], [$this->lu('devise'), $this->lu('droits.devise')]);
        $this->envoyer('PUT', "$adresse/devise", ['devise' => ' Discipline, Travail, Succès ']);
        self::assertResponseIsSuccessful();
        self::assertSame('Discipline, Travail, Succès', $this->lu('devise'));
        $entree = $this->em()->getRepository(JournalAudit::class)->findOneBy(['action' => ActionAudit::Modification, 'entite' => 'etablissement'], ['id' => 'DESC']);
        self::assertSame('Discipline, Travail, Succès', $entree?->getApres()['devise'] ?? null);
        $this->envoyer('PUT', "$adresse/devise", ['devise' => str_repeat('a', 256)]);
        $this->verifierRefus(['devise' => 'referentiel.trop_long']);
        $autre = $this->creerFiche(nom: 'Autre');
        $this->envoyer('PUT', self::ADRESSE.'/'.$autre->getId().'/devise', ['devise' => 'X']);
        self::assertResponseStatusCodeSame(404);

        $this->agir(Role::Consultation, 'DESG');
        $this->client->request('GET', $adresse);
        self::assertSame(['Discipline, Travail, Succès', false, null], [$this->lu('devise'), $this->lu('droits.devise'), $this->lu('contacts')]);
        $this->envoyer('PUT', "$adresse/devise", ['devise' => 'X']);
        self::assertResponseStatusCodeSame(403);

        $this->agir(Role::Agent, 'DESG');
        $this->envoyer('PUT', "$adresse/devise", ['devise' => '  ']);
        self::assertResponseIsSuccessful();
        self::assertNull($this->lu('devise'), 'elle peut rester vide');
    }

    /** Test réel de US-023 : son établissement, ses contacts, et rien d'autre. */
    public function testCompteEtablissement(): void
    {
        $sienne = $this->creerFiche();
        $autre = $this->creerFiche(nom: 'Autre');
        $this->agirPourEtablissement($sienne);
        $this->client->request('GET', self::ADRESSE.'/'.$sienne->getId());
        self::assertResponseIsSuccessful();
        self::assertSame([false, true], [$this->lu('droits.modifier'), $this->lu('droits.contacts')]);
        self::assertNotNull($this->lu('contacts'));
        $this->envoyer('PUT', self::ADRESSE.'/'.$sienne->getId().'/contacts', ['telephone' => '600000000']);
        self::assertResponseIsSuccessful();
        self::assertSame('600000000', $this->lu('contacts.telephone'));
        foreach (['identite', 'profil', 'localisation'] as $rubrique) {
            $this->envoyer('PUT', self::ADRESSE.'/'.$sienne->getId()."/$rubrique", ['nom' => 'X']);
            self::assertResponseStatusCodeSame(403);
        }
        $this->client->request('GET', self::ADRESSE.'/'.$autre->getId());
        self::assertResponseStatusCodeSame(404);
        $this->envoyer('PUT', self::ADRESSE.'/'.$autre->getId().'/contacts');
        self::assertResponseStatusCodeSame(404);
    }

    public function testUnCompteEtablissementExigeUnVraiEtablissement(): void
    {
        $compte = $this->creerUtilisateur(role: Role::Etablissement);
        $this->expectException(ForeignKeyConstraintViolationException::class);
        $compte->lierEtablissement(999999);
        $this->em()->flush();
    }

    /** Test réel de US-017 : pas de valeur sous le plus grand numéro d'ordre existant. */
    public function testLaSequenceTientCompteDesNumerosExistants(): void
    {
        $this->forcer($this->creerFiche(), "matricule = 'ESSAI', numero_ordre = 4526");
        $this->agir(Role::SuperAdmin);
        $saisie = ['valeur' => 4525, 'motif' => 'Essai', 'confirmation' => true];
        $this->envoyer('PUT', '/api/admin/sequence', $saisie);
        $this->verifierRefus(['valeur' => 'sequence.inferieure']);
        self::assertStringContainsString('4526', (string) $this->client->getResponse()->getContent());
        $this->envoyer('PUT', '/api/admin/sequence', [...$saisie, 'valeur' => 4526]);
        self::assertResponseIsSuccessful();
    }

    /** RG-71 : un élément utilisé par une fiche ne se supprime plus. */
    public function testUnElementUtiliseNeSeSupprimePas(): void
    {
        $this->creerFiche('TECHNIQUE/PUBLIC');
        $this->agir(Role::SuperAdmin);
        $this->envoyer('DELETE', '/api/admin/referentiels/nature_technique/elements/'.$this->idDe(NatureTechnique::class, 'COMMERCIAL'));
        self::assertResponseStatusCodeSame(409);
        self::assertSame('referentiel.element.utilise', $this->lu('cle'));
    }

    private function fiche(int $id): Etablissement
    {
        $this->em()->clear();

        return $this->em()->find(Etablissement::class, $id) ?? self::fail('Fiche absente.');
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Recette;

use App\Notification\Entity\Notification;
use App\Referentiel\Entity\NatureTechnique;
use App\Referentiel\Entity\Specialite;
use App\Referentiel\Entity\TypeEnseignement;
use App\Referentiel\Entity\TypeExtension;
use App\Referentiel\Entity\TypePiece;
use App\Tests\ApiTestCase;
use App\Tests\JeuRecette;
use App\Utilisateur\Role;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** US-084, scénarios 1 à 4 de docs/11. Hors de « composer test » : composer test:recette. */
final class ImmatriculationTest extends ApiTestCase
{
    use JeuRecette;

    public function testScenario1AlphaAcademy(): void
    {
        $this->agir(Role::Agent, 'DESG/PRIVE');
        $id = $this->saisirDossier('Alpha Academy', 'PRIVE_LAIC', '5EM', 'BILINGUE', 'PREMIER_ET_SECOND');
        // Avant la mise en service de la séquence, aucun matricule (E07).
        $this->agir(Role::Responsable, 'DESG/PRIVE');
        $this->envoyer('POST', self::ADRESSE."/$id/dossier/validation");
        $this->refuser(409, 'codification.sequence.non_initialisee');
        $this->initialiserSequence(4526);
        $this->agir(Role::Responsable, 'DESG/PRIVE');
        self::assertSame('5EM2GSBD114527126', $this->validerDossier($id));

        $attestations = self::ADRESSE."/$id/attestations";
        $this->agir(Role::Agent, 'DESG/PRIVE');
        $this->envoyer('POST', $attestations, ['numero' => 'N° 1/DESG', 'date' => '2026-12-29', 'ville' => 'Yaoundé']);
        $this->reussir('attestation');
        $attestation = $this->lu('attestations.0.id');
        self::assertIsInt($attestation);
        $texte = $this->document("$attestations/$attestation/versions/1/fichier");
        self::assertStringContainsString('5EM2GSBD114527126', str_replace('|', '', $texte));
        // Bilingue (scénario 8) : les deux langues dans le même document.
        foreach (['Alpha Academy', 'Bilingue', 'Bilingual', 'Privé laïc', 'Lay private', 'Okola'] as $attendu) {
            self::assertStringContainsString($attendu, $texte);
        }
        $this->televerserPiece("$attestations/$attestation/scan");
        $this->reussir('scan');
        self::assertSame(['SIGNEE'], $this->colonne('attestations', 'statut'));
    }

    public function testScenario2TechniqueMultiNatures(): void
    {
        $this->initialiserSequence(10);
        // Constat : la liste livrée n'a aucune spécialité agricole. Le super-administrateur la complète d'abord.
        $this->envoyer('POST', '/api/admin/referentiels/specialite/elements', ['code' => 'AGRI', 'libelle_fr' => 'Production végétale', 'libelle_en' => 'Crop production', 'champs' => ['acronyme_fr' => 'AGRI']]);
        $this->reussir('spécialité');
        $this->envoyer('POST', '/api/admin/specialites/natures', ['action' => 'ajouter', 'specialites' => $this->ids(Specialite::class, ['AGRI']), 'natures' => $this->ids(NatureTechnique::class, ['AGRICOLE'])]);
        $this->reussir('classement');

        $this->agir(Role::Agent, 'DESTP');
        $id = $this->saisirDossier('Collège Technique', 'PRIVE_LAIC', '7IH', type: 'TECHNIQUE', natures: ['COMMERCIAL', 'INDUSTRIEL']);
        $this->agir(Role::Responsable, 'DESTP');
        $matricule = $this->validerDossier($id);
        self::assertSame('7IH2TEFD100011126', $matricule);
        $this->lire(self::ADRESSE."/$id/classes");
        $avant = $this->colonne('specialites');
        self::assertNotContains('AGRI', $avant);
        self::assertNotSame([], $avant);

        $acte = $this->saisirAjout($id, ['AGRICOLE']);
        $this->envoyer('POST', self::ADRESSE."/$id/actes/$acte/application");
        $this->refuser(409, 'extension.meme_personne');
        $this->agir(Role::Directeur, 'DESTP');
        $this->envoyer('POST', self::ADRESSE."/$id/actes/$acte/application");
        $this->reussir('application');
        self::assertSame($matricule, $this->lu('matricule'));
        $this->lire(self::ADRESSE."/$id/classes");
        self::assertEqualsCanonicalizing([...$avant, 'AGRI'], $this->colonne('specialites'));
    }

    public function testScenario3CombinaisonSansRegle(): void
    {
        $this->initialiserSequence(10);
        $this->agir(Role::Agent, 'DESTP');
        $id = $this->saisirDossier('Lycée Agro-industriel', 'PUBLIC', '7IH', type: 'TECHNIQUE', natures: ['INDUSTRIEL', 'AGRICOLE']);
        $this->agir(Role::Responsable, 'DESTP');
        $this->envoyer('POST', self::ADRESSE."/$id/dossier/validation");
        $this->refuser(409, 'matricule.sans_code_type');
        self::assertNull($this->etablissement($id)->getMatricule());

        $this->agir(Role::SuperAdmin);
        $this->envoyer('POST', '/api/admin/codes/regles', ['type_enseignement' => $this->idDe(TypeEnseignement::class, 'TECHNIQUE'), 'natures' => $this->ids(NatureTechnique::class, ['INDUSTRIEL', 'AGRICOLE']), 'code_matricule' => 'TZ']);
        $this->reussir('règle');
        $this->agir(Role::Responsable, 'DESTP');
        self::assertSame('7IH1TZFD100011126', $this->validerDossier($id), 'le refus n’a consommé aucun numéro');
    }

    public function testScenario4PassageAuPolyvalent(): void
    {
        $this->initialiserSequence(10);
        $this->agir(Role::Agent, 'DESG');
        $id = $this->saisirDossier('Lycée de Mfou', 'PUBLIC', '5EM');
        $desg = $this->agir(Role::Responsable, 'DESG');
        $matricule = $this->validerDossier($id);

        $this->agir(Role::Agent, 'DESTP');
        $this->envoyer('POST', '/api/extensions-techniques/recherche', ['matricule' => $matricule]);
        $this->reussir('recherche ciblée');
        $trouve = $this->lu('resultats.0');
        self::assertIsArray($trouve);
        self::assertEqualsCanonicalizing(['nom', 'matricule', 'type', 'ordre', 'secteur', 'sous_systeme', 'arrondissement', 'statut'], array_keys($trouve), 'fiche minimale uniquement');
        $this->client->request('GET', self::ADRESSE."/$id");
        self::assertResponseStatusCodeSame(404);
        $this->televerserPiece('/api/extensions-techniques', ['matricule' => $matricule, 'reference' => 'P-1', 'date' => '2026-12-01', 'objet' => '', 'natures' => array_map(strval(...), $this->ids(NatureTechnique::class, ['INDUSTRIEL']))]);
        $this->reussir('saisie');
        $acte = $this->idRecu();
        $this->agir(Role::Responsable, 'DESTP');
        $this->envoyer('POST', "/api/extensions-techniques/$acte/application");
        $this->reussir('application');

        $this->lire(self::ADRESSE."/$id");
        self::assertSame(['POLYVALENT', 'DESTP', $matricule], [$this->lu('type_enseignement.code'), $this->lu('direction.code'), $this->lu('matricule')]);
        self::assertSame(1, $this->em()->getRepository(Notification::class)->count(['type' => 'EXTENSION_TECHNIQUE_APPLIQUEE', 'destinataire' => $desg->getId()]));
        $this->agir(Role::Responsable, 'DESG');
        $this->lire(self::ADRESSE."/$id");
        self::assertFalse($this->lu('droits.modifier'));
        $this->envoyer('PUT', self::ADRESSE."/$id/contacts", ['telephone' => '600000001']);
        self::assertResponseStatusCodeSame(403);
    }

    /** @param list<string> $natures */
    private function saisirAjout(int $id, array $natures): int
    {
        $this->lire(self::ADRESSE."/$id");
        $actes = array_filter((array) $this->lu('actes'), is_array(...));
        $garder = static function (string $type) use ($actes): array {
            $acte = array_find($actes, static fn (array $a): bool => str_starts_with(\is_string($a['reference'] ?? null) ? $a['reference'] : '', $type)) ?? self::fail("Acte absent : $type");

            return ['reference' => $acte['reference'], 'date' => $acte['date'], 'piece' => \is_array($acte['piece'] ?? null) ? $acte['piece']['id'] : null];
        };
        $this->televerserPiece(self::ADRESSE."/$id/pieces", ['type_piece' => (string) $this->idDe(TypePiece::class, 'ARRETE_EXTENSION')]);
        $this->reussir('pièce');
        $this->lire(self::ADRESSE."/$id");
        $piece = $this->dernierePiece();
        $this->envoyer('PUT', self::ADRESSE."/$id/actes", [
            'creation' => $garder('C '), 'ouverture' => $garder('O '),
            'extensions' => [['type_extension' => $this->idDe(TypeExtension::class, 'AJOUT_NATURE_TECHNIQUE'), 'reference' => 'E1', 'date' => '2026-12-01', 'piece' => $piece, 'natures' => $this->ids(NatureTechnique::class, $natures)]],
        ]);
        $this->reussir('extension');
        $acte = array_find((array) $this->lu('actes'), static fn (mixed $a): bool => \is_array($a) && 'E1' === $a['reference']);

        return \is_array($acte) && \is_int($acte['id']) ? $acte['id'] : self::fail('Extension absente.');
    }

    private function document(string $adresse): string
    {
        $this->client->request('GET', $adresse);
        $reponse = $this->client->getResponse();
        self::assertInstanceOf(BinaryFileResponse::class, $reponse);
        $archive = new \ZipArchive();
        self::assertTrue($archive->open($reponse->getFile()->getPathname()));
        $xml = (string) $archive->getFromName('word/document.xml');
        $archive->close();

        return html_entity_decode((string) preg_replace('/<[^>]+>/', '|', $xml), \ENT_QUOTES | \ENT_XML1);
    }
}

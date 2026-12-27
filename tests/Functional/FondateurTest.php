<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Audit\ActionAudit;
use App\Audit\Entity\JournalAudit;
use App\Commun\Calendrier;
use App\Commun\Saisie\Controles;
use App\Etablissement\Dto\SaisieFondateur;
use App\Etablissement\Entity\Etablissement;
use App\Etablissement\Entity\Fondateur;
use App\Etablissement\Fondateurs;
use App\Etablissement\TypePersonne;
use App\Tests\ApiTestCase;
use App\Tests\JeuEtablissements;
use App\Utilisateur\Role;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Validator\ConstraintViolationInterface;
use Symfony\Component\Validator\Exception\ValidationFailedException;

/** US-033 : RG-35. */
final class FondateurTest extends ApiTestCase
{
    use JeuEtablissements;

    private const array PHYSIQUE = ['type_personne' => 'PHYSIQUE', 'nom' => ' Ngo  Marthe ', 'sexe' => 'F', 'profession' => 'Enseignante', 'telephone' => '+237 600 00 00 01', 'email' => 'Fondateur@Test.cm'];
    private const array MORALE = ['type_personne' => 'MORALE', 'raison_sociale' => 'Groupe scolaire', 'representant_legal' => 'Jean Test', 'nom' => 'ignoré', 'sexe' => 'M'];
    private Etablissement $fiche;

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerListes();
        $this->fiche = $this->creerFiche('GENERAL/PRIVE_LAIC');
    }

    /** Un seul fondateur ; en changer le type efface les champs de l'autre. */
    public function testPersonnePhysiquePuisMorale(): void
    {
        $this->agir(Role::Agent, 'DESG/PRIVE');
        $this->ecrire([]);
        self::assertNull($this->lu('fondateur'));

        $this->ecrire(self::PHYSIQUE);
        self::assertSame([
            'type_personne' => 'PHYSIQUE', 'nom' => 'Ngo Marthe', 'sexe' => 'F', 'profession' => 'Enseignante', 'raison_sociale' => null,
            'representant_legal' => null, 'telephone' => '+237 600 00 00 01', 'email' => 'fondateur@test.cm', 'adresse' => null,
        ], $this->lu('fondateur'));

        $this->ecrire(self::MORALE);
        self::assertSame(['Groupe scolaire', 'Jean Test', null, null, null], [
            $this->lu('fondateur.raison_sociale'), $this->lu('fondateur.representant_legal'), $this->lu('fondateur.nom'), $this->lu('fondateur.sexe'), $this->lu('fondateur.profession'),
        ]);
        self::assertSame(1, $this->em()->getRepository(Fondateur::class)->count());
        // Le précédent reste dans le journal.
        $entree = $this->em()->getRepository(JournalAudit::class)->findOneBy(['action' => ActionAudit::Modification, 'entite' => 'fondateur']);
        self::assertSame('Ngo Marthe', $entree?->getAvant()['nom'] ?? null);

        $this->envoyer('PUT', $this->adresse(), []);
        $this->verifierRefus(['type_personne' => 'referentiel.requis']);
    }

    /**
     * @param array<string, string> $saisie
     * @param array<string, string> $refus
     */
    #[TestWith([['type_personne' => 'MORALE', 'nom' => 'X'], ['raison_sociale' => 'referentiel.requis']])]
    #[TestWith([['type_personne' => 'PHYSIQUE', 'raison_sociale' => 'X'], ['nom' => 'referentiel.requis']])]
    #[TestWith([['nom' => 'X'], ['type_personne' => 'referentiel.requis']])]
    #[TestWith([['type_personne' => 'AUTRE'], ['type_personne' => 'erreur.valeur_invalide']])]
    #[TestWith([['type_personne' => 'PHYSIQUE', 'nom' => 'X', 'telephone' => 'abc', 'email' => 'x'], ['telephone' => 'utilisateur.telephone', 'email' => 'email.invalide']])]
    public function testRefusDeSaisie(array $saisie, array $refus): void
    {
        $this->agir(Role::Agent, 'DESG');
        $this->envoyer('PUT', $this->adresse(), $saisie);
        $this->verifierRefus($refus);
        self::assertSame(0, $this->em()->getRepository(Fondateur::class)->count());
    }

    /** CA : téléphone et courriel requis selon la configuration. */
    #[TestWith([true, false, ['telephone']])]
    #[TestWith([false, true, ['email']])]
    #[TestWith([false, false, []])]
    public function testCoordonneesSelonLaConfiguration(bool $telephone, bool $email, mixed $refus): void
    {
        $service = new Fondateurs($this->em(), self::getContainer()->get(Controles::class), self::getContainer()->get(Calendrier::class), $telephone, $email);
        $champs = [];
        try {
            $service->enregistrer($this->fiche, new SaisieFondateur(TypePersonne::Physique, 'X'), $this->creerUtilisateur());
        } catch (ValidationFailedException $erreur) {
            $champs = array_map(static fn (ConstraintViolationInterface $v): string => $v->getPropertyPath(), iterator_to_array($erreur->getViolations()));
        }
        self::assertSame($refus, $champs);
    }

    #[TestWith([Role::Agent, 'DESG/PRIVE', 200])]
    #[TestWith([Role::Consultation, 'DESG', 403])]
    #[TestWith([Role::Directeur, '*', 403])]
    #[TestWith([Role::Agent, 'DESG/PUBLIC', 404])]
    public function testEcriture(Role $role, string $perimetre, int $statut): void
    {
        $this->agir($role, $perimetre);
        $this->envoyer('PUT', $this->adresse(), self::PHYSIQUE);
        self::assertResponseStatusCodeSame($statut);
    }

    /** Données personnelles : cachées à CONSULTATION par défaut, et toujours au compte établissement. */
    public function testLecture(): void
    {
        $this->agir(Role::Agent, 'DESG');
        $this->ecrire(self::PHYSIQUE);
        foreach ([[Role::Directeur, '*', true], [Role::Consultation, 'DESG', false], [Role::Etablissement, '', false]] as [$role, $perimetre, $visible]) {
            Role::Etablissement === $role ? $this->agirPourEtablissement($this->fiche) : $this->agir($role, $perimetre);
            $this->client->request('GET', self::ADRESSE.'/'.$this->fiche->getId());
            self::assertSame($visible, null !== $this->lu('fondateur'), $role->value);
            self::assertSame($visible, $this->lu('droits.personnelles'), $role->value);
            self::assertSame($visible, str_contains((string) $this->client->getResponse()->getContent(), 'Marthe'), $role->value);
        }
        $this->envoyer('PUT', $this->adresse(), self::PHYSIQUE);
        self::assertResponseStatusCodeSame(403);
    }

    /** @param array<string, string> $saisie */
    private function ecrire(array $saisie): void
    {
        $this->envoyer('PUT', $this->adresse(), $saisie);
        self::assertResponseIsSuccessful((string) $this->client->getResponse()->getContent());
    }

    private function adresse(): string
    {
        return self::ADRESSE.'/'.$this->fiche->getId().'/fondateur';
    }
}

<?php

declare(strict_types=1);

namespace App\Import\Traitement;

use App\Acces\Droits;
use App\Acces\FiltrePerimetre;
use App\Acces\Permission;
use App\Attestation\Entity\Attestation;
use App\Audit\ActionAudit;
use App\Audit\ContexteAudit;
use App\Audit\Journal;
use App\Codification\BlocMatricule;
use App\Codification\CodesMatricule;
use App\Codification\NumerosIsoles;
use App\Codification\Sequence;
use App\Codification\Versions;
use App\Commun\Base\Statistiques;
use App\Commun\Calendrier;
use App\Commun\Erreur\ErreurMetier;
use App\Commun\Normalisation;
use App\Etablissement\Entity\Acte;
use App\Etablissement\Entity\ChefEtablissement;
use App\Etablissement\Entity\ClasseOuverte;
use App\Etablissement\Entity\Etablissement;
use App\Etablissement\Entity\Fondateur;
use App\Etablissement\Entity\PositionGps;
use App\Etablissement\StatutPosition;
use App\Fichier\Stockage;
use App\Immatriculation\AlertesSequence;
use App\Immatriculation\Entity\MatriculeHistorique;
use App\Import\Entity\ImportLot;
use App\Import\Lecture\FichierIllisible;
use App\Import\Lecture\LecteurFichier;
use App\Import\Message;
use App\Import\Modele\Colonne;
use App\Import\Modele\VersionModele;
use App\Import\Rapprochement\Listes;
use App\Import\ResultatLigne;
use App\Import\StatutLot;
use App\Notification\Evenement;
use App\Notification\Notifier;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\LockMode;
use Doctrine\DBAL\ParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Simulation et exécution d'un import (US-053). Les deux font exactement les mêmes écritures ; la simulation les annule.
 * Chaque paquet s'enregistre avec son avancement, ou pas du tout : une coupure ne laisse ni perte ni doublon.
 *
 * @phpstan-type Ligne array{id: int, rang: int, numero_ligne: int, donnees: array<string, string>, matricule: string|null, creer_quand_meme: bool}
 */
final readonly class Traitement
{
    public const int PAQUET = 200;
    /** Compteurs en plus de ceux de ResultatLigne. */
    public const string AVERTISSEMENT = 'AVERTISSEMENT';
    public const string A_COMPLETER = 'A_COMPLETER';
    public const string NON_CONFORME = 'NON_CONFORME';
    public const string SANS_CONTACT = 'SANS_CONTACT';
    public const string SANS_CHEF = 'SANS_CHEF';
    public const string SANS_OUVERTURE = 'SANS_OUVERTURE';
    private const int CODES_INCONNUS = 20;
    /** Pannes de suite qui arrêtent l'import. */
    private const int PANNES = 5;
    /** Remplies en masse par un import, et lues par la recherche. */
    private const array TABLES = [Etablissement::class, Acte::class, ChefEtablissement::class, ClasseOuverte::class, Fondateur::class, PositionGps::class];

    /** @param array{latitude: array{float, float}, longitude: array{float, float}} $emprise */
    public function __construct(
        private EntityManagerInterface $em,
        private ManagerRegistry $doctrine,
        private MessageBusInterface $bus,
        private EcritureLigne $ecriture,
        private Listes $listes,
        private CodesMatricule $codes,
        private Versions $versions,
        private Sequence $sequence,
        private AlertesSequence $alertes,
        private Droits $droits,
        private FiltrePerimetre $perimetre,
        private Stockage $stockage,
        private Calendrier $calendrier,
        private ContexteAudit $audit,
        private Journal $journal,
        private Notifier $notifier,
        private LoggerInterface $logger,
        private Statistiques $statistiques,
        #[Autowire(param: 'app.gps.emprise')]
        private array $emprise,
        #[Autowire(param: 'app.import.lignes_maximum')]
        private int $lignesMaximum,
    ) {
    }

    /** Une exécution exige une simulation terminée ; interrompue, elle reprend où elle s'est arrêtée. */
    public function lancer(ImportLot $lot, bool $simulation): void
    {
        $this->em->wrapInTransaction(function () use ($lot, $simulation): void {
            $this->em->refresh($lot, LockMode::PESSIMISTIC_WRITE);
            $reprise = !$simulation && $lot->estInterrompu();
            $possible = $simulation ? self::peutSimuler($lot) : $lot->estSimule() || $reprise;
            if (!$possible) {
                throw new ErreurMetier('import.etat_incompatible', statut: 409);
            }
            $lot->lancer($simulation, $reprise);
            if (!$reprise) {
                $this->em->getConnection()->executeStatement('UPDATE import_ligne SET resultat = NULL, erreurs = NULL, avertissements = NULL, changements = NULL, homonyme = NULL, numero_ordre = NULL, etablissement_id = NULL WHERE lot_id = ?', [$lot->getId()]);
            }
            $this->em->flush();
            if ($simulation) {
                $this->journal->noter(ActionAudit::Import, 'import_lot', (string) $lot->getId(), ['etape' => 'simulation']);
            } else {
                $this->journal->noter(ActionAudit::Import, 'import_lot', (string) $lot->getId(), ['etape' => 'execution', 'fichier' => $lot->getNomOriginal(), 'empreinte' => $lot->getEmpreinte(), 'lignes' => $lot->getNombreLignes(), 'reprise' => $reprise]);
            }
            $this->bus->dispatch(new TraiterImport((int) $lot->getId()));
        });
    }

    public static function peutSimuler(ImportLot $lot): bool
    {
        return !$lot->estEfface() && StatutLot::EnCours !== $lot->getStatut() && !$lot->estExecute() && !$lot->estInterrompu() && [] === $lot->getManquantes();
    }

    /** Lit le fichier, traite un paquet ou termine. @return bool faux : il n'y a plus rien à faire */
    public function avancer(int $lotId): bool
    {
        $this->em->clear();
        $lot = $this->em->find(ImportLot::class, $lotId);
        if (null === $lot || StatutLot::EnCours !== $lot->getStatut()) {
            return false;
        }
        // Compte suspendu, ou permission retirée depuis le lancement.
        if (!$lot->getCreePar()->peutSeConnecter() || !$this->droits->possede($lot->getCreePar(), Permission::ImportLancer)) {
            $this->interrompre($lotId, new Message('fichier.droit_retire'));

            return false;
        }
        if (0 === $lot->getNombreLignes()) {
            return $this->lire($lot);
        }
        $lignes = $this->suivantes($lot);
        if ([] === $lignes) {
            $this->terminer($lotId);

            return false;
        }
        try {
            $this->paquet($lotId, $lignes);
        } catch (\Throwable $erreur) {
            // Une seule ligne en cause ne doit pas arrêter les autres : elles sont reprises une à une.
            $this->logger->warning("Paquet d'import repris ligne par ligne.", ['lot' => $lotId, 'rang' => $lignes[0]['rang'], 'exception' => $erreur]);
            $this->doctrine->resetManager();
            $enPanne = [];
            foreach ($lignes as $ligne) {
                try {
                    $this->paquet($lotId, [$ligne]);
                    $enPanne = [];
                } catch (\Throwable $erreurLigne) {
                    $this->logger->error("Ligne d'import en erreur.", ['lot' => $lotId, 'ligne' => $ligne['numero_ligne'], 'exception' => $erreurLigne]);
                    $this->doctrine->resetManager();
                    $this->paquet($lotId, [$ligne], enPanne: true);
                    $enPanne[] = $ligne;
                    if (self::PANNES === \count($enPanne) || (\count($enPanne) > 1 && \count($enPanne) === \count($lignes))) {
                        // La cause n'est pas dans les lignes : elles restent à traiter, pour une reprise.
                        $this->reculer($lotId, $enPanne);
                        throw $erreurLigne;
                    }
                }
            }
        }

        return true;
    }

    /** @param non-empty-list<Ligne> $lignes notées en erreur à tort, les dernières traitées */
    private function reculer(int $lotId, array $lignes): void
    {
        $this->em->clear();
        $this->em->wrapInTransaction(function () use ($lotId, $lignes): void {
            $this->em->find(ImportLot::class, $lotId, LockMode::PESSIMISTIC_WRITE)?->avancer($lignes[0]['rang'] - 1, [ResultatLigne::Erreur->value => -\count($lignes)]);
            $this->em->getConnection()->executeStatement('UPDATE import_ligne SET resultat = NULL, erreurs = NULL WHERE id IN (?)', [array_column($lignes, 'id')], [ArrayParameterType::INTEGER]);
            $this->em->flush();
        });
    }

    public function interrompre(int $lotId, Message $raison): void
    {
        $this->doctrine->resetManager();
        $this->em->find(ImportLot::class, $lotId)?->echouer($raison);
        $this->em->flush();
    }

    private function lire(ImportLot $lot): bool
    {
        $lecteur = new LecteurFichier($this->stockage->chemin($lot->getFichier()), pathinfo($lot->getFichier(), \PATHINFO_EXTENSION));
        $champs = $lot->getChamps();
        $exemples = array_map(Normalisation::cle(...), VersionModele::EXEMPLES);
        $base = $this->em->getConnection();
        $rang = 0;
        try {
            $base->transactional(function () use ($lot, $lecteur, $champs, $exemples, $base, &$rang): void {
                $this->em->refresh($lot, LockMode::PESSIMISTIC_WRITE);
                if (0 !== $lot->getNombreLignes()) {
                    return; // Lu entre-temps par un autre processus.
                }
                $base->executeStatement('DELETE FROM import_ligne WHERE lot_id = ?', [$lot->getId()]);
                $tampon = [];
                foreach ($lecteur->lignes($lot->getFeuille()) as $numero => $cellules) {
                    if ($numero <= $lot->getLigneEntetes()) {
                        continue;
                    }
                    $donnees = [];
                    foreach ($champs as $position => $colonne) {
                        if ('' !== ($cellules[$position] ?? '')) {
                            $donnees[$colonne->value] = $cellules[$position];
                        }
                    }
                    $matricule = $donnees[Colonne::Matricule->value] ?? null;
                    if ([] === $donnees || \in_array(Normalisation::cle($matricule ?? ''), $exemples, true)) {
                        continue;
                    }
                    if (++$rang > $this->lignesMaximum) {
                        throw new ErreurMetier('fichier.trop_de_lignes');
                    }
                    array_push($tampon, $lot->getId(), $rang, $numero, json_encode($donnees, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE), null === $matricule ? null : mb_substr($matricule, 0, 100));
                    if (\count($tampon) >= 5 * self::PAQUET) {
                        self::inserer($base, $tampon);
                        $tampon = [];
                    }
                }
                self::inserer($base, $tampon);
                $lot->noterLecture($rang);
                $this->em->flush();
            });
        } catch (ErreurMetier) {
            $this->interrompre((int) $lot->getId(), new Message('fichier.trop_de_lignes', ['maximum' => $this->lignesMaximum]));

            return false;
        } catch (FichierIllisible) {
            $this->interrompre((int) $lot->getId(), new Message('fichier.illisible'));

            return false;
        }
        if (0 === $lot->getNombreLignes()) {
            $this->interrompre((int) $lot->getId(), new Message('fichier.sans_ligne'));

            return false;
        }

        return true;
    }

    /** @param list<mixed> $valeurs cinq par ligne */
    private static function inserer(Connection $base, array $valeurs): void
    {
        if ([] !== $valeurs) {
            $base->executeStatement('INSERT INTO import_ligne (lot_id, rang, numero_ligne, donnees, matricule) VALUES '.implode(', ', array_fill(0, intdiv(\count($valeurs), 5), '(?, ?, ?, ?, ?)')), $valeurs);
        }
    }

    /** @return list<Ligne> */
    private function suivantes(ImportLot $lot): array
    {
        /** @var list<array{id: int, rang: int, numero_ligne: int, donnees: string, matricule: string|null, creer_quand_meme: int}> $lues */
        $lues = $this->em->getConnection()->fetchAllAssociative('SELECT id, rang, numero_ligne, donnees, matricule, creer_quand_meme FROM import_ligne WHERE lot_id = ? AND rang > ? ORDER BY rang LIMIT '.self::PAQUET, [$lot->getId(), $lot->getPosition()]);

        return array_map(static function (array $l): array {
            /** @var array<string, string> $donnees */
            $donnees = json_decode($l['donnees'], true, flags: \JSON_THROW_ON_ERROR);

            return ['donnees' => $donnees, 'creer_quand_meme' => (bool) $l['creer_quand_meme']] + $l;
        }, $lues);
    }

    /**
     * @param non-empty-list<Ligne> $lignes
     * @param bool                  $enPanne la ligne a échoué de façon imprévue : elle est seulement notée
     */
    private function paquet(int $lotId, array $lignes, bool $enPanne = false): void
    {
        $this->em->clear();
        $base = $this->em->getConnection();
        $niveau = $base->getTransactionNestingLevel();
        $base->beginTransaction();
        try {
            $lot = $this->verrouiller($lotId, $lignes, true);
            if (null === $lot) {
                $base->rollBack();

                return; // Déjà traité par un autre processus.
            }
            $simulation = $lot->estSimulation();
            $this->audit->agirPour($lot->getCreePar()->getId());
            $resultats = [];
            if ($enPanne) {
                $d = new DonneesLigne();
                $d->refuser('technique');
                $resultats[] = [$lignes[0], $d, new Issue(ResultatLigne::Erreur), null];
            } else {
                $lecture = new LectureLigne($this->listes->index(), $this->codes->decodeur(), $this->calendrier->aujourdhui(), $this->emprise);
                $lues = array_map(static fn (array $l): DonneesLigne => $lecture->lire($l['donnees']), $lignes);
                $paquet = $this->preparer($lot, $lignes, $lues);
                foreach ($lignes as $i => $ligne) {
                    $issue = $this->ecriture->traiter($lues[$i], $paquet, $ligne['numero_ligne'], $ligne['creer_quand_meme']);
                    $resultats[] = [$ligne, $lues[$i], $issue, $issue->etablissement];
                }
                $this->em->flush();
            }
            // Une simulation ne garde que les fiches qui existaient déjà.
            $ids = array_map(static fn (array $r): ?int => $simulation && ResultatLigne::Creee === $r[2]->resultat ? null : $r[3]?->getId(), $resultats);
            if ($simulation) {
                $base->rollBack();
                $this->em->clear();
                $base->beginTransaction();
                $lot = $this->verrouiller($lotId, $lignes, false);
                if (null === $lot) {
                    $base->rollBack();

                    return;
                }
            }
            $this->noter($lot, $resultats, $ids);
            $base->commit();
        } catch (\Throwable $erreur) {
            while ($base->getTransactionNestingLevel() > $niveau) {
                $base->rollBack();
            }
            throw $erreur;
        } finally {
            $this->audit->agirPour(null);
        }
    }

    /**
     * Même ordre de verrous qu'une validation : les codes, puis le reste. Les codes et les numéros d'ordre ne changent plus jusqu'à la fin.
     *
     * @param non-empty-list<Ligne> $lignes
     */
    private function verrouiller(int $lotId, array $lignes, bool $codes): ?ImportLot
    {
        if ($codes) {
            $this->versions->verrouiller();
        }
        $lot = $this->em->find(ImportLot::class, $lotId, LockMode::PESSIMISTIC_WRITE);

        return null !== $lot && StatutLot::EnCours === $lot->getStatut() && $lot->getPosition() === $lignes[0]['rang'] - 1 ? $lot : null;
    }

    /**
     * @param non-empty-list<Ligne> $lignes
     * @param list<DonneesLigne>    $lues
     */
    private function preparer(ImportLot $lot, array $lignes, array $lues): Paquet
    {
        $base = $this->em->getConnection();
        $matricules = array_values(array_filter(array_column($lignes, 'matricule'), is_string(...)));
        $existants = [];
        foreach ($this->em->getRepository(Etablissement::class)->findBy(['matricule' => $matricules]) as $e) {
            $existants[Paquet::cle((string) $e->getMatricule())] = $e;
        }
        /** @var list<string> $repetes */
        $repetes = $base->fetchFirstColumn('SELECT matricule FROM import_ligne WHERE lot_id = ? AND matricule IN (?) GROUP BY matricule HAVING COUNT(*) > 1', [$lot->getId(), $matricules], [ParameterType::INTEGER, ArrayParameterType::STRING]);

        $inconnus = array_values(array_filter($matricules, static fn (string $m): bool => !isset($existants[Paquet::cle($m)])));
        $corriges = [];
        foreach ([] === $inconnus ? [] : $this->em->getRepository(MatriculeHistorique::class)->findBy(['ancienMatricule' => $inconnus], ['id' => 'ASC']) as $h) {
            $corriges[Paquet::cle($h->getAncienMatricule())] = $h->getEtablissement();
        }

        $numeros = array_values(array_filter(array_map(static fn (DonneesLigne $d): ?int => $d->matricule?->numero, $lues)));
        /** @var list<int|string> $pris */
        $pris = [
            ...$base->fetchFirstColumn('SELECT numero_ordre FROM etablissement WHERE numero_ordre IN (?)', [$numeros], [ArrayParameterType::INTEGER]),
            // En simulation, les lignes précédentes ne sont pas en base.
            ...$base->fetchFirstColumn('SELECT numero_ordre FROM import_ligne WHERE lot_id = ? AND numero_ordre IN (?) AND rang < ?', [$lot->getId(), $numeros, $lignes[0]['rang']], [ParameterType::INTEGER, ArrayParameterType::INTEGER, ParameterType::INTEGER]),
        ];

        $parFiche = static function (array $entites): array {
            $groupes = [];
            foreach ($entites as $entite) {
                \assert($entite instanceof Acte || $entite instanceof ChefEtablissement || $entite instanceof Fondateur || $entite instanceof ClasseOuverte);
                $groupes[(int) $entite->getEtablissement()->getId()][] = $entite;
            }

            return $groupes;
        };
        $fiches = ['etablissement' => array_values($existants)];
        /** @var array<int, list<Acte>> $actes */
        $actes = $parFiche([] === $existants ? [] : $this->em->getRepository(Acte::class)->findBy($fiches));
        /** @var array<int, list<ChefEtablissement>> $chefs */
        $chefs = $parFiche([] === $existants ? [] : $this->em->getRepository(ChefEtablissement::class)->findBy($fiches));
        /** @var array<int, list<Fondateur>> $fondateurs */
        $fondateurs = $parFiche([] === $existants ? [] : $this->em->getRepository(Fondateur::class)->findBy($fiches));
        /** @var array<int, list<ClasseOuverte>> $classes */
        $classes = $parFiche([] === $existants ? [] : $this->em->getRepository(ClasseOuverte::class)->findBy($fiches));
        $attestes = $positions = [];
        if ([] !== $existants) {
            /** @var list<int|string> $ids */
            $ids = $this->em->createQuery('SELECT DISTINCT IDENTITY(a.etablissement) FROM '.Attestation::class.' a WHERE a.etablissement IN (:etablissement)')->setParameters($fiches)->getSingleColumnResult();
            $attestes = array_fill_keys(array_map(intval(...), $ids), true);
            foreach ($this->em->getRepository(PositionGps::class)->findBy([...$fiches, 'statut' => StatutPosition::EnAttente]) as $position) {
                $positions[(int) $position->getEtablissement()->getId()] = $position;
            }
        }

        return new Paquet(
            (int) $lot->getId(), $lot->getCreePar(), $this->calendrier->maintenant(), $this->calendrier->aujourdhui(), $existants,
            array_fill_keys(array_map(Paquet::cle(...), $repetes), true), array_fill_keys(array_map(intval(...), $pris), true), $this->homonymes($lot, $lignes, $lues),
            $actes, array_map(static fn (array $f): Fondateur => $f[0], $fondateurs), $chefs, $corriges, $attestes, $positions, $classes,
        );
    }

    /**
     * Fiches de même nom et de même arrondissement, dans ce que le compte peut lire : ne rien révéler au-delà.
     *
     * @param non-empty-list<Ligne> $lignes
     * @param list<DonneesLigne>    $lues
     *
     * @return array<string, array{nom: string, matricule: string}>
     */
    private function homonymes(ImportLot $lot, array $lignes, array $lues): array
    {
        $arrondissements = $cherches = [];
        foreach ($lues as $d) {
            $arrondissement = $d->element(Colonne::Arrondissement)?->id;
            $empreinte = EcritureLigne::empreinte((string) $d->nom, $arrondissement);
            if (null !== $empreinte && null !== $arrondissement) {
                $cherches[$empreinte] = true;
                $arrondissements[$arrondissement] = $arrondissement;
            }
        }
        if ([] === $cherches) {
            return [];
        }
        $requete = $this->em->createQueryBuilder()->select('e.nom', 'e.matricule', 'IDENTITY(e.arrondissement) AS arrondissement')->from(Etablissement::class, 'e')
            ->where('e.arrondissement IN (:arrondissements)')->setParameter('arrondissements', array_values($arrondissements));
        $this->perimetre->appliquer($requete, 'e', $lot->getCreePar(), Permission::EtablissementVoir);
        $trouves = [];
        /** @var array{nom: string, matricule: string|null, arrondissement: int|string} $e */
        foreach ($requete->getQuery()->toIterable() as $e) {
            $empreinte = (string) EcritureLigne::empreinte($e['nom'], (int) $e['arrondissement']);
            if (isset($cherches[$empreinte])) {
                $trouves[$empreinte] = ['nom' => $e['nom'], 'matricule' => $e['matricule'] ?? '—'];
            }
        }
        /** @var list<array{homonyme: string, matricule: string|null, nom: string|null}> $precedentes */
        $precedentes = $this->em->getConnection()->fetchAllAssociative(
            "SELECT homonyme, matricule, JSON_VALUE(donnees, '$.nom') AS nom FROM import_ligne WHERE lot_id = ? AND homonyme IN (?) AND rang < ? AND resultat = 'CREEE'",
            [$lot->getId(), array_keys($cherches), $lignes[0]['rang']], [ParameterType::INTEGER, ArrayParameterType::STRING, ParameterType::INTEGER],
        );
        foreach ($precedentes as $p) {
            $trouves[$p['homonyme']] ??= ['nom' => (string) $p['nom'], 'matricule' => (string) $p['matricule']];
        }

        return $trouves;
    }

    /**
     * @param list<array{Ligne, DonneesLigne, Issue, Etablissement|null}> $resultats
     * @param list<int|null>                                              $ids
     */
    private function noter(ImportLot $lot, array $resultats, array $ids): void
    {
        $compteurs = [];
        $compter = static function (string $nom, bool $si = true) use (&$compteurs): void {
            if ($si) {
                $compteurs[$nom] = ($compteurs[$nom] ?? 0) + 1;
            }
        };
        $requete = $this->em->getConnection()->prepare('UPDATE import_ligne SET resultat = ?, erreurs = ?, avertissements = ?, changements = ?, homonyme = ?, numero_ordre = ?, etablissement_id = ? WHERE id = ?');
        $json = static fn (array $valeurs): ?string => [] === $valeurs ? null : json_encode($valeurs, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE);
        foreach ($resultats as $i => [$ligne, $d, $issue]) {
            foreach ([$issue->resultat->value, $json($d->erreurs), $json($d->avertissements), $json(array_column($issue->changements, 'value')), $issue->homonyme, $issue->numeroOrdre, $ids[$i], $ligne['id']] as $rang => $valeur) {
                $requete->bindValue($rang + 1, $valeur);
            }
            $requete->executeStatement();
            $compter($issue->resultat->value);
            $compter(self::AVERTISSEMENT, [] !== $d->avertissements);
            if (ResultatLigne::Erreur === $issue->resultat) {
                continue;
            }
            $compter(self::A_COMPLETER, $issue->aCompleter);
            $compter(self::NON_CONFORME, false === $d->matricule?->estConforme());
            // De quoi préparer l'inscription des établissements (docs/12, question 22).
            $compter(self::SANS_CONTACT, null === $d->texte(Colonne::Telephone) && null === $d->texte(Colonne::Email));
            $compter(self::SANS_CHEF, null === $d->texte(Colonne::ChefNom));
            $compter(self::SANS_OUVERTURE, !isset($d->actes['ouverture']));
        }
        $lot->avancer($resultats[array_key_last($resultats) ?? 0][0]['rang'], $compteurs);
        $this->em->flush();
    }

    private function terminer(int $lotId): void
    {
        $execute = $this->em->wrapInTransaction(function () use ($lotId): bool {
            $lot = $this->em->find(ImportLot::class, $lotId, LockMode::PESSIMISTIC_WRITE);
            if (null === $lot || StatutLot::EnCours !== $lot->getStatut()) {
                return false;
            }
            $lot->terminer($this->calendrier->maintenant());
            $lot->avertir([
                ...array_filter($lot->getAvertissements(), static fn (Message $m): bool => \in_array($m->cle, ['fichier.sans_version', 'fichier.version_differente'], true)),
                ...$this->codesInconnus($lotId),
                ...$this->numerosIsoles($lotId),
            ]);
            $this->em->flush();
            if ($lot->estSimulation()) {
                return false;
            }
            $auteur = $lot->getCreePar();
            $this->audit->agirPour($auteur->getId());
            try {
                $this->journal->noter(ActionAudit::Import, 'import_lot', (string) $lotId, ['etape' => 'fin', ...$lot->getCompteurs()]);
            } finally {
                $this->audit->agirPour(null);
            }
            $this->prevenir($lot, $auteur);
            $valeur = $this->sequence->aRelever();
            if (null !== $valeur) {
                $this->alertes->signalerImport($valeur);
            }

            return true;
        });
        if ($execute) {
            try {
                $this->statistiques->actualiser(self::TABLES);
            } catch (\Throwable $erreur) {
                // L'import est terminé et reste valable : seules les recherches peuvent être lentes.
                $this->logger->warning('Statistiques non actualisées.', ['lot' => $lotId, 'exception' => $erreur]);
            }
        }
    }

    private function prevenir(ImportLot $lot, Utilisateur $auteur): void
    {
        $compteurs = $lot->getCompteurs();
        $this->notifier->notifierComptes(new Evenement('IMPORT_TERMINE', [
            'nom' => $lot->getNomOriginal(),
            'creees' => $compteurs[ResultatLigne::Creee->value] ?? 0,
            'mises_a_jour' => $compteurs[ResultatLigne::MiseAJour->value] ?? 0,
            'erreurs' => $compteurs[ResultatLigne::Erreur->value] ?? 0,
        ], '/imports/'.$lot->getId(), 'import_lot', $lot->getId()), $auteur);
    }

    /**
     * Numéros très au-dessus des autres : signalés dès la simulation, car un matricule importé et la séquence sont définitifs.
     *
     * @return list<Message>
     */
    private function numerosIsoles(int $lotId): array
    {
        /** @var array<int, string> $lus */
        $lus = $this->em->getConnection()->fetchAllKeyValue("SELECT numero_ordre, matricule FROM import_ligne WHERE lot_id = ? AND numero_ordre IS NOT NULL AND resultat <> 'ERREUR' ORDER BY numero_ordre DESC LIMIT ".(NumerosIsoles::MAXIMUM + 1), [$lotId]);
        $textes = array_map(static fn (int $n): string => \sprintf('%04d (%s)', $n, $lus[$n]), array_values(array_filter($this->sequence->isoles(array_keys($lus)), static fn (int $n): bool => isset($lus[$n]))));

        return [] === $textes ? [] : [new Message('fichier.numeros_isoles', ['numeros' => implode(', ', $textes)])];
    }

    /**
     * Débuts de matricule absents de la codification, avec leur nombre : « 1CB » ou « 1D… » disent s'il faut
     * corriger un code avant l'exécution (docs/08 §6).
     *
     * @return list<Message>
     */
    private function codesInconnus(int $lotId): array
    {
        $decodeur = $this->codes->decodeur();
        $nombres = [];
        foreach ($this->em->getConnection()->iterateColumn("SELECT matricule FROM import_ligne WHERE lot_id = ? AND matricule IS NOT NULL AND resultat <> 'ERREUR'", [$lotId]) as $matricule) {
            $lu = $decodeur->decoder(\is_string($matricule) ? $matricule : '');
            if (\in_array(BlocMatricule::Localisation->value, $lu->inconnus, true)) {
                $code = $lu->codes[BlocMatricule::Localisation->value];
                $nombres[$code] = ($nombres[$code] ?? 0) + 1;
            }
        }
        arsort($nombres);
        $textes = [];
        foreach (\array_slice($nombres, 0, self::CODES_INCONNUS, true) as $code => $nombre) {
            $textes[] = "$code ($nombre)";
        }

        return [] === $textes ? [] : [new Message('fichier.codes_inconnus', ['codes' => implode(', ', $textes)])];
    }
}

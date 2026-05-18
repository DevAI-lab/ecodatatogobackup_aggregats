<?php

namespace App\Service;

use App\Entity\ValeurIndicateur;
use App\Entity\Indicateur;
use App\Entity\SousIndicateur;
use App\Entity\Periode;
use App\Entity\Unite;
use App\Entity\DomaineEconomique;
use Doctrine\ORM\EntityManagerInterface;
use PhpOffice\PhpSpreadsheet\IOFactory;

class SmartImportService
{
    private $em;
    private $indicateurRepo;
    private $sousIndicateurRepo;
    private $periodeRepo;
    private $uniteRepo;

    // Cache pour optimiser les performances
    private $cacheSI          = [];
    private $cacheIndicateurs = [];

    public function __construct(EntityManagerInterface $em)
    {
        $this->em                 = $em;
        $this->indicateurRepo     = $em->getRepository(Indicateur::class);
        $this->sousIndicateurRepo = $em->getRepository(SousIndicateur::class);
        $this->periodeRepo        = $em->getRepository(Periode::class);
        $this->uniteRepo          = $em->getRepository(Unite::class);
    }

    /**
     * Importe (ou simule l'import de) un fichier Excel/CSV vers la base de données.
     *
     * @param string           $cheminFichier Chemin temporaire du fichier uploadé
     * @param DomaineEconomique $domaineActif  Domaine économique cible
     * @param string           $extension     Extension du fichier : 'xlsx', 'xls' ou 'csv'
     * @param bool             $dryRun        true  = simulation (aucune écriture en base)
     *                                        false = écriture réelle
     *
     * CORRECTIF #3 : suppression du IOFactory::createReader() appelé en tête de méthode
     *                avant le bloc try/catch. Ce reader était :
     *                  (a) inutilisé pour XLSX  (IOFactory::load() prend le relais)
     *                  (b) écrasé   pour CSV   (new Reader\Csv() prend le relais)
     *                  (c) source d'une exception immédiate si $extension était invalide
     *                     (ce qui arrivait systématiquement car le Controller passait
     *                      TRUE/FALSE à la place de la vraie extension — voir CORRECTIF #1).
     *                La détection du bon reader est désormais faite uniquement à l'intérieur
     *                du bloc try/catch, ce qui couvre correctement toutes les erreurs.
     */
    public function importerFichier(
        string $cheminFichier,
        DomaineEconomique $domaineActif,
        string $extension,
        bool $dryRun = false
    ): array {
        // ✅ CORRECTIF #3 — la ligne "$reader = IOFactory::createReader(ucfirst($extension));"
        //    a été supprimée d'ici. Elle provoquait une exception avant même d'entrer
        //    dans le try/catch lorsque $extension était invalide.

        ini_set('memory_limit', '512M');
        set_time_limit(300);

        $rapport = [
            'succes'         => 0,
            'erreurs'        => [],
            'avertissements' => [],
            'lignes'         => [],
        ];

        try {
            if ($extension === 'csv') {
                // 1. Détection de l'encodage
                $contenu  = file_get_contents($cheminFichier);
                $encodage = mb_check_encoding($contenu, 'UTF-8') ? 'UTF-8' : 'CP1252';

                // 2. Configuration du Reader CSV
                $reader = new \PhpOffice\PhpSpreadsheet\Reader\Csv();
                $reader->setDelimiter(';');
                $reader->setInputEncoding($encodage);

                // 3. Chargement effectif du fichier
                $spreadsheet = $reader->load($cheminFichier);
            } else {
                // Pour Excel (XLSX / XLS), IOFactory détecte le format et gère l'UTF-8 nativement
                $spreadsheet = IOFactory::load($cheminFichier);
            }

            $sheet = $spreadsheet->getActiveSheet();
            $rows  = $sheet->toArray(null, true, true, true);
        } catch (\Exception $e) {
            $rapport['erreurs'][] = 'Erreur de lecture du fichier : ' . $e->getMessage();
            return $rapport;
        }

        // Remise à zéro des caches à chaque import
        $this->cacheSI          = [];
        $this->cacheIndicateurs = [];

        $indicateurActuel = null;
        $uniteActuelle    = null;
        $frequenceFichier = null;
        $mappingColonnes  = [];
        $ancreTrouvee     = false;

        foreach ($rows as $index => $rowData) {
            // Transforme [ 'A' => val, 'AA' => val ] en tableau à index numérique
            $data       = array_values($rowData);
            $ligneIndex = $index;

            $data = array_map(fn ($v) => ($v === null) ? null : trim($v), $data);

            // Ignorer les lignes complètement vides
            if (empty(array_filter($data, fn ($v) => $v !== null && $v !== ''))) {
                continue;
            }

            $premiereCellule = trim(strtoupper($data[0] ?? ''));

            if (!$ancreTrouvee) {
                // --- LECTURE DES MÉTADONNÉES (avant la ligne "PERIODE") ---

                if ($premiereCellule === 'INDICATEUR') {
                    $indicateurActuel = $this->trouverOuCreerIndicateur(
                        $data[1] ?? '',
                        $domaineActif,
                        $dryRun
                    );
                    continue;
                }

                if ($premiereCellule === 'UNITE') {
                    $uniteActuelle = $this->trouverOuCreerUnite($data[1] ?? '', $dryRun);
                    continue;
                }

                if (in_array($premiereCellule, ['SERIE', 'FREQUENCE'])) {
                    $frequenceFichier = trim($data[1] ?? '');
                    continue;
                }

                if ($premiereCellule === 'PERIODE') {
                    // Construction du mapping colonne → SousIndicateur
                    foreach ($data as $colIndex => $cellule) {
                        if ($colIndex === 0 || empty($cellule)) {
                            continue;
                        }
                        $si = $this->trouverOuCreerSousIndicateur($cellule, $indicateurActuel, $dryRun);
                        $mappingColonnes[$colIndex] = $si;
                    }
                    if (count($mappingColonnes) > 0) {
                        $ancreTrouvee = true;
                    }
                    continue;
                }
            } else {
                // --- TRAITEMENT DES LIGNES DE DONNÉES ---

                if (!$indicateurActuel || empty($data[0])) {
                    continue;
                }

                try {
                    $periodeObj = $this->trouverOuCreerPeriode($data[0], $frequenceFichier, $dryRun);

                    $lignePreview = [
                        'periode' => $data[0],
                        'status'  => 'new',
                        'valeurs' => [],
                    ];

                    foreach ($mappingColonnes as $colIndex => $siObj) {
                        // Éviter une erreur si la ligne est plus courte que l'en-tête
                        if (!isset($data[$colIndex])) {
                            continue;
                        }

                        $valeurNettoyee = $this->nettoyerNombre($data[$colIndex]);
                        $lignePreview['valeurs'][$siObj->getLibelle()] = $valeurNettoyee;

                        if ($valeurNettoyee !== null) {
                            $existeDeja = $this->em->getRepository(ValeurIndicateur::class)->findOneBy([
                                'sousIndicateur' => $siObj,
                                'periode'        => $periodeObj,
                            ]);

                            if ($existeDeja) {
                                $lignePreview['status'] = 'update';
                                if (!$dryRun && abs($existeDeja->getValeur() - $valeurNettoyee) > 0.0001) {
                                    $existeDeja->setValeur($valeurNettoyee);
                                    if ($uniteActuelle) {
                                        $existeDeja->setUnite($uniteActuelle);
                                    }
                                    $rapport['succes']++;
                                }
                            } else {
                                if (!$dryRun) {
                                    $newVal = new ValeurIndicateur();
                                    $newVal->setIndicateur($indicateurActuel);
                                    $newVal->setSousIndicateur($siObj);
                                    $newVal->setPeriode($periodeObj);
                                    $newVal->setValeur($valeurNettoyee);
                                    if ($uniteActuelle) {
                                        $newVal->setUnite($uniteActuelle);
                                    }
                                    $this->em->persist($newVal);
                                    $rapport['succes']++;
                                }
                            }
                        }
                    }

                    $rapport['lignes'][] = $lignePreview;
                } catch (\Exception $e) {
                    $rapport['erreurs'][] = "Ligne $ligneIndex : " . $e->getMessage();
                }
            }

            // Flush groupé tous les 50 enregistrements pour limiter la pression mémoire
            if (!$dryRun && $ligneIndex % 50 === 0) {
                $this->em->flush();
            }
        }

        if (!$dryRun) {
            $this->em->flush();
        }

        return $rapport;
    }

    // -------------------------------------------------------------------------
    // GESTION DES PÉRIODES
    // -------------------------------------------------------------------------

    private function trouverOuCreerPeriode(string $texte, ?string $frequence, bool $dryRun): Periode
    {
        $libelleStandard = $this->standardiserLibellePeriode(trim($texte));

        $periode = $this->periodeRepo->findOneBy(['libelle' => $libelleStandard]);

        if (!$periode) {
            $periode = new Periode();
            $periode->setLibelle($libelleStandard);
            $periode->setTypePeriode($frequence ?? 'Annuelle');

            $this->calculerDatesPeriode($periode, $libelleStandard);

            if (!$dryRun) {
                $this->em->persist($periode);
                $this->em->flush();
            }
        }

        return $periode;
    }

    /**
     * Convertit les libellés courts (ex : "Janv-23") en libellés longs standardisés
     * (ex : "JANVIER 2023") pour assurer la cohérence en base de données.
     */
    private function standardiserLibellePeriode(string $libelle): string
    {
        $libelle = mb_strtoupper(trim($libelle), 'UTF-8');

        if (preg_match('/^([A-ZÉÛ]+)-(\d{2})$/u', $libelle, $matches)) {
            $moisShort  = $matches[1];
            $anneeShort = $matches[2];
            $anneeFull  = ($anneeShort > 50 ? '19' : '20') . $anneeShort;

            $moisComplet = match ($moisShort) {
                'JANV', 'JAN'          => 'JANVIER',
                'FÉV', 'FEV', 'FÉVR'  => 'FEVRIER',
                'MARS', 'MAR'          => 'MARS',
                'AVR', 'AVRI'          => 'AVRIL',
                'MAI'                  => 'MAI',
                'JUIN'                 => 'JUIN',
                'JUIL'                 => 'JUILLET',
                'AOÛT', 'AOUT'         => 'AOUT',
                'SEPT'                 => 'SEPTEMBRE',
                'OCT'                  => 'OCTOBRE',
                'NOV'                  => 'NOVEMBRE',
                'DÉC', 'DEC'           => 'DECEMBRE',
                default                => $moisShort,
            };

            return "$moisComplet $anneeFull";
        }

        return $libelle;
    }

    private function calculerDatesPeriode(Periode $periode, string $libelle): void
    {
        $parties = explode(' ', $libelle);

        if (count($parties) === 2) {
            $prefixe = $parties[0];
            $annee   = $parties[1];

            if (str_starts_with($prefixe, 'T')) {
                $mois = match ($prefixe) {
                    'T1'    => ['01', '03'],
                    'T2'    => ['04', '06'],
                    'T3'    => ['07', '09'],
                    'T4'    => ['10', '12'],
                    default => ['01', '03'],
                };
                $periode->setDateDebut(new \DateTime("$annee-{$mois[0]}-01"));
                $periode->setDateFin(new \DateTime("$annee-{$mois[1]}-31"));
            } else {
                $m = $this->convertirMoisFrancais($prefixe);
                $d = new \DateTime("$annee-$m-01");
                $periode->setDateDebut($d);
                $periode->setDateFin((clone $d)->modify('last day of this month'));
            }
        } elseif (is_numeric($libelle)) {
            $periode->setDateDebut(new \DateTime("$libelle-01-01"));
            $periode->setDateFin(new \DateTime("$libelle-12-31"));
        }
    }

    private function convertirMoisFrancais(string $mois): string
    {
        return match ($mois) {
            'JANVIER'   => '01',
            'FEVRIER'   => '02',
            'MARS'      => '03',
            'AVRIL'     => '04',
            'MAI'       => '05',
            'JUIN'      => '06',
            'JUILLET'   => '07',
            'AOUT'      => '08',
            'SEPTEMBRE' => '09',
            'OCTOBRE'   => '10',
            'NOVEMBRE'  => '11',
            'DECEMBRE'  => '12',
            default     => '01',
        };
    }

    // -------------------------------------------------------------------------
    // GESTION DE LA HIÉRARCHIE (Indicateur / SousIndicateur / Unite)
    // -------------------------------------------------------------------------

    private function trouverOuCreerIndicateur(string $nom, DomaineEconomique $domaine, bool $dryRun): Indicateur
    {
        $nomNorm = $this->normaliser($nom);

        if (isset($this->cacheIndicateurs[$nomNorm])) {
            return $this->cacheIndicateurs[$nomNorm];
        }

        $obj = $this->indicateurRepo->findOneBy(['libelle' => $nom, 'domaineEconomique' => $domaine]);
        if ($obj) {
            $this->cacheIndicateurs[$nomNorm] = $obj;
            return $obj;
        }

        $new = new Indicateur();
        $new->setLibelle($nom);
        $new->setDomaineEconomique($domaine);
        $new->setCode(strtoupper(substr($nomNorm, 0, 5)) . rand(100, 999));

        if (!$dryRun) {
            $this->em->persist($new);
            $this->em->flush();
        }

        $this->cacheIndicateurs[$nomNorm] = $new;
        return $new;
    }

    private function trouverOuCreerSousIndicateur(string $nom, Indicateur $indicateur, bool $dryRun): SousIndicateur
    {
        $nomNorm = $this->normaliser($nom . $indicateur->getId());

        if (isset($this->cacheSI[$nomNorm])) {
            return $this->cacheSI[$nomNorm];
        }

        $obj = $this->sousIndicateurRepo->findOneBy(['libelle' => $nom, 'indicateur' => $indicateur]);
        if ($obj) {
            $this->cacheSI[$nomNorm] = $obj;
            return $obj;
        }

        $new = new SousIndicateur();
        $new->setLibelle($nom);
        $new->setIndicateur($indicateur);

        if (!$dryRun) {
            $this->em->persist($new);
            $this->em->flush();
        }

        $this->cacheSI[$nomNorm] = $new;
        return $new;
    }

    private function trouverOuCreerUnite(string $texte, bool $dryRun): Unite
    {
        $unite = $this->uniteRepo->findOneBy(['libelle' => trim($texte)]);

        if (!$unite) {
            $unite = new Unite();
            $unite->setLibelle(trim($texte));
            if (!$dryRun) {
                $this->em->persist($unite);
                $this->em->flush();
            }
        }

        return $unite;
    }

    // -------------------------------------------------------------------------
    // UTILITAIRES
    // -------------------------------------------------------------------------

    private function normaliser(string $texte): string
    {
        $texte = mb_strtolower(trim($texte), 'UTF-8');
        $utf8  = [
            '/[áàâãªä]/u' => 'a',
            '/[éèêë]/u'   => 'e',
            '/[íìîï]/u'   => 'i',
            '/[óòôõºö]/u' => 'o',
            '/[úùûü]/u'   => 'u',
            '/ç/'         => 'c',
            '/ñ/'         => 'n',
        ];
        $texte = preg_replace(array_keys($utf8), array_values($utf8), $texte);
        return preg_replace('/[^a-z0-9]/', '', $texte);
    }

    private function nettoyerNombre($valeur): ?float
    {
        if ($valeur === null || $valeur === '') {
            return null;
        }
        $val = str_replace(',', '.', trim($valeur));
        $val = preg_replace('/[^0-9.-]/', '', $val);
        return is_numeric($val) ? (float) $val : null;
    }
}

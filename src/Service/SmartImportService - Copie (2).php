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
    
    private $cacheSI = [];
    private $cacheIndicateurs = [];

    public function __construct(EntityManagerInterface $em)
    {
        $this->em = $em;
        $this->indicateurRepo = $em->getRepository(Indicateur::class);
        $this->sousIndicateurRepo = $em->getRepository(SousIndicateur::class);
        $this->periodeRepo = $em->getRepository(Periode::class);
        $this->uniteRepo = $em->getRepository(Unite::class);
    }

    public function importerFichier(string $cheminFichier, DomaineEconomique $domaineActif): array
    {
        ini_set('memory_limit', '512M');
        set_time_limit(300);

        // IOFactory identifie seul si c'est du .csv, .xlsx ou .xls
        $spreadsheet = IOFactory::load($cheminFichier);
        $sheet = $spreadsheet->getActiveSheet();
    
        // On convertit la feuille en tableau PHP
        // Le paramètre 'null' = valeur par défaut si vide
        // Le 2ème 'true' = CALCULER LES FORMULES EXCEL
        // Le 3ème 'true' = Formater les valeurs (dates, etc.)
        $rows = $sheet->toArray(null, true, true, true);


        $handle = fopen($cheminFichier, "r");
        $rapport = ['succes' => 0, 'erreurs' => [], 'avertissements' => []];
        
        $this->cacheSI = [];
        $this->cacheIndicateurs = [];

        $indicateurActuel = null;
        $uniteActuelle = null;
        $frequenceFichier = null;
        $mappingColonnes = [];
        $groupesEntites = []; 
        $ancreTrouvee = false;
        $ligneIndex = 0;

        while (($data = fgetcsv($handle, 0, ";")) !== FALSE) {
            $ligneIndex++;

            $data = array_map(function($value) {
                if ($value === null) return null;
                return mb_convert_encoding($value, 'UTF-8', 'UTF-8, ISO-8859-1, Windows-1252');
            }, $data);

            if (empty(array_filter($data, function($v) { return trim($v ?? '') !== ''; }))) continue;

            $premiereCellule = trim(strtoupper($data[0] ?? ''));

            if (!$ancreTrouvee) {
                if ($premiereCellule === 'INDICATEUR') {
                    $nom = trim($data[1] ?? '');
                    if (!empty($nom)) {
                        $indicateurActuel = $this->trouverOuCreerIndicateur($nom, $domaineActif, $rapport);
                    }
                    continue;
                }

                if ($premiereCellule === 'UNITE') {
                    $nomUnite = trim($data[1] ?? '');
                    if (!empty($nomUnite)) {
                        $uniteActuelle = $this->trouverOuCreerUnite($nomUnite, $rapport);
                    }
                    continue;
                }

                if (in_array($premiereCellule, ['SERIE', 'FREQUENCE'])) {
                    $frequenceFichier = trim($data[1] ?? '');
                    continue;
                }

                if ($premiereCellule === 'ENTITES' || $premiereCellule === 'GROUPE') {
                    $lastGroupValue = "";
                    foreach ($data as $idx => $val) {
                        if ($idx === 0) continue; 
                        $valTrim = trim($val ?? '');
                        if (!empty($valTrim)) { $lastGroupValue = $valTrim; }
                        $groupesEntites[$idx] = $lastGroupValue;
                    }
                    continue;
                }

                if ($premiereCellule === 'PERIODE') {
                    $mappingPotentiel = [];
                    foreach ($data as $colIndex => $cellule) {
                        $nomCellule = trim($cellule ?? '');
                        if ($colIndex === 0 || empty($nomCellule) || in_array(strtoupper($nomCellule), ['TOTAL', 'LIBELLE'])) continue;

                        if (isset($groupesEntites[$colIndex]) && !empty($groupesEntites[$colIndex])) {
                            $nomComplet = $groupesEntites[$colIndex] . ' - ' . $nomCellule;
                        } else {
                            $nomComplet = $nomCellule;
                        }

                        // --- LOGIQUE CORRIGÉE : On passe l'Indicateur parent ---
                        $si = $this->trouverOuCreerSousIndicateur($nomComplet, $indicateurActuel, $rapport);
                        $mappingPotentiel[$colIndex] = $si;
                    }

                    if (count($mappingPotentiel) > 0) {
                        $mappingColonnes = $mappingPotentiel;
                        $ancreTrouvee = true;
                    }
                    continue;
                }
            } else {
                if (!$indicateurActuel || empty($premiereCellule)) continue;

                try {
                    $periodeObj = $this->trouverOuCreerPeriode($premiereCellule, $frequenceFichier);

                    foreach ($mappingColonnes as $colIndex => $sousIndicateurObj) {
                        $valeurBrute = $data[$colIndex] ?? null;
                        $valeurNettoyee = $this->nettoyerNombre($valeurBrute);

                        if ($valeurNettoyee !== null) {
                            $existeDeja = $this->em->getRepository(ValeurIndicateur::class)->findOneBy([
                                'indicateur'     => $indicateurActuel,
                                'sousIndicateur' => $sousIndicateurObj,
                                'periode'        => $periodeObj,
                            ]);

                            if (!$existeDeja) {
                                $valeurEntite = new ValeurIndicateur();
                                $valeurEntite->setIndicateur($indicateurActuel);
                                $valeurEntite->setSousIndicateur($sousIndicateurObj);
                                $valeurEntite->setPeriode($periodeObj);
                                $valeurEntite->setValeur($valeurNettoyee);
                                if ($uniteActuelle) $valeurEntite->setUnite($uniteActuelle);
                                
                                $this->em->persist($valeurEntite);
                                $rapport['succes']++;
                            } else {
                                if (abs($existeDeja->getValeur() - $valeurNettoyee) > 0.0001) {
                                    $existeDeja->setValeur($valeurNettoyee);
                                    if ($uniteActuelle) $existeDeja->setUnite($uniteActuelle);
                                    $rapport['succes']++;
                                }
                            }
                        }
                    }
                } catch (\Exception $e) {
                    $rapport['erreurs'][] = "Ligne $ligneIndex : " . $e->getMessage();
                }
            }
            if ($ligneIndex % 50 === 0) { $this->em->flush(); }
        }

        $this->em->flush();
        fclose($handle);
        return $rapport;
    }

    private function normaliser(string $texte): string
    {
        $texte = mb_strtolower(trim($texte), 'UTF-8');
        $utf8 = ['/[áàâãªä]/u' => 'a', '/[éèêë]/u' => 'e', '/[íìîï]/u' => 'i', '/[óòôõºö]/u' => 'o', '/[úùûü]/u' => 'u', '/ç/' => 'c', '/ñ/' => 'n'];
        $texte = preg_replace(array_keys($utf8), array_values($utf8), $texte);
        return preg_replace('/[^a-z0-9]/', '', $texte);
    }

    private function trouverOuCreerIndicateur(string $nom, DomaineEconomique $domaine, &$rapport): Indicateur
    {
        $nomNorm = $this->normaliser($nom);
        if (isset($this->cacheIndicateurs[$nomNorm])) return $this->cacheIndicateurs[$nomNorm];

        $obj = $this->indicateurRepo->findOneBy(['libelle' => $nom, 'domaineEconomique' => $domaine]);
        if ($obj) {
            $this->cacheIndicateurs[$nomNorm] = $obj;
            return $obj;
        }

        $new = new Indicateur();
        $new->setLibelle($nom);
        $new->setDomaineEconomique($domaine); // <-- Lien Domaine > Indicateur
        $new->setCode(strtoupper(substr($nomNorm, 0, 5)) . rand(100, 999));
        
        $this->em->persist($new);
        $this->em->flush(); 
        $this->cacheIndicateurs[$nomNorm] = $new;
        return $new;
    }

    // --- LOGIQUE DE HIÉRARCHIE IMPLÉMENTÉE ICI ---
    private function trouverOuCreerSousIndicateur(string $nom, Indicateur $indicateur, &$rapport): SousIndicateur
    {
        $nomNorm = $this->normaliser($nom);
        if (isset($this->cacheSI[$nomNorm])) return $this->cacheSI[$nomNorm];

        // On cherche s'il existe déjà pour cet indicateur précis
        $obj = $this->sousIndicateurRepo->findOneBy(['libelle' => $nom, 'indicateur' => $indicateur]);

        if ($obj) {
            $this->cacheSI[$nomNorm] = $obj;
            return $obj;
        }

        $new = new SousIndicateur();
        $new->setLibelle($nom); 
        $new->setIndicateur($indicateur); // <-- Lien Indicateur > Sous-Indicateur
        
        $this->em->persist($new);
        $this->em->flush(); 
        $this->cacheSI[$nomNorm] = $new;
        return $new;
    }

    private function trouverOuCreerUnite(string $texte, &$rapport): Unite
    {
        $unite = $this->uniteRepo->findOneBy(['libelle' => trim($texte)]);
        if (!$unite) {
            $unite = new Unite();
            $unite->setLibelle(trim($texte));
            $this->em->persist($unite);
            $this->em->flush();
        }
        return $unite;
    }

    private function trouverOuCreerPeriode(string $texte, ?string $frequenceFichier): Periode
    {
        $libelle = strtoupper(trim($texte));
        $periode = $this->periodeRepo->findOneBy(['libelle' => $libelle]);
        if (!$periode) {
            $periode = new Periode();
            $periode->setLibelle($libelle);
            $periode->setTypePeriode($frequenceFichier ?? 'Annuelle');
            $this->em->persist($periode);
            $this->em->flush(); 
        }
        return $periode;
    }

    private function nettoyerNombre($valeur): ?float
    {
        if ($valeur === null || $valeur === '') return null;
        $val = str_replace(',', '.', trim($valeur));
        $val = preg_replace('/[^0-9.-]/', '', $val);
        return is_numeric($val) ? (float)$val : null;
    }
}
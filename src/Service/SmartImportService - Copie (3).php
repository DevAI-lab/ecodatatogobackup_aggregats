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

        $dryRun = false;
        ini_set('memory_limit', '512M');
        set_time_limit(300);

        $rapport = ['succes' => 0, 'erreurs' => [], 'avertissements' => []];

        if (!$dryRun) {
        $this->em->flush(); // On n'enregistre que si ce n'est pas une simulation
        }

        try {
            // 1. Chargement universel (Excel ou CSV) avec calcul des formules
            $spreadsheet = IOFactory::load($cheminFichier);
            $sheet = $spreadsheet->getActiveSheet();
            
            // On récupère tout dans un tableau. 
            // null = valeur vide, true = calcule les formules, true = formatage, true = index par colonne (A,B..)
            $rows = $sheet->toArray(null, true, true, true);
        } catch (\Exception $e) {
            $rapport['erreurs'][] = "Erreur de lecture du fichier : " . $e->getMessage();
            return $rapport;
        }

        $this->cacheSI = [];
        $this->cacheIndicateurs = [];

        $indicateurActuel = null;
        $uniteActuelle = null;
        $frequenceFichier = null;
        $mappingColonnes = [];
        $groupesEntites = []; 
        $ancreTrouvee = false;

        foreach ($rows as $index => $rowData) {
            // On convertit les clés 'A', 'B' en index numériques 0, 1 pour garder ta logique
            $data = array_values($rowData);
            $ligneIndex = $index;

            // Nettoyage de base
            $data = array_map(function($value) {
                return ($value === null) ? null : trim($value);
            }, $data);

            // On saute les lignes totalement vides
            if (empty(array_filter($data, fn($v) => $v !== null && $v !== ''))) continue;

            $premiereCellule = trim(strtoupper($data[0] ?? ''));

            if (!$ancreTrouvee) {
                // --- A. Détection des métadonnées ---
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
                        if (!empty($val)) { $lastGroupValue = $val; }
                        $groupesEntites[$idx] = $lastGroupValue;
                    }
                    continue;
                }

                // --- B. Détection de l'Ancre (Ligne PERIODE) ---
                if ($premiereCellule === 'PERIODE') {
                    $mappingPotentiel = [];
                    if (!$indicateurActuel) {
                        $rapport['erreurs'][] = "Ligne $ligneIndex : Impossible de mapper les sous-indicateurs car aucun INDICATEUR n'a été défini plus haut.";
                        continue;
                    }

                    $mappingPotentiel = [];
                    foreach ($data as $colIndex => $cellule) {
                        $cellule = trim($cellule ?? '');
                        if ($colIndex === 0 || empty($cellule) || in_array(strtoupper($cellule), ['TOTAL', 'LIBELLE'])) continue;

                        $nomComplet = (isset($groupesEntites[$colIndex]) && !empty($groupesEntites[$colIndex])) 
                            ? $groupesEntites[$colIndex] . ' - ' . $cellule 
                            : $cellule;

                        // On lie le Sous-Indicateur à son parent Indicateur ici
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
                // --- C. Traitement des valeurs statistiques ---
                if (!$indicateurActuel || empty($data[0])) continue;

                try {
                    $periodeObj = $this->trouverOuCreerPeriode($data[0], $frequenceFichier);

                    foreach ($mappingColonnes as $colIndex => $sousIndicateurObj) {
                        // $data[$colIndex] contient déjà la valeur calculée si c'était une formule
                        $valeurNettoyee = $this->nettoyerNombre($data[$colIndex]);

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
                                // Update si changement significatif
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

            // Flush par lots pour la performance
            if ($ligneIndex % 50 === 0) { $this->em->flush(); }
        }
        $this->em->flush();
        return $rapport;
    }

    // --- FONCTIONS DE GESTION DE LA HIÉRARCHIE ---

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
        $new->setDomaineEconomique($domaine); 
        $new->setCode(strtoupper(substr($nomNorm, 0, 5)) . rand(100, 999));
        
        $this->em->persist($new);
        $this->em->flush(); 
        $this->cacheIndicateurs[$nomNorm] = $new;
        return $new;
    }

    private function trouverOuCreerSousIndicateur(string $nom, Indicateur $indicateur, &$rapport): SousIndicateur
    {
        // On normalise pour le cache mais on cherche sur le libelle exact + parent
        $nomNorm = $this->normaliser($nom . $indicateur->getId());
        if (isset($this->cacheSI[$nomNorm])) return $this->cacheSI[$nomNorm];

        $obj = $this->sousIndicateurRepo->findOneBy(['libelle' => $nom, 'indicateur' => $indicateur]);

        if ($obj) {
            $this->cacheSI[$nomNorm] = $obj;
            return $obj;
        }

        $new = new SousIndicateur();
        $new->setLibelle($nom); 
        $new->setIndicateur($indicateur); // <--- LIEN PARENTAL ÉTABLI ICI
        
        $this->em->persist($new);
        $this->em->flush(); 
        $this->cacheSI[$nomNorm] = $new;
        return $new;
    }

    // --- UTILITAIRES ---

    private function normaliser(string $texte): string
    {
        $texte = mb_strtolower(trim($texte), 'UTF-8');
        $utf8 = ['/[áàâãªä]/u' => 'a', '/[éèêë]/u' => 'e', '/[íìîï]/u' => 'i', '/[óòôõºö]/u' => 'o', '/[úùûü]/u' => 'u', '/ç/' => 'c', '/ñ/' => 'n'];
        $texte = preg_replace(array_keys($utf8), array_values($utf8), $texte);
        return preg_replace('/[^a-z0-9]/', '', $texte);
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

            // --- INTERVENTION : CALCUL DES DATES ---
            $dateDebut = null;
            $dateFin = null;
            $parties = explode(' ', $libelle);

            if (count($parties) === 2) {
                $prefixe = $parties[0]; // T1 ou JANVIER
                $annee = $parties[1];

                if (str_starts_with($prefixe, 'T')) { 
                    // Cas Trimestres : T1 2012
                    $moisDebut = match($prefixe) { 'T1'=>'01', 'T2'=>'04', 'T3'=>'07', 'T4'=>'10', default=>'01' };
                    $moisFin = match($prefixe) { 'T1'=>'03', 'T2'=>'06', 'T3'=>'09', 'T4'=>'12', default=>'03' };
                    $dateDebut = new \DateTime("$annee-$moisDebut-01");
                    $dateFin = new \DateTime("$annee-$moisFin-31");
                } else {
                    // Cas Mois : JANVIER 2012
                    $numMois = $this->convertirMoisFrancais($prefixe);
                    $dateDebut = new \DateTime("$annee-$numMois-01");
                    $dateFin = (clone $dateDebut)->modify('last day of this month');
                }
            } elseif (is_numeric($libelle)) {
                // Cas Année seule : 2012
                $dateDebut = new \DateTime("$libelle-01-01");
                $dateFin = new \DateTime("$libelle-12-31");
            }

            if ($dateDebut) $periode->setDateDebut($dateDebut);
            if ($dateFin) $periode->setDateFin($dateFin);
            // ---------------------------------------

            $this->em->persist($periode);
            $this->em->flush(); 
        }
        return $periode;
    }

    // --- NOUVEL UTILITAIRE ---
    private function convertirMoisFrancais(string $mois): string
    {
        return match($mois) {
            'JANVIER', 'JAN' => '01',
            'FEVRIER', 'FEV' => '02',
            'MARS'           => '03',
            'AVRIL', 'AVR'   => '04',
            'MAI'            => '05',
            'JUIN'           => '06',
            'JUILLET', 'JUI' => '07',
            'AOUT'           => '08',
            'SEPTEMBRE','SEP'=> '09',
            'OCTOBRE', 'OCT' => '10',
            'NOVEMBRE', 'NOV'=> '11',
            'DECEMBRE', 'DEC'=> '12',
            default          => '01'
        };
    }

    private function nettoyerNombre($valeur): ?float
    {
        if ($valeur === null || $valeur === '') return null;
        // Gère les virgules et supprime les espaces ou symboles parasites
        $val = str_replace(',', '.', trim($valeur));
        $val = preg_replace('/[^0-9.-]/', '', $val);
        return is_numeric($val) ? (float)$val : null;
    }
}
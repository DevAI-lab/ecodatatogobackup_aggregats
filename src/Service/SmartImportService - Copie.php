<?php

namespace App\Service;

use App\Entity\ValeurIndicateur;
use App\Entity\Indicateur;
use App\Entity\SousIndicateur;
use App\Entity\Periode;
use App\Entity\Unite;
use App\Entity\DomaineEconomique;
use Doctrine\ORM\EntityManagerInterface;

class SmartImportService
{
    private $em;
    private $indicateurRepo;
    private $sousIndicateurRepo;
    private $periodeRepo;
    private $uniteRepo;
    
    // Cache interne pour éviter les doublons durant l'exécution du script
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
        // On augmente la mémoire et le temps d'exécution pour les gros fichiers
        ini_set('memory_limit', '512M');
        set_time_limit(300);

        $handle = fopen($cheminFichier, "r");
        $rapport = ['succes' => 0, 'erreurs' => [], 'avertissements' => []];
        
        // On vide le cache à chaque nouvel import
        $this->cacheSI = [];
        $this->cacheIndicateurs = [];

        $indicateurActuel = null;
        $uniteActuelle = null;
        $frequenceFichier = null;
        $mappingColonnes = [];
        $groupesEntites = []; // Stockage pour la ligne "ENTITES"
        $ancreTrouvee = false;
        $ligneIndex = 0;

        while (($data = fgetcsv($handle, 0, ";")) !== FALSE) {
            $ligneIndex++;

            // Nettoyage de l'encodage (UTF-8)
            $data = array_map(function($value) {
                if ($value === null) return null;
                return mb_convert_encoding($value, 'UTF-8', 'UTF-8, ISO-8859-1, Windows-1252');
            }, $data);

            // Si ligne vide, on passe
            if (empty(array_filter($data, function($v) { return trim($v ?? '') !== ''; }))) continue;

            $premiereCellule = trim(strtoupper($data[0] ?? ''));

            if (!$ancreTrouvee) {
                // --- 1. Détection de l'Indicateur ---
                if ($premiereCellule === 'INDICATEUR') {
                    $nom = trim($data[1] ?? '');
                    if (!empty($nom)) {
                        $indicateurActuel = $this->trouverOuCreerIndicateur($nom, $domaineActif, $rapport);
                    }
                    continue;
                }

                // --- 2. Détection de l'Unité ---
                if ($premiereCellule === 'UNITE') {
                    $nomUnite = trim($data[1] ?? '');
                    if (!empty($nomUnite)) {
                        $uniteActuelle = $this->trouverOuCreerUnite($nomUnite, $rapport);
                    }
                    continue;
                }

                // --- 3. Détection de la Fréquence ---
                if (in_array($premiereCellule, ['SERIE', 'FREQUENCE'])) {
                    $frequenceFichier = trim($data[1] ?? '');
                    continue;
                }

                // --- 4. Détection de la ligne de GROUPE (ex: Entreprises) ---
                // C'est ici que la magie opère pour les cellules fusionnées
                if ($premiereCellule === 'ENTITES' || $premiereCellule === 'GROUPE') {
                    $lastGroupValue = "";
                    foreach ($data as $idx => $val) {
                        if ($idx === 0) continue; // On saute la colonne A (le mot clé)
                        
                        $valTrim = trim($val ?? '');
                        // Si la case contient du texte, on le garde comme "Valeur courante"
                        if (!empty($valTrim)) {
                            $lastGroupValue = $valTrim;
                        }
                        // On remplit le tableau avec la "Valeur courante" (gère les cellules vides du CSV)
                        $groupesEntites[$idx] = $lastGroupValue;
                    }
                    continue;
                }

                // --- 5. Détection de la ligne PERIODE (L'Ancre) ---
                if ($premiereCellule === 'PERIODE') {
                    $mappingPotentiel = [];
                    foreach ($data as $colIndex => $cellule) {
                        $nomCellule = trim($cellule ?? '');
                        
                        // On ignore la colonne A et les colonnes vides ou techniques
                        if ($colIndex === 0 || empty($nomCellule) || in_array(strtoupper($nomCellule), ['TOTAL', 'LIBELLE'])) continue;

                        // CONSTRUCTION DU NOM COMPLET
                        // Si on a détecté des entités au-dessus, on les fusionne : "CIMTOGO - Production"
                        if (isset($groupesEntites[$colIndex]) && !empty($groupesEntites[$colIndex])) {
                            $nomComplet = $groupesEntites[$colIndex] . ' - ' . $nomCellule;
                        } else {
                            $nomComplet = $nomCellule;
                        }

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
                // --- TRAITEMENT DES DONNÉES (Lignes sous PERIODE) ---
                
                // Si pas d'indicateur défini, on ne peut rien faire
                if (!$indicateurActuel || empty($premiereCellule)) continue;

                try {
                    // Gestion de la Période (Année, Trimestre...)
                    $periodeObj = $this->trouverOuCreerPeriode($premiereCellule, $frequenceFichier);

                    foreach ($mappingColonnes as $colIndex => $sousIndicateurObj) {
                        $valeurBrute = $data[$colIndex] ?? null;
                        $valeurNettoyee = $this->nettoyerNombre($valeurBrute);

                        // Si on a un vrai chiffre
                        if ($valeurNettoyee !== null) {
                            $existeDeja = $this->em->getRepository(ValeurIndicateur::class)->findOneBy([
                                'indicateur'    => $indicateurActuel,
                                'sousIndicateur' => $sousIndicateurObj,
                                'periode'        => $periodeObj,
                                // On ne met pas la valeur dans le critère pour pouvoir faire un UPDATE si ça change
                            ]);

                            if (!$existeDeja) {
                                // INSERTION
                                $valeurEntite = new ValeurIndicateur();
                                $valeurEntite->setIndicateur($indicateurActuel);
                                $valeurEntite->setSousIndicateur($sousIndicateurObj);
                                $valeurEntite->setPeriode($periodeObj);
                                $valeurEntite->setValeur($valeurNettoyee);
                                if ($uniteActuelle) $valeurEntite->setUnite($uniteActuelle);
                                
                                $this->em->persist($valeurEntite);
                                $rapport['succes']++;
                            } else {
                                // MISE À JOUR (Si la valeur a changé dans le fichier excel)
                                if (abs($existeDeja->getValeur() - $valeurNettoyee) > 0.0001) {
                                    $existeDeja->setValeur($valeurNettoyee);
                                    if ($uniteActuelle) $existeDeja->setUnite($uniteActuelle);
                                    $rapport['succes']++; // On compte aussi les mises à jour
                                }
                            }
                        }
                    }
                } catch (\Exception $e) {
                    $rapport['erreurs'][] = "Ligne $ligneIndex : " . $e->getMessage();
                }
            }
            
            // Flush par lots pour optimiser la mémoire
            if ($ligneIndex % 50 === 0) { $this->em->flush(); }
        }

        $this->em->flush();
        fclose($handle);
        return $rapport;
    }

    // --- FONCTIONS PRIVÉES ---

    private function normaliser(string $texte): string
    {
        $texte = mb_strtolower(trim($texte), 'UTF-8');
        $utf8 = [
            '/[áàâãªä]/u' => 'a', '/[éèêë]/u' => 'e', '/[íìîï]/u' => 'i',
            '/[óòôõºö]/u' => 'o', '/[úùûü]/u' => 'u', '/ç/' => 'c', '/ñ/' => 'n'
        ];
        $texte = preg_replace(array_keys($utf8), array_values($utf8), $texte);
        return preg_replace('/[^a-z0-9]/', '', $texte);
    }

    private function trouverOuCreerIndicateur(string $nom, DomaineEconomique $domaine, &$rapport): Indicateur
    {
        $nomNorm = $this->normaliser($nom);
        
        // Check Cache
        if (isset($this->cacheIndicateurs[$nomNorm])) return $this->cacheIndicateurs[$nomNorm];

        // Check BDD
        $tous = $this->indicateurRepo->findAll();
        foreach ($tous as $obj) {
            if ($this->normaliser($obj->getLibelle()) === $nomNorm) {
                $this->cacheIndicateurs[$nomNorm] = $obj;
                return $obj;
            }
        }

        // Création
        $new = new Indicateur();
        $new->setLibelle($nom);
        $new->setDomaineEconomique($domaine);
        $new->setCode(strtoupper(substr($nomNorm, 0, 5)) . rand(100, 999)); // Code temporaire
        
        $this->em->persist($new);
        $this->em->flush(); 
        $this->cacheIndicateurs[$nomNorm] = $new;
        $rapport['avertissements'][] = "Nouvel indicateur créé : '$nom'";
        return $new;
    }

    private function trouverOuCreerSousIndicateur(string $nom, Indicateur $indicateur, &$rapport): SousIndicateur
{
    $nomNorm = $this->normaliser($nom);

    if (isset($this->cacheSI[$nomNorm])) return $this->cacheSI[$nomNorm];

    // On cherche si le sous-indicateur existe déjà POUR CET INDICATEUR
    $obj = $this->sousIndicateurRepo->findOneBy([
        'libelle' => $nom,
        'indicateur' => $indicateur // On filtre par le parent
    ]);

    if ($obj) {
        $this->cacheSI[$nomNorm] = $obj;
        return $obj;
    }

    // Création s'il n'existe pas
    $new = new SousIndicateur();
    $new->setLibelle($nom); 
    $new->setIndicateur($indicateur); // <--- L'ORGANISATION SE FAIT ICI !
    
    $this->em->persist($new);
    // On ne flush pas ici, le flush est géré par lots dans la boucle principale
    $this->cacheSI[$nomNorm] = $new;
    $rapport['avertissements'][] = "Nouveau sous-indicateur créé et lié à '{$indicateur->getLibelle()}' : '$nom'";
    
    return $new;
}

    private function trouverOuCreerUnite(string $texte, &$rapport): Unite
    {
        $libelle = trim($texte);
        $unite = $this->uniteRepo->findOneBy(['libelle' => $libelle]);

        if (!$unite) {
            $unite = new Unite();
            $unite->setLibelle($libelle);
            $this->em->persist($unite);
            $this->em->flush();
            $rapport['avertissements'][] = "Nouvelle unité créée : '$libelle'";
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

    // 1. On remplace la virgule par un point
    $val = str_replace(',', '.', trim($valeur));

    // 2. On supprime ABSOLUMENT TOUT ce qui n'est pas un chiffre, un point ou un signe moins
    // Cela élimine l'espace classique, l'espace insécable (160), 
    // l'espace fin (u202f), et même les symboles monétaires s'il y en a.
    $val = preg_replace('/[^0-9.-]/', '', $val);

    // 3. On vérifie si après ce nettoyage extrême, on a bien un nombre
    if (is_numeric($val)) {
        return (float)$val;
    }

    return null;
}
}
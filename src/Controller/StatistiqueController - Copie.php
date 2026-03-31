<?php

namespace App\Controller;

use App\Repository\DomaineEconomiqueRepository;
use App\Repository\IndicateurRepository;
use App\Repository\SousIndicateurRepository;
use App\Repository\ValeurIndicateurRepository;
use App\Repository\PeriodeRepository; // Pour accéder à la base de données des périodes
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\JsonResponse; // Pour répondre en JSON au JavaScript
use Symfony\Component\Routing\Attribute\Route; // Pour définir l'URL de l'API


class StatistiqueController extends AbstractController
{
    #[Route('/statistiques/{codeDomaine}', name: 'app_statistiques', defaults: ['codeDomaine' => 'COM'])]
    public function index(
        string $codeDomaine,
        ValeurIndicateurRepository $repo,
        DomaineEconomiqueRepository $domaineRepo,
        PeriodeRepository $periodeRepo,
        IndicateurRepository $indicateurRepo,
        SousIndicateurRepository $sousIndRepo,
        Request $request,
    ): Response {
        // 1. Récupérer le domaine actif
        $domaine = $domaineRepo->findOneBy(['code' => $codeDomaine]);
        $idDebut = $request->query->get('periode_debut');
        $idFin = $request->query->get('periode_fin');
        // 1. Récupérer tous les domaines pour le menu de gauche
        $domaines = $domaineRepo->findAll();

        $dateDebutObj = null;
        $dateFinObj = null;

        if ($idDebut) {
            $pDebut = $periodeRepo->find($idDebut);
            if ($pDebut) $dateDebutObj = $pDebut->getDateDebut();
        }
        
        if ($idFin) {
            $pFin = $periodeRepo->find($idFin);
            if ($pFin) $dateFinObj = $pFin->getDateFin(); // On prend la date de FIN de la période de fin
        }
            if (!$domaine) {
                throw $this->createNotFoundException("Le domaine '$codeDomaine' n'existe pas.");
            }

        // 2. Extraire les indicateurs du domaine
        $indicateursCollection = $domaine->getIndicateur();
        $indicateurIdsDuDomaine = [];
        foreach ($indicateursCollection as $ind) {
            $indicateurIdsDuDomaine[] = $ind->getId();
        }

        // 3. Récupérer uniquement les sous-indicateurs liés à ces indicateurs
        $sousIndicateursFiltres = [];
        if (!empty($indicateurIdsDuDomaine)) {
            $sousIndicateursFiltres = $sousIndRepo->findBy(['indicateur' => $indicateurIdsDuDomaine]);
        }

        // --- MODIFICATION ICI : ÉTAPE 4 ---
        // 4. Récupérer les filtres de l'URL (y compris les dates)
        $search = $request->query->get('q');
        $selectedInds = $request->query->all('filtre_indicateur');
        $selectedFreq = $request->query->get('frequence');
        $selectedSousInds = $request->query->all('filtre_sous_indicateur');
        
        // Ajout des nouvelles variables de date
        $dateDebut = $request->query->get('periode_debut'); 
        $dateFin = $request->query->get('periode_fin');

        // --- MODIFICATION ICI : ÉTAPE 5 ---
        // 5. Appeler le repository avec TOUS les filtres (7 arguments au total)
        $valeurs = $repo->findByFiltres(
            $domaine, 
            $search, 
            $selectedInds, 
            $selectedFreq, 
            $selectedSousInds,
            $dateDebutObj, // On passe l'OBJET DATE (Position 6)
            $dateFinObj    // On passe l'OBJET DATE (Position 7)
        );


   // --- LOGIQUE DE LA POP-UP CORRIGÉE (DQL COMPATIBLE) ---
$alerteFrequence = null;

if (empty($valeurs) && !empty($selectedInds)) {
    // 1. On récupère les bornes (MIN et MAX des dates)
    $qbBounds = $repo->createQueryBuilder('v')
        ->join('v.periode', 'p')
        ->select('MIN(p.dateDebut) as minDate', 'MAX(p.dateFin) as maxDate')
        ->where('v.indicateur IN (:inds)')
        ->setParameter('inds', $selectedInds);

    if (!empty($selectedSousInds)) {
        $qbBounds->andWhere('v.sousIndicateur IN (:sinds)')
                 ->setParameter('sinds', $selectedSousInds);
    }
    $bounds = $qbBounds->getQuery()->getSingleResult();

    // 2. On récupère les fréquences disponibles (DISTINCT)
    $qbFreq = $repo->createQueryBuilder('v')
        ->join('v.periode', 'p')
        ->select('p.typePeriode')
        ->distinct(true)
        ->where('v.indicateur IN (:inds)')
        ->setParameter('inds', $selectedInds);

    if (!empty($selectedSousInds)) {
        $qbFreq->andWhere('v.sousIndicateur IN (:sinds)')
               ->setParameter('sinds', $selectedSousInds);
    }
    $resFreqs = $qbFreq->getQuery()->getScalarResult();
    $freqsDispos = array_column($resFreqs, 'typePeriode');

    // 3. Construction du message
    if ($bounds['minDate'] !== null) {
        $minDate = ($bounds['minDate'] instanceof \DateTime) ? $bounds['minDate'] : new \DateTime($bounds['minDate']);
        $maxDate = ($bounds['maxDate'] instanceof \DateTime) ? $bounds['maxDate'] : new \DateTime($bounds['maxDate']);
        $freqsString = strtoupper(implode(' ou ', $freqsDispos));

        $alerteFrequence = "⚠️ AUCUNE DONNÉE TROUVÉE \\n\\n";

        // Si l'utilisateur a choisi une fréquence qui n'existe pas pour cet indicateur
        if ($selectedFreq && !in_array($selectedFreq, $freqsDispos)) {
            $alerteFrequence .= "La fréquence '" . strtoupper($selectedFreq) . "' n'est pas disponible ici.\\n";
            $alerteFrequence .= "Essayez plutôt : " . $freqsString . ".\\n\\n";
        }

        $alerteFrequence .= "Les données réelles s'étendent du " . 
                            $minDate->format('d/m/Y') . " au " . $maxDate->format('d/m/Y') . ".";
        
        $alerteFrequence .= "\\n\\nVeuillez ajuster votre sélection.";
    } else {
        $alerteFrequence = "Désolé, aucune donnée n'existe en base pour cette sélection.";
    }
}       

        // 6. Préparation des données pour le graphique
        $chartLabels = [];
        $chartSeriesTemp = [];

        foreach ($valeurs as $val) {
            $periodeLabel = $val->getPeriode() ? $val->getPeriode()->getLibelle() : 'N/A';
            $chartLabels[] = $periodeLabel;
            
            $nomCourbe = $val->getSousIndicateur() ? $val->getSousIndicateur()->getLibelle() : $val->getIndicateur()->getLibelle();
            $chartSeriesTemp[$nomCourbe][$periodeLabel] = $val->getValeur();
        }

        $chartLabels = array_unique($chartLabels);
        sort($chartLabels);

        $chartSeries = [];
        foreach ($chartSeriesTemp as $nomCourbe => $donneesParPeriode) {
            $data = [];
            foreach ($chartLabels as $label) {
                $data[] = isset($donneesParPeriode[$label]) ? (float) $donneesParPeriode[$label] : 0;
            }
            $chartSeries[] = ['name' => $nomCourbe, 'data' => $data];
        }

        // --- CRÉATION DU TABLEAU CROISÉ (Type Excel) ---
$entetesSousIndicateurs = []; // Les colonnes (ex: Ciment, Fer, etc.)
$tableauCroise = [];

// On parcourt les valeurs (qui sont déjà triées par date grâce au Repository)
foreach ($valeurs as $val) {
    $periodeLabel = $val->getPeriode() ? $val->getPeriode()->getLibelle() : 'N/A';
    $nomCol = $val->getSousIndicateur() ? $val->getSousIndicateur()->getLibelle() : $val->getIndicateur()->getLibelle();

    // 1. On stocke le nom du sous-indicateur pour l'en-tête s'il n'y est pas
    if (!in_array($nomCol, $entetesSousIndicateurs)) {
        $entetesSousIndicateurs[] = $nomCol;
    }

    // 2. On utilise la Période comme clé de ligne
    if (!isset($tableauCroise[$periodeLabel])) {
        $tableauCroise[$periodeLabel] = [];
    }

    // 3. Ajouter la valeur dans la case correspondante [Ligne][Colonne]
        $tableauCroise[$periodeLabel][$nomCol] = $val->getValeur();
    
        }

// 7. Rendu de la vue (ajoute les deux nouvelles variables)
// ... (tout le début reste identique jusqu'à la fin de la boucle du tableau croisé)

// 7. Rendu de la vue (FUSIONNE TOUTES LES VARIABLES DANS UN SEUL RETURN)
    return $this->render('statistique/index.html.twig', [
    // Variables de structure et données
    'domaineActif'    => $domaine,
    'valeurs'         => $valeurs,
    'domaines'        => $domaines,
    'indicateurs'     => $indicateursCollection,
    'sousIndicateurs' => $sousIndicateursFiltres,
    'periodes'        => $periodeRepo->findBy([], ['dateDebut' => 'ASC']),
    
    // Variables de recherche (persistance du formulaire)
    'querySearch'     => $search,
    'queryInds'       => $selectedInds,
    'queryFreq'       => $selectedFreq,
    'querySousInds'   => $selectedSousInds,
    'queryDateDebut'  => $idDebut, // Utilise l'ID pour le select
    'queryDateFin'    => $idFin,   // Utilise l'ID pour le select
    
    // Graphique
    'chartLabels'     => json_encode($chartLabels),
    'chartSeries'     => json_encode($chartSeries),
    
    // Pop-up d'alerte
    'alerteFrequence' => $alerteFrequence,
    
    // Tableau Croisé (Les variables que tu avais ajoutées)
    'entetesSousIndicateurs' => $entetesSousIndicateurs,
    'tableauCroise'    => $tableauCroise,
]);
    }

    // -------------------------------------------------------------------------
    // --- MODIFICATIONS CI-DESSOUS (ROUTES API POUR LE JAVASCRIPT) ---
    // -------------------------------------------------------------------------

    // Route API pour les SOUS-INDICATEURS (Modifiée pour prendre en compte la fréquence via ValeurIndicateur)
    #[Route('/api/sous-indicateurs/{indicateurId}/{frequence}', name: 'api_get_sous_indicateurs', methods: ['GET'])]
    public function getSousIndicateurs(int $indicateurId, string $frequence, SousIndicateurRepository $repo): JsonResponse
    {
        // Tunnel : SousIndicateur -> ValeurIndicateur -> Periode
        $sousIndicateurs = $repo->createQueryBuilder('si')
            ->innerJoin('App\Entity\ValeurIndicateur', 'v', 'WITH', 'v.sousIndicateur = si')
            ->innerJoin('v.periode', 'p')
            ->where('si.indicateur = :indicateurId')
            ->andWhere('p.typePeriode = :frequence')
            ->setParameter('indicateurId', $indicateurId)
            ->setParameter('frequence', $frequence)
            ->distinct() // Évite les doublons
            ->getQuery()
            ->getResult();

        $data = [];
        foreach ($sousIndicateurs as $si) {
            $data[] = [
                'id' => $si->getId(),
                'libelle' => $si->getLibelle()
            ];
        }

        return new JsonResponse($data);
    }

    // Routes API pour les PÉRIODES ET LA PLAGE PERIODIQUE (Non modifiée, elle utilise déjà la bonne méthode du Repository)
    #[Route('/api/annees/{indicateurId}/{frequence}', name: 'api_get_annees' , defaults: ['frequence' => 'toutes'])]
        public function getAnnees(int $indicateurId, string $frequence, PeriodeRepository $repo): JsonResponse
        {
            return new JsonResponse($repo->findAnneesByIndicateur($indicateurId, $frequence));
        }

    
    /*#[Route('/api/periodes/{indicateurId}/{frequence}/{annee}', name: 'api_get_periodes_par_annee')]
        public function getPeriodes(int $indicateurId, string $frequence, int $annee, PeriodeRepository $repo): JsonResponse
        {
            $periodes = $repo->findPeriodesByAnnee($indicateurId, $frequence, $annee);
            
            $data = array_map(fn($p) => [
                'id' => $p->getId(),
                'libelle' => $p->getLibelle()
            ], $periodes);

            return new JsonResponse($data);
        }*/

        // StatistiqueController.php

    #[Route('/api/periodes/{indicateurId}/{frequence}', name: 'api_get_periodes')]
    public function getPeriodes(int $indicateurId, string $frequence, PeriodeRepository $repo): JsonResponse
    {
        // On récupère les périodes liées à cet indicateur pour cette fréquence
        $periodes = $repo->findUsedByIndicateurAndFrequence($indicateurId, $frequence);

        $data = [];
        foreach ($periodes as $p) {
            // Logique de "devinette" : 
            // 1. On utilise la date_reference si elle existe
            // 2. Sinon on extrait les 4 derniers chiffres du libellé (ex: "Janvier 2001")
            $annee = $p->getDateReference() 
                ? $p->getDateReference()->format('Y') 
                : substr(trim($p->getLibelle()), -4);

            $data[] = [
                'id' => $p->getId(),
                'libelle' => $p->getLibelle(),
                'annee' => $annee
            ];
        }

        return new JsonResponse($data);
    }

    #[Route('/api/periodes-range/{indicateurId}/{frequence}/{anneeDebut}/{anneeFin}', name: 'api_get_periodes_range')]
    public function getPeriodesRange(
        int $indicateurId, 
        string $frequence, 
        int $anneeDebut, 
        int $anneeFin, 
        PeriodeRepository $repo
    ): JsonResponse {
        $periodes = $repo->findPeriodesByAnneeRange($indicateurId, $frequence, $anneeDebut, $anneeFin);
        
        $data = array_map(fn($p) => [
            'id' => $p->getId(),
            'libelle' => $p->getLibelle()
        ], $periodes);

        return new JsonResponse($data);
}


    // Route API pour les INDICATEURS (Modifiée pour prendre en compte la fréquence via ValeurIndicateur)
    #[Route('/api/indicateurs/{domaineId}/{frequence}', name: 'api_get_indicateurs_par_frequence', methods: ['GET'])]
    public function getIndicateursParFrequence(int $domaineId, string $frequence, IndicateurRepository $repo): JsonResponse
    {
        // Tunnel : Indicateur -> ValeurIndicateur -> Periode
        // Note: Dans Indicateur.php, la propriété s'appelle domaineEconomique
        $indicateurs = $repo->createQueryBuilder('i')
            ->innerJoin('App\Entity\ValeurIndicateur', 'v', 'WITH', 'v.indicateur = i')
            ->innerJoin('v.periode', 'p')
            ->where('i.domaineEconomique = :domaineId')
            ->andWhere('p.typePeriode = :frequence')
            ->setParameter('domaineId', $domaineId)
            ->setParameter('frequence', $frequence)
            ->distinct() // Évite les doublons
            ->getQuery()
            ->getResult();

        $data = [];
        foreach ($indicateurs as $ind) {
            $data[] = [
                'id' => $ind->getId(),
                'libelle' => $ind->getLibelle()
            ];
        }

        return new JsonResponse($data);
    }

}
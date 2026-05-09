<?php

namespace App\Controller;

use App\Repository\DomaineEconomiqueRepository;
use App\Repository\IndicateurRepository;
use App\Repository\SousIndicateurRepository;
use App\Repository\ValeurIndicateurRepository;
use App\Repository\PeriodeRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;


class StatistiqueController extends AbstractController
{
    #[Route('/statistiques/{codeDomaine}', name: 'app_statistiques', defaults: ['codeDomaine' => 'EDU'])]
    public function index(
        string $codeDomaine,
        ValeurIndicateurRepository $repo,
        DomaineEconomiqueRepository $domaineRepo,
        PeriodeRepository $periodeRepo,
        IndicateurRepository $indRepo, // AJOUT : Nécessaire pour détecter s'il faut faire une Somme ou une Moyenne
        Request $request,
    ): Response {
        $page = $request->query->getInt('page', 1);
        $limit = 200;

        $domaine = $domaineRepo->findOneBy(['code' => $codeDomaine]);
        if (!$domaine) throw $this->createNotFoundException("Domaine inconnu.");

        $domaines = $domaineRepo->findAll();

        // Récupération des filtres
        $selectedInds     = $request->query->all('filtre_indicateur');
        $selectedFreq     = $request->query->get('frequence');
        $selectedSousInds = $request->query->all('filtre_sous_indicateur');
        $idDebut          = $request->query->get('periode_debut');
        $idFin            = $request->query->get('periode_fin');
        $anneeDebut       = $request->query->get('annee_debut');
        $anneeFin         = $request->query->get('annee_fin');
        $search           = $request->query->get('q');

        $notices = [];

        // Conversion des périodes en objets DateTime
        $dateDebutObj = $idDebut ? $periodeRepo->find($idDebut)?->getDateDebut() : null;
        $dateFinObj   = $idFin   ? $periodeRepo->find($idFin)?->getDateFin()   : null;

        if (!$dateDebutObj && $anneeDebut) {
            $dateDebutObj = new \DateTime($anneeDebut . '-01-01 00:00:00');
        }
        if (!$dateFinObj && $anneeFin) {
            $dateFinObj = new \DateTime($anneeFin . '-12-31 23:59:59');
        }

        // ------------------------------------------------------------
        // 1. RECHERCHE DIRECTE (données exactement à la fréquence demandée)
        // ------------------------------------------------------------
        $valeurs = $repo->findByFiltres(
            $domaine, 
            $search, 
            $selectedInds,
            $selectedFreq, // Note : Assurez-vous que le repository gère bien cette variable
            $selectedSousInds,
            $dateDebutObj, 
            $dateFinObj,
            $page, 
            $limit
        );

        $totalLignes = $repo->countByFiltres(
            $domaine, 
            $search, 
            $selectedInds,
            $selectedFreq,
            $selectedSousInds,
            $dateDebutObj, 
            $dateFinObj
        );
        $totalPages = ceil($totalLignes / $limit);

        // ------------------------------------------------------------
        // 2. SI AUCUN RÉSULTAT MAIS FRÉQUENCE SUPÉRIEURE -> AGRÉGATION
        // ------------------------------------------------------------
// ------------------------------------------------------------
        // 2. SI AUCUN RÉSULTAT MAIS FRÉQUENCE SUPÉRIEURE -> AGRÉGATION
        // ------------------------------------------------------------
        $frequencesAgregeables = ['Annuelle', 'Semestrielle', 'Trimestrielle'];

        // CORRECTION : Plus de strtoupper car la casse est uniformisée
        if (empty($valeurs) && in_array($selectedFreq, $frequencesAgregeables) && !empty($selectedInds)) {
            
            // Déterminer le type de calcul (SOMME ou MOYENNE)
            $typeCalcul = 'SUM'; 
            foreach ($selectedInds as $idInd) {
                $ind = $indRepo->find($idInd);
                if ($ind && preg_match('/taux|prix|pourcentage|indice|moyenne/i', $ind->getLibelle())) {
                    $typeCalcul = 'AVG'; 
                    break;
                }
            }

            // Sécurité SaaS : On détecte quelle fréquence source contient réellement des données
            $frequencesDisponibles = $repo->findAvailableFrequenciesForIndicateurs($selectedInds);
            
            // Détermination de la meilleure fréquence source à agréger
            $frequenceSource = null;
            $priorites = [
                'Annuelle' => ['Semestrielle', 'Trimestrielle', 'Mensuelle'],
                'Semestrielle' => ['Trimestrielle', 'Mensuelle'],
                'Trimestrielle' => ['Mensuelle']
            ];
            
            if (isset($priorites[$selectedFreq])) {
                foreach ($priorites[$selectedFreq] as $freq) {
                    if (in_array($freq, $frequencesDisponibles)) {
                        $frequenceSource = $freq;
                        break;
                    }
                }
            }

            // On ne lance l'agrégation que si on a trouvé des données sources compatibles
            if ($frequenceSource !== null) {
                $valeursAggregees = $repo->findAggregatedData(
                    $domaine,
                    $selectedInds,
                    $selectedFreq, 
                    $anneeDebut,
                    $anneeFin,
                    $selectedSousInds, 
                    $typeCalcul,
                    $frequenceSource // On passe la fréquence source identifiée
                );

                if (!empty($valeursAggregees)) {
                    $valeurs = $valeursAggregees;
                    
                    // Génération des notices d'information
                    foreach ($valeurs as &$v) {
                        if ($v['nb_present'] > 0) {
                            $notices[$v['periode_libelle']] = sprintf(
                                "Valeur calculée (%s) à partir des périodes %s : %s",
                                ($typeCalcul === 'SUM' ? 'Somme' : 'Moyenne'),
                                strtolower($frequenceSource) . 's',
                                $v['liste_periodes']
                            );
                        }
                    }
                    $totalPages = 1;
                } else {
                    $alerteFrequence = "Aucune donnée disponible pour effectuer l'agrégation.";
                }
            } else {
                $alerteFrequence = "Aucune donnée de granularité inférieure (Mensuelle/Trimestrielle) n'a été trouvée pour calculer la fréquence " . $selectedFreq . ".";
            }

            $isAggregated = true;
        }

        // ------------------------------------------------------------
        // 3. CONSTRUCTION DU TABLEAU CROISÉ ET DU GRAPHIQUE
        // ------------------------------------------------------------
        $chartLabels = [];
        $chartSeriesTemp = [];
        $entetesSousIndicateurs = [];
        $tableauCroise = [];

        foreach ($valeurs as $val) {
            $periodeLabel = $val['periode_libelle'] ?? 'N/A';
            $nomCol = $val['sous_ind_libelle'] ?? $val['ind_libelle'] ?? 'Valeur';
            
            // Arrondi propre pour l'affichage (surtout important en cas de Moyenne / AVG)
            $vNum = round((float)($val['valeur'] ?? 0), 2);

            if (!isset($tableauCroise[$periodeLabel])) {
                $tableauCroise[$periodeLabel] = [];
                $chartLabels[] = $periodeLabel; // On garde l'ordre chronologique
            }
            $tableauCroise[$periodeLabel][$nomCol] = $vNum;

            if (!in_array($nomCol, $entetesSousIndicateurs)) {
                $entetesSousIndicateurs[] = $nomCol;
            }

            $chartSeriesTemp[$nomCol][$periodeLabel] = $vNum;
        }

        $chartSeries = [];
        foreach ($chartSeriesTemp as $nom => $points) {
            $data = [];
            foreach ($chartLabels as $label) {
                $data[] = $points[$label] ?? 0;
            }
            $chartSeries[] = ['name' => $nom, 'data' => $data];
        }

        // Message d'alerte si aucune donnée du tout
        if (empty($valeurs) && !isset($alerteFrequence)) {
            $alerteFrequence = "Aucune donnée trouvée pour cette fréquence et ces filtres.";
        }

        return $this->render('statistique/index.html.twig', [
            'domaineActif'    => $domaine,
            'valeurs'         => $valeurs,
            'domaines'        => $domaines,
            'queryInds'       => $selectedInds,
            'queryFreq'       => $selectedFreq,
            'querySousInds'   => $selectedSousInds,
            'queryDateDebut'  => $idDebut,
            'queryDateFin'    => $idFin,
            'chartLabels'     => json_encode($chartLabels),
            'chartSeries'     => json_encode($chartSeries),
            'alerteFrequence' => $alerteFrequence ?? null,
            'entetesSousIndicateurs' => $entetesSousIndicateurs,
            'tableauCroise'   => $tableauCroise,
            'notices'         => $notices,
            'currentPage'     => $page,
            'limit'           => $limit,
            'totalPages'      => $totalPages,
        ]);
    }

    // --- ROUTES API  ---

    #[Route('/api/indicateurs/{domaineId}/{frequence}', name: 'api_get_indicateurs_par_frequence')]
    public function getIndicateursParFrequence(int $domaineId, string $frequence, IndicateurRepository $repo): JsonResponse
    {
        // Liste des fréquences pour lesquelles on autorise l'affichage même sans données brutes
        $frequencesCalculables = ['Annuelle', 'Semestrielle', 'Trimestrielle'];

        $qb = $repo->createQueryBuilder('i')
            ->select('DISTINCT i.id', 'i.libelle')
            ->where('i.domaineEconomique = :domaineId')
            ->setParameter('domaineId', $domaineId);

        // Si la fréquence n'est pas "calculable" (ex: Mensuelle), on garde votre logique stricte (innerJoin)
        if (!in_array($frequence, $frequencesCalculables)) {
            $qb->innerJoin('App\Entity\ValeurIndicateur', 'v', 'WITH', 'v.indicateur = i')
            ->innerJoin('v.periode', 'p')
            ->andWhere('p.typePeriode = :frequence')
            ->setParameter('frequence', $frequence);
        }

        return new JsonResponse($qb->getQuery()->getArrayResult());
    }

    #[Route('/api/sous-indicateurs/{indicateurId}/{frequence}', name: 'api_get_sous_indicateurs')]
    public function getSousIndicateurs(int $indicateurId, string $frequence, SousIndicateurRepository $repo): JsonResponse
    {
        $data = $repo->createQueryBuilder('si')
            ->select('DISTINCT si.id', 'si.libelle')
            ->innerJoin('App\Entity\ValeurIndicateur', 'v', 'WITH', 'v.sousIndicateur = si')
            ->innerJoin('v.periode', 'p')
            ->where('si.indicateur = :id')
            ->andWhere('p.typePeriode = :f')
            ->setParameter('id', $indicateurId)
            ->setParameter('f', $frequence)
            ->getQuery()->getArrayResult();

        return new JsonResponse($data);
    }

    #[Route('/api/periodes/{indicateurId}/{frequence}', name: 'api_get_periodes')]
    public function getPeriodes(int $indicateurId, string $frequence, PeriodeRepository $repo, Request $request): JsonResponse
    {
        $anneeDebut = $request->query->getInt('annee_debut', 0);
        $anneeFin = $request->query->getInt('annee_fin', 0);

        $frequencesCalculables = ['Annuelle', 'Semestrielle', 'Trimestrielle'];
    
        // Si on demande une agrégation, on cherche n'importe quelle période existante 
        // pour cet indicateur afin d'en extraire les années disponibles.
        $frequenceDeRecherche = in_array($frequence, $frequencesCalculables) ? null : $frequence;

        $periodes = $repo->findUsedByIndicateurAndFrequence(
            $indicateurId, 
            $frequenceDeRecherche, // Si null, le repo doit renvoyer toutes les fréquences
            $anneeDebut > 0 ? $anneeDebut : null, 
            $anneeFin > 0 ? $anneeFin : null
        );

        // --- TRANSFORMATION POUR SÉCURISER L'ANNÉE ---
        $dataClean = [];
        foreach ($periodes as $p) {
            $annee = $p['annee'];
            
            if ($annee === null && isset($p['dateDebut'])) {
                if ($p['dateDebut'] instanceof \DateTimeInterface) {
                    $annee = $p['dateDebut']->format('Y');
                } 
                elseif (is_array($p['dateDebut']) && isset($p['dateDebut']['date'])) {
                    $annee = substr($p['dateDebut']['date'], 0, 4);
                }
            }

            $dataClean[] = [
                'id' => $p['id'],
                'libelle' => $p['libelle'],
                'annee' => $annee
            ];
        }

        return new JsonResponse($dataClean);
    }
}
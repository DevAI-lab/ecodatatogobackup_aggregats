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
        Request $request,
    ): Response {
            // 1. On récupère le numéro de page (1 par défaut)
        $page = $request->query->getInt('page', 1);
        $limit = 200; // Nombre de lignes par page

        $domaine = $domaineRepo->findOneBy(['code' => $codeDomaine]);
        if (!$domaine) throw $this->createNotFoundException("Domaine inconnu.");

        $domaines = $domaineRepo->findAll();
        $selectedInds = $request->query->all('filtre_indicateur');
        $selectedFreq = $request->query->get('frequence');
        $selectedSousInds = $request->query->all('filtre_sous_indicateur');
        $idDebut = $request->query->get('periode_debut');
        $idFin = $request->query->get('periode_fin');
        $search = $request->query->get('q');
        $anneeDebut = $request->query->get('annee_debut');
        $anneeFin = $request->query->get('annee_fin');

        // On récupère les dates de plage (rapide car ID unique)
        $dateDebutObj = $idDebut ? $periodeRepo->find($idDebut)?->getDateDebut() : null;
        $dateFinObj = $idFin ? $periodeRepo->find($idFin)?->getDateFin() : null;

        // 3. CORRECTIF : Si on n'a pas de période précise mais qu'on a une année
        if (!$dateDebutObj && $anneeDebut) {
            $dateDebutObj = new \DateTime($anneeDebut . '-01-01 00:00:00');
        }
        if (!$dateFinObj && $anneeFin) {
            // On prend le 31 décembre de l'année de fin
            $dateFinObj = new \DateTime($anneeFin . '-12-31 23:59:59');
        }

        // 1. APPEL DU REPOSITORY (Utilise la version getArrayResult de l'étape précédente)
        $valeurs = $repo->findByFiltres(
            $domaine, 
            $search, 
            $selectedInds, 
            $selectedFreq, 
            $selectedSousInds,
            $dateDebutObj,
            $dateFinObj,
            $page,   // TRANSMISSION
            $limit   // TRANSMISSION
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
            // Il faut aussi calculer le nombre total de pages pour l'affichage
        // 2. LOGIQUE D'ALERTE OPTIMISÉE (Seulement si vide)
        $alerteFrequence = null;
        if (empty($valeurs) && !empty($selectedInds)) {
            // Ici, on pourrait optimiser mais restons sur l'essentiel pour la vitesse de la page
            $alerteFrequence = "Aucune donnée trouvée pour cette période ou cette fréquence.";
        }

        // 3. PRÉPARATION CHART & TABLEAU (ALGORITHME PIVOT O(n))
        $chartLabels = [];
        $chartSeriesTemp = [];
        $entetesSousIndicateurs = [];
        $tableauCroise = [];

        foreach ($valeurs as $val) {
            // On accède via les clés du tableau (défines dans le Repository select AS ...)
            $periodeLabel = $val['periode_libelle'] ?? 'N/A';
            $nomCol = $val['sous_ind_libelle'] ?? $val['ind_libelle'];
            $vNum = (float)$val['valeur'];

            // Construction du tableau croisé
            if (!isset($tableauCroise[$periodeLabel])) {
                $tableauCroise[$periodeLabel] = [];
                $chartLabels[] = $periodeLabel; // On garde l'ordre chronologique
            }
            $tableauCroise[$periodeLabel][$nomCol] = $vNum;

            // Collecte des colonnes uniques
            if (!isset($entetesSousIndicateurs[$nomCol])) {
                $entetesSousIndicateurs[$nomCol] = true;
            }

            // Préparation graphique
            $chartSeriesTemp[$nomCol][$periodeLabel] = $vNum;
        }
        
        $entetesSousIndicateurs = array_keys($entetesSousIndicateurs);

        // 4. FINALISATION DES SÉRIES (Remplissage des trous par des 0)
        $chartSeries = [];
        foreach ($chartSeriesTemp as $nom => $points) {
            $data = [];
            foreach ($chartLabels as $label) {
                $data[] = $points[$label] ?? 0;
            }
            $chartSeries[] = ['name' => $nom, 'data' => $data];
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
            'alerteFrequence' => $alerteFrequence,
            'entetesSousIndicateurs' => $entetesSousIndicateurs,
            'tableauCroise'   => $tableauCroise,
                // ... vos variables habituelles ...
            'currentPage' => $page,
            'limit' => $limit,
            'valeurs' => $valeurs,
            'totalPages' => $totalPages,
        ]);
    }

    // --- ROUTES API  ---

    #[Route('/api/indicateurs/{domaineId}/{frequence}', name: 'api_get_indicateurs_par_frequence')]
    public function getIndicateursParFrequence(int $domaineId, string $frequence, IndicateurRepository $repo): JsonResponse
    {
        $data = $repo->createQueryBuilder('i')
            ->select('DISTINCT i.id', 'i.libelle')
            ->innerJoin('App\Entity\ValeurIndicateur', 'v', 'WITH', 'v.indicateur = i')
            ->innerJoin('v.periode', 'p')
            ->where('i.domaineEconomique = :domaineId')
            ->andWhere('p.typePeriode = :frequence')
            ->setParameter('domaineId', $domaineId)
            ->setParameter('frequence', $frequence)
            ->getQuery()->getArrayResult();

        return new JsonResponse($data);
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

        $periodes = $repo->findUsedByIndicateurAndFrequence(
            $indicateurId, 
            $frequence, 
            $anneeDebut > 0 ? $anneeDebut : null, 
            $anneeFin > 0 ? $anneeFin : null
        );

        // --- TRANSFORMATION POUR SÉCURISER L'ANNÉE ---
        $dataClean = [];
        foreach ($periodes as $p) {
            $annee = $p['annee'];
            
            // Si l'année est null, on l'extrait de dateDebut (qui est un objet DateTime)
            if ($annee === null && isset($p['dateDebut'])) {
                // Si dateDebut est déjà un objet DateTime
                if ($p['dateDebut'] instanceof \DateTimeInterface) {
                    $annee = $p['dateDebut']->format('Y');
                } 
                // Si c'est déjà converti en tableau par getArrayResult
                elseif (is_array($p['dateDebut']) && isset($p['dateDebut']['date'])) {
                    $annee = substr($p['dateDebut']['date'], 0, 4);
                }
            }

            $dataClean[] = [
                'id' => $p['id'],
                'libelle' => $p['libelle'],
                'annee' => $annee // Ici, on envoie l'année corrigée !
            ];
        }

        return new JsonResponse($dataClean);
    }
}
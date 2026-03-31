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
        // 1. Récupérer le domaine et les paramètres de filtrage
        $domaine = $domaineRepo->findOneBy(['code' => $codeDomaine]);
        if (!$domaine) {
            throw $this->createNotFoundException("Le domaine '$codeDomaine' n'existe pas.");
        }

        $domaines = $domaineRepo->findAll();
        $selectedInds = $request->query->all('filtre_indicateur');
        $selectedFreq = $request->query->get('frequence');
        $selectedSousInds = $request->query->all('filtre_sous_indicateur');
        $idDebut = $request->query->get('periode_debut');
        $idFin = $request->query->get('periode_fin');
        $search = $request->query->get('q');

        // 2. Conversion des IDs de période en Objets Date pour le Repository
        $dateDebutObj = null;
        $dateFinObj = null;

        if ($idDebut) {
            $pDebut = $periodeRepo->find($idDebut);
            if ($pDebut) $dateDebutObj = $pDebut->getDateDebut();
        }
        if ($idFin) {
            $pFin = $periodeRepo->find($idFin);
            if ($pFin) $dateFinObj = $pFin->getDateFin();
        }

        // 3. Récupération des données filtrées
        $valeurs = $repo->findByFiltres(
            $domaine, 
            $search, 
            $selectedInds, 
            $selectedFreq, 
            $selectedSousInds,
            $dateDebutObj,
            $dateFinObj
        );

        // 4. Logique de la Pop-up (Alerte si vide)
        $alerteFrequence = null;
        if (empty($valeurs) && !empty($selectedInds)) {
            $qbBounds = $repo->createQueryBuilder('v')
                ->join('v.periode', 'p')
                ->select('MIN(p.dateDebut) as minDate', 'MAX(p.dateFin) as maxDate')
                ->where('v.indicateur IN (:inds)')
                ->setParameter('inds', $selectedInds);

            if (!empty($selectedSousInds)) {
                $qbBounds->andWhere('v.sousIndicateur IN (:sinds)')->setParameter('sinds', $selectedSousInds);
            }
            $bounds = $qbBounds->getQuery()->getOneOrNullResult();

            if ($bounds && $bounds['minDate'] !== null) {
                // Récupérer les fréquences dispo
                $resFreqs = $repo->createQueryBuilder('v')
                    ->join('v.periode', 'p')
                    ->select('p.typePeriode')
                    ->distinct()
                    ->where('v.indicateur IN (:inds)')
                    ->setParameter('inds', $selectedInds)
                    ->getQuery()->getScalarResult();
                
                $freqsDispos = array_column($resFreqs, 'typePeriode');
                $minDate = new \DateTime($bounds['minDate']);
                $maxDate = new \DateTime($bounds['maxDate']);
                
                $alerteFrequence = "⚠️ AUCUNE DONNÉE TROUVÉE \\n\\n";
                if ($selectedFreq && !in_array($selectedFreq, $freqsDispos)) {
                    $alerteFrequence .= "La fréquence '" . strtoupper($selectedFreq) . "' n'est pas disponible.\\n";
                    $alerteFrequence .= "Disponibles : " . strtoupper(implode(', ', $freqsDispos)) . ".\\n\\n";
                }
                $alerteFrequence .= "Plage réelle : du " . $minDate->format('d/m/Y') . " au " . $maxDate->format('d/m/Y') . ".";
            } else {
                $alerteFrequence = "Désolé, aucune donnée n'existe en base pour cette sélection.";
            }
        }

        // 5. Préparation Chart & Tableau Croisé
        $chartLabels = [];
        $chartSeriesTemp = [];
        $entetesSousIndicateurs = [];
        $tableauCroise = [];

        foreach ($valeurs as $val) {
            $periodeLabel = $val->getPeriode() ? $val->getPeriode()->getLibelle() : 'N/A';
            $nomCol = $val->getSousIndicateur() ? $val->getSousIndicateur()->getLibelle() : $val->getIndicateur()->getLibelle();

            // Pour le graphique
            if (!in_array($periodeLabel, $chartLabels)) $chartLabels[] = $periodeLabel;
            $chartSeriesTemp[$nomCol][$periodeLabel] = $val->getValeur();

            // Pour le tableau
            if (!in_array($nomCol, $entetesSousIndicateurs)) $entetesSousIndicateurs[] = $nomCol;
            $tableauCroise[$periodeLabel][$nomCol] = $val->getValeur();
        }
        
        // Finalisation des séries Chart (pour avoir des 0 si donnée manquante)
        $chartSeries = [];
        foreach ($chartSeriesTemp as $nom => $periodes) {
            $data = [];
            foreach ($chartLabels as $label) {
                $data[] = $periodes[$label] ?? 0;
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
        ]);
    }

    // --- ROUTES API ---

    #[Route('/api/indicateurs/{domaineId}/{frequence}', name: 'api_get_indicateurs_par_frequence')]
    public function getIndicateursParFrequence(int $domaineId, string $frequence, IndicateurRepository $repo): JsonResponse
    {
        $indicateurs = $repo->createQueryBuilder('i')
            ->innerJoin('App\Entity\ValeurIndicateur', 'v', 'WITH', 'v.indicateur = i')
            ->innerJoin('v.periode', 'p')
            ->where('i.domaineEconomique = :domaineId')
            ->andWhere('p.typePeriode = :frequence')
            ->setParameter('domaineId', $domaineId)
            ->setParameter('frequence', $frequence)
            ->distinct()->getQuery()->getResult();

        return new JsonResponse(array_map(fn($i) => ['id' => $i->getId(), 'libelle' => $i->getLibelle()], $indicateurs));
    }

    #[Route('/api/sous-indicateurs/{indicateurId}/{frequence}', name: 'api_get_sous_indicateurs')]
    public function getSousIndicateurs(int $indicateurId, string $frequence, SousIndicateurRepository $repo): JsonResponse
    {
        $sousInds = $repo->createQueryBuilder('si')
            ->innerJoin('App\Entity\ValeurIndicateur', 'v', 'WITH', 'v.sousIndicateur = si')
            ->innerJoin('v.periode', 'p')
            ->where('si.indicateur = :id')
            ->andWhere('p.typePeriode = :f')
            ->setParameter('id', $indicateurId)
            ->setParameter('f', $frequence)
            ->distinct()->getQuery()->getResult();

        return new JsonResponse(array_map(fn($s) => ['id' => $s->getId(), 'libelle' => $s->getLibelle()], $sousInds));
    }

    #[Route('/api/periodes/{indicateurId}/{frequence}', name: 'api_get_periodes')]
    public function getPeriodes(int $indicateurId, string $frequence, PeriodeRepository $repo): JsonResponse
    {
        $periodes = $repo->findUsedByIndicateurAndFrequence($indicateurId, $frequence);
        $data = [];
        foreach ($periodes as $p) {
            $annee = $p->getDateReference() ? $p->getDateReference()->format('Y') : substr(trim($p->getLibelle()), -4);
            $data[] = ['id' => $p->getId(), 'libelle' => $p->getLibelle(), 'annee' => $annee];
        }
        return new JsonResponse($data);
    }
}
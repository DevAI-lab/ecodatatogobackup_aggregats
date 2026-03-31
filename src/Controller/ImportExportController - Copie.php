<?php

namespace App\Controller;

use App\Entity\DomaineEconomique;
use App\Entity\Indicateur;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use App\Service\SmartImportService;
use App\Repository\DomaineEconomiqueRepository;
use App\Repository\IndicateurRepository;
use App\Repository\PeriodeRepository;
use App\Repository\ValeurIndicateurRepository;
use Doctrine\ORM\EntityManagerInterface;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;

class ImportExportController extends AbstractController
{
    private $importService;
    private $em;

    // On injecte le service d'importation et l'EntityManager dès le départ
    public function __construct(SmartImportService $importService, EntityManagerInterface $em)
    {
        $this->importService = $importService;
        $this->em = $em;
    }

    /**
     * Affiche la page principale d'importation
     */
    #[Route('/importation', name: 'app_import_index')]
    public function index(DomaineEconomiqueRepository $domaineRepo): Response
    {
        return $this->render('import/import_index.html.twig', [
            'domaines' => $domaineRepo->findAll(),
        ]);
    }

        /**
     * API : Charge les indicateurs ET leur fréquence dominante
     */
    #[Route('/api/indicateurs/{id}', name: 'api_indicateurs_by_domaine', methods: ['GET'])]
    public function getIndicateursByDomaine(
        DomaineEconomique $domaine, 
        IndicateurRepository $repo,
        ValeurIndicateurRepository $valeurRepo
    ): JsonResponse {
        $indicateurs = $repo->findBy(['domaineEconomique' => $domaine]);
        
        $data = array_map(function($ind) use ($valeurRepo) {
            // On cherche la fréquence la plus utilisée pour cet indicateur
            $uneValeur = $valeurRepo->findOneBy(['indicateur' => $ind]);
            $frequence = $uneValeur?->getPeriode()?->getTypePeriode() ?? 'Annuelle';

            return [
                'id' => $ind->getId(),
                'libelle' => $ind->getLibelle(),
                'frequence' => $frequence // On renvoie la fréquence !
            ];
        }, $indicateurs);

        return new JsonResponse($data);
    }

/**
 * Génération du Template (on ajoute le paramètre 'frequence' dans la requête)
 */
#[Route('/export/template/{id}', name: 'app_export_template')]
public function generateTemplate(
    Request $request, 
    Indicateur $indicateur, 
    ValeurIndicateurRepository $valeurRepo,
    PeriodeRepository $periodeRepo
): StreamedResponse {
    
    // 1. Récupération et typage des paramètres
    $anneeDebut = (int)$request->query->get('debut', date('Y'));
    $anneeFin = (int)$request->query->get('fin', date('Y'));
    $frequence = $request->query->get('frequence'); 

    // Si la fréquence n'est pas fournie, on tente de la détecter
    if (!$frequence) {
        $uneValeur = $valeurRepo->findOneBy(['indicateur' => $indicateur]);
        $frequence = $uneValeur?->getPeriode()?->getTypePeriode() ?? 'Annuelle';
    }

    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Template Importation');

    // 2. Récupération du contexte
    $domaine = $indicateur->getDomaineEconomique();
    $sousIndicateurs = $indicateur->getSousIndicateur(); // Utilisation du pluriel conventionnel
    $uneValeur = $valeurRepo->findOneBy(['indicateur' => $indicateur]);
    $uniteLibelle = $uneValeur?->getUnite()?->getLibelle() ?? 'Valeur';

    // --- EN-TÊTE (Métadonnées) ---
    $sheet->setCellValue('A1', 'DOMAINE')->getStyle('A1')->getFont()->setBold(true);
    $sheet->setCellValue('B1', $domaine?->getLibelle());
    $sheet->setCellValue('A2', 'INDICATEUR')->getStyle('A2')->getFont()->setBold(true);
    $sheet->setCellValue('B2', $indicateur->getLibelle());
    $sheet->setCellValue('A3', 'FREQUENCE')->getStyle('A3')->getFont()->setBold(true);
    $sheet->setCellValue('B3', $frequence);
    $sheet->setCellValue('A4', 'UNITE')->getStyle('A4')->getFont()->setBold(true);
    $sheet->setCellValue('B4', $uniteLibelle);

    // --- LIGNE DE TITRES (Ligne 7) ---
    $sheet->setCellValue('A7', 'PERIODE')->getStyle('A7')->getFont()->setBold(true);
    $col = 'B';
    foreach ($sousIndicateurs as $si) {
        $sheet->setCellValue($col . '7', strtoupper($si->getLibelle()));
        $sheet->getStyle($col . '7')->getFont()->setBold(true);
        // ID caché pour le SmartImportService
        $sheet->getComment($col . '7')->getText()->createTextRun('SI_ID:' . $si->getId());
        $col++;
    }

    // --- 3. GÉNÉRATION VIRTUELLE DES LIBELLÉS DE PÉRIODE ---
    $listeLibelles = [];
    for ($annee = $anneeDebut; $annee <= $anneeFin; $annee++) {
        if ($frequence === 'Annuelle') {
            $listeLibelles[] = (string)$annee;
        } 
        elseif ($frequence === 'Trimestrielle') {
            for ($i = 1; $i <= 4; $i++) {
                $listeLibelles[] = "T$i $annee"; // Format : T1 2023
            }
        } 
        elseif ($frequence === 'Mensuelle') {
            $mois = ['Janv', 'Fév', 'Mars', 'Avr', 'Mai', 'Juin', 'Juil', 'Août', 'Sept', 'Oct', 'Nov', 'Déc'];
            foreach ($mois as $m) {
                // Format : Janv-23 (on prend les 2 derniers chiffres de l'année)
                $listeLibelles[] = $m . "-" . substr((string)$annee, -2);
            }
        }
    }

    // --- 4. REMPLISSAGE DES LIGNES (Ligne 8+) ---
    $currentRow = 8;
    foreach ($listeLibelles as $libelle) {
        $sheet->setCellValue('A' . $currentRow, $libelle);
        
        // On vérifie si cette période existe déjà en base pour pré-remplir les données
        $periodeExistante = $periodeRepo->findOneBy(['libelle' => $libelle, 'typePeriode' => $frequence]);
        
        $colData = 'B';
        foreach ($sousIndicateurs as $si) {
            if ($periodeExistante) {
                $valeurObj = $valeurRepo->findOneBy([
                    'sousIndicateur' => $si, 
                    'periode' => $periodeExistante
                ]);
                if ($valeurObj) {
                    $sheet->setCellValue($colData . $currentRow, $valeurObj->getValeur());
                }
            }
            $colData++;
        }
        $currentRow++;
    }

    // --- STYLE FINAL ---
    $lastCol = $sheet->getHighestColumn();
    $totalRows = $currentRow - 1;
    if ($totalRows >= 7) {
        $sheet->getStyle("A7:{$lastCol}{$totalRows}")
            ->getBorders()
            ->getAllBorders()
            ->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN);
    }
    
        // Récupérer l'index numérique de la dernière colonne (ex: 'AA' devient 27)
    $lastColIndex = Coordinate::columnIndexFromString($lastCol);

    // On boucle de 1 jusqu'à l'index final
    for ($i = 1; $i <= $lastColIndex; $i++) {
        // On reconvertit l'index en lettre (1 -> 'A', 27 -> 'AA', etc.)
        $columnID = Coordinate::stringFromColumnIndex($i);
        $sheet->getColumnDimension($columnID)->setAutoSize(true);
    }

    // --- SORTIE ---
    $writer = new Xlsx($spreadsheet);
    $fileName = 'Template_' . str_replace(' ', '_', $indicateur->getLibelle()) . '.xlsx';

    return new StreamedResponse(function () use ($writer) {
        $writer->save('php://output');
    }, 200, [
        'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'Content-Disposition' => 'attachment;filename="' . $fileName . '"',
        'Cache-Control' => 'max-age=0',
    ]);
}
    /**
     * ANALYSE : Lit le fichier et renvoie les changements détectés (Mode Simulation)
     */
    #[Route('/import/analyze', name: 'app_import_analyze', methods: ['POST'])]
    public function analyze(Request $request, IndicateurRepository $indRepo): JsonResponse
    {
        $file = $request->files->get('file');
        $indicateurId = $request->request->get('indicateurId');

        if (!$file || !$indicateurId) {
            return new JsonResponse(['error' => 'Fichier ou indicateur manquant'], 400);
        }

        $indicateur = $indRepo->find($indicateurId);
        
        try {
            // On appelle le service avec dryRun = true (Simulation)
            $rapport = $this->importService->importerFichier(
                $file->getPathname(), 
                $indicateur->getDomaineEconomique(), 
                true 
            );

            return new JsonResponse($rapport);
        } catch (\Exception $e) {
            return new JsonResponse(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * CONFIRMATION : Enregistre réellement les données en base
     */
       #[Route('/import/confirm', name: 'app_import_confirm', methods: ['POST'])]
    public function confirm(
    Request $request, 
    IndicateurRepository $indRepo,
    SmartImportService $importService
    ): JsonResponse {

    $file = $request->files->get('file');
    $indicateurId = $request->request->get('indicateurId');

    if (!$file || !$indicateurId) {
        return new JsonResponse(['status' => 'error', 'message' => 'Données manquantes.'], 400);
    }

    $indicateur = $indRepo->find($indicateurId);
    if (!$indicateur) {
        return new JsonResponse(['status' => 'error', 'message' => 'Indicateur introuvable.'], 404);
    }

    try {
        // APPEL RÉEL : dryRun = false
        $rapport = $importService->importerFichier(
            $file->getPathname(), 
            $indicateur->getDomaineEconomique(), 
            false 
        );

        return new JsonResponse([
            'status' => 'success', 
            'message' => $rapport['succes'] . ' données ont été enregistrées avec succès.'
        ]);

    } catch (\Exception $e) {
        return new JsonResponse([
            'status' => 'error', 
            'message' => 'Erreur lors de l\'enregistrement : ' . $e->getMessage()
        ], 500);
    }

}


}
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
use PhpOffice\PhpSpreadsheet\Style\Protection; // Import ajouté pour la protection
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

    public function __construct(SmartImportService $importService, EntityManagerInterface $em)
    {
        $this->importService = $importService;
        $this->em = $em;
    }

    #[Route('/importation', name: 'app_import_index')]
    public function index(DomaineEconomiqueRepository $domaineRepo): Response
    {
        return $this->render('import/import_index.html.twig', [
            'domaines' => $domaineRepo->findAll(),
        ]);
    }

    #[Route('/api/indicateurs/{id}', name: 'api_indicateurs_by_domaine', methods: ['GET'])]
    public function getIndicateursByDomaine(
        DomaineEconomique $domaine, 
        IndicateurRepository $repo,
        ValeurIndicateurRepository $valeurRepo
    ): JsonResponse {
        $indicateurs = $repo->findBy(['domaineEconomique' => $domaine]);
        
        $data = array_map(function($ind) use ($valeurRepo) {
            $uneValeur = $valeurRepo->findOneBy(['indicateur' => $ind]);
            $frequence = $uneValeur?->getPeriode()?->getTypePeriode() ?? 'Annuelle';

            return [
                'id' => $ind->getId(),
                'libelle' => $ind->getLibelle(),
                'frequence' => $frequence 
            ];
        }, $indicateurs);

        return new JsonResponse($data);
    }

    #[Route('/export/template/{id}', name: 'app_export_template')]
    public function generateTemplate(
        Request $request, 
        Indicateur $indicateur, 
        ValeurIndicateurRepository $valeurRepo,
        PeriodeRepository $periodeRepo
    ): StreamedResponse {
        
        // 1. Récupération des paramètres (Y compris la plage précise envoyée par le JS)
        $anneeDebut = (int)$request->query->get('debut', date('Y'));
        $anneeFin = (int)$request->query->get('fin', date('Y'));
        $frequence = $request->query->get('frequence'); 
        $periodeDebutPrecise = $request->query->get('periode_debut'); // Ex: "Mars-21"
        $periodeFinPrecise = $request->query->get('periode_fin');     // Ex: "Août-23"

        if (!$frequence) {
            $uneValeur = $valeurRepo->findOneBy(['indicateur' => $indicateur]);
            $frequence = $uneValeur?->getPeriode()?->getTypePeriode() ?? 'Annuelle';
        }

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Template Importation');

        // --- PROTECTION DE LA FEUILLE (Verrouillage global activé) ---
        $sheet->getProtection()->setPassword('MemoWorldSecretKey');
        $sheet->getProtection()->setSheet(true);

        // 2. Récupération du contexte
        $domaine = $indicateur->getDomaineEconomique();
        $sousIndicateurs = $indicateur->getSousIndicateur(); 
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
            $sheet->getComment($col . '7')->getText()->createTextRun('SI_ID:' . $si->getId());
            $col++;
        }

        // --- 3. GÉNÉRATION VIRTUELLE DES LIBELLÉS DE PÉRIODE ---
        $listeGlobale = [];
        for ($annee = $anneeDebut; $annee <= $anneeFin; $annee++) {
            if ($frequence === 'Annuelle') {
                $listeGlobale[] = (string)$annee;
            } 
            elseif ($frequence === 'Trimestrielle') {
                for ($i = 1; $i <= 4; $i++) {
                    $listeGlobale[] = "T$i $annee"; 
                }
            } 
            elseif ($frequence === 'Mensuelle') {
                $mois = ['Janv', 'Fév', 'Mars', 'Avr', 'Mai', 'Juin', 'Juil', 'Août', 'Sept', 'Oct', 'Nov', 'Déc'];
                foreach ($mois as $m) {
                    $listeGlobale[] = $m . "-" . substr((string)$annee, -2);
                }
            }
        }

        // --- MODIFICATION : FILTRAGE DE LA PLAGE PRÉCISE ---
        $listeLibellesFinaux = [];
        if ($frequence !== 'Annuelle' && $periodeDebutPrecise && $periodeFinPrecise) {
            $startReached = false;
            foreach ($listeGlobale as $lib) {
                if ($lib === $periodeDebutPrecise) $startReached = true;
                
                if ($startReached) {
                    $listeLibellesFinaux[] = $lib;
                }
                
                if ($lib === $periodeFinPrecise) break; // On arrête dès qu'on a atteint la fin
            }
        } else {
            // S'il n'y a pas de sélection précise (ex: Annuel), on prend tout
            $listeLibellesFinaux = $listeGlobale;
        }

        // --- 4. REMPLISSAGE DES LIGNES (Ligne 8+) ---
        $currentRow = 8;
        foreach ($listeLibellesFinaux as $libelle) {
            $sheet->setCellValue('A' . $currentRow, $libelle);
            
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

        // --- STYLE ET DÉVERROUILLAGE FINAL ---
        $lastCol = $sheet->getHighestColumn();
        $totalRows = $currentRow - 1;
        
        if ($totalRows >= 7) {
            // Ajout des bordures
            $sheet->getStyle("A7:{$lastCol}{$totalRows}")
                ->getBorders()
                ->getAllBorders()
                ->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN);
                
            // DÉVERROUILLAGE DES CELLULES DE DONNÉES UNIQUEMENT (De B8 jusqu'à la fin)
            if ($totalRows >= 8) {
                $sheet->getStyle("B8:{$lastCol}{$totalRows}")
                    ->getProtection()
                    ->setLocked(Protection::PROTECTION_UNPROTECTED);
            }
        }
        
        // Ajustement automatique de la largeur des colonnes
        $lastColIndex = Coordinate::columnIndexFromString($lastCol);
        for ($i = 1; $i <= $lastColIndex; $i++) {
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
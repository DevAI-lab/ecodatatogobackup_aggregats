<?php

namespace App\Controller;

use App\Entity\DomaineEconomique;
use App\Entity\Indicateur;
use App\Entity\ImportLog; // CORRECTIF : Import indispensable
use App\Service\SmartImportService;
use App\Repository\DomaineEconomiqueRepository;
use App\Repository\IndicateurRepository;
use App\Repository\PeriodeRepository;
use App\Repository\ValeurIndicateurRepository;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Protection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Contrôleur gérant les flux de données de Mémo World.
 * Sécurisé par rôles et par périmètre économique (Voters).
 */
class ImportExportController extends AbstractController
{
    private $importService;
    private $em;

    public function __construct(SmartImportService $importService, EntityManagerInterface $em)
    {
        $this->importService = $importService;
        $this->em = $em;
    }

    /**
     * Page principale : Filtre les domaines selon les droits de l'utilisateur connecté.
     */
    #[Route('/importation', name: 'app_import_index')]
    #[IsGranted('ROLE_USER')]
    public function index(DomaineEconomiqueRepository $domaineRepo): Response
    {
        /** @var \App\Entity\User $user */
        $user = $this->getUser();
        
        // Désormais, l'IDE comprend que $user est une instance de ton entité
        $domaines = $this->isGranted('ROLE_MANAGER') 
            ? $domaineRepo->findAll() 
            : $user->getDomaines();

        return $this->render('import/import_index.html.twig', [
            'domaines' => $domaines,
        ]);
    }

    /**
     * API pour charger les indicateurs d'un domaine sélectionné.
     */
    #[Route('/api/indicateurs/{id}', name: 'api_indicateurs_by_domaine', methods: ['GET'])]
    public function getIndicateursByDomaine(
        DomaineEconomique $domaine, 
        IndicateurRepository $repo,
        ValeurIndicateurRepository $valeurRepo
    ): JsonResponse {
        // Sécurité : Vérifier si l'utilisateur a le droit d'accéder à ce domaine
        if (!$this->isGranted('DOMAINE_IMPORT', $domaine)) {
            return new JsonResponse(['error' => 'Accès non autorisé à ce domaine'], 403);
        }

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

    /**
     * Génère un template Excel sécurisé et pré-rempli.
     */
    #[Route('/export/template/{id}', name: 'app_export_template')]
    public function generateTemplate(
        Request $request, 
        Indicateur $indicateur, 
        ValeurIndicateurRepository $valeurRepo,
        PeriodeRepository $periodeRepo
    ): StreamedResponse {
        
        // Vérification de sécurité sur le domaine rattaché
        $this->denyAccessUnlessGranted('DOMAINE_IMPORT', $indicateur->getDomaineEconomique());

        $anneeDebut = (int)$request->query->get('debut', date('Y'));
        $anneeFin = (int)$request->query->get('fin', date('Y'));
        $frequence = $request->query->get('frequence'); 
        $periodeDebutPrecise = $request->query->get('periode_debut'); 
        $periodeFinPrecise = $request->query->get('periode_fin'); 

        if (!$frequence) {
            $uneValeur = $valeurRepo->findOneBy(['indicateur' => $indicateur]);
            $frequence = $uneValeur?->getPeriode()?->getTypePeriode() ?? 'Annuelle';
        }

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Template Importation');

        // PROTECTION : Empêche la modification des libellés et structures
        $sheet->getProtection()->setPassword('MemoWorldSecretKey');
        $sheet->getProtection()->setSheet(true);

        $domaine = $indicateur->getDomaineEconomique();
        $sousIndicateurs = $indicateur->getSousIndicateur(); 
        $uneValeur = $valeurRepo->findOneBy(['indicateur' => $indicateur]);
        $uniteLibelle = $uneValeur?->getUnite()?->getLibelle() ?? 'Valeur';

        // Construction du Header
        $this->buildExcelHeader($sheet, $domaine, $indicateur, $frequence, $uniteLibelle, $sousIndicateurs);

        // Génération des périodes
        $listeGlobale = $this->generatePeriodLabels($anneeDebut, $anneeFin, $frequence);

        // Filtrage de la plage précise
        $listeLibellesFinaux = $this->filterPreciseRange($listeGlobale, $frequence, $periodeDebutPrecise, $periodeFinPrecise);

        // Remplissage des données existantes (pour mise à jour)
        $currentRow = 8;
        foreach ($listeLibellesFinaux as $libelle) {
            $sheet->setCellValue('A' . $currentRow, $libelle);
            $periodeExistante = $periodeRepo->findOneBy(['libelle' => $libelle, 'typePeriode' => $frequence]);
            
            $colData = 'B';
            foreach ($sousIndicateurs as $si) {
                if ($periodeExistante) {
                    $valObj = $valeurRepo->findOneBy(['sousIndicateur' => $si, 'periode' => $periodeExistante]);
                    if ($valObj) $sheet->setCellValue($colData . $currentRow, $valObj->getValeur());
                }
                $colData++;
            }
            $currentRow++;
        }

        $this->finalizeExcelStyle($sheet, $currentRow);

        $writer = new Xlsx($spreadsheet);
        $fileName = 'Template_' . str_replace(' ', '_', $indicateur->getLibelle()) . '.xlsx';

        return new StreamedResponse(function () use ($writer) {
            $writer->save('php://output');
        }, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment;filename="' . $fileName . '"',
        ]);
    }

    /**
     * ANALYSE : Première étape de l'import (Simulation)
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
        if (!$indicateur) return new JsonResponse(['error' => 'Indicateur introuvable'], 404);

        // CORRECTIF SÉCURITÉ : Définir le domaine avant le check de sécurité
        $domaine = $indicateur->getDomaineEconomique();
        $this->denyAccessUnlessGranted('DOMAINE_IMPORT', $domaine);

        try {
            $rapport = $this->importService->importerFichier($file->getPathname(), $domaine, true);
            return new JsonResponse($rapport);
        } catch (\Exception $e) {
            return new JsonResponse(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * CONFIRMATION : Enregistrement final et Journalisation
     */
    #[Route('/import/confirm', name: 'app_import_confirm', methods: ['POST'])]
    public function confirm(Request $request, IndicateurRepository $indRepo): JsonResponse {

        $file = $request->files->get('file');
        $indicateurId = $request->request->get('indicateurId');

        $indicateur = $indRepo->find($indicateurId);
        if (!$indicateur) return new JsonResponse(['status' => 'error', 'message' => 'Indicateur introuvable.'], 404);

        // CORRECTIF SÉCURITÉ : Définir le domaine avant le check de sécurité
        $domaine = $indicateur->getDomaineEconomique();
        $this->denyAccessUnlessGranted('DOMAINE_IMPORT', $domaine);

        try {
            $rapport = $this->importService->importerFichier($file->getPathname(), $domaine, false);

            // LOGGING : Traçabilité de l'action
            $history = new ImportLog();
            $history->setAuteur($this->getUser());
            $history->setDomaine($domaine);
            $history->setType('IMPORT');
            $history->setMessage("Succès : " . $rapport['succes'] . " données importées pour " . $indicateur->getLibelle());

            $this->em->persist($history);
            $this->em->flush();

            return new JsonResponse([
                'status' => 'success', 
                'message' => $rapport['succes'] . ' données enregistrées.'
            ]);

        } catch (\Exception $e) {
            return new JsonResponse(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }

    // --- MÉTHODES PRIVÉES DE STRUCTURATION (Lisibilité accrue) ---

    private function buildExcelHeader($sheet, $domaine, $indicateur, $frequence, $unite, $sousIndicateurs) {
        $sheet->setCellValue('A1', 'DOMAINE')->getStyle('A1')->getFont()->setBold(true);
        $sheet->setCellValue('B1', $domaine?->getLibelle());
        $sheet->setCellValue('A2', 'INDICATEUR')->getStyle('A2')->getFont()->setBold(true);
        $sheet->setCellValue('B2', $indicateur->getLibelle());
        $sheet->setCellValue('A3', 'FREQUENCE')->getStyle('A3')->getFont()->setBold(true);
        $sheet->setCellValue('B3', $frequence);
        $sheet->setCellValue('A4', 'UNITE')->getStyle('A4')->getFont()->setBold(true);
        $sheet->setCellValue('B4', $unite);

        $sheet->setCellValue('A7', 'PERIODE')->getStyle('A7')->getFont()->setBold(true);
        $col = 'B';
        foreach ($sousIndicateurs as $si) {
            $cell = $col . '7';
            $sheet->setCellValue($cell, strtoupper($si->getLibelle()));
            $sheet->getStyle($cell)->getFont()->setBold(true);
            $sheet->getComment($cell)->getText()->createTextRun('SI_ID:' . $si->getId());
            $col++;
        }
    }

    private function generatePeriodLabels($anneeDebut, $anneeFin, $frequence) {
        $liste = [];
        for ($annee = $anneeDebut; $annee <= $anneeFin; $annee++) {
            if ($frequence === 'Annuelle') $liste[] = (string)$annee;
            elseif ($frequence === 'Trimestrielle') {
                for ($i = 1; $i <= 4; $i++) $liste[] = "T$i $annee";
            } elseif ($frequence === 'Mensuelle') {
                $mois = ['Janv', 'Fév', 'Mars', 'Avr', 'Mai', 'Juin', 'Juil', 'Août', 'Sept', 'Oct', 'Nov', 'Déc'];
                foreach ($mois as $m) $liste[] = $m . "-" . substr((string)$annee, -2);
            }
        }
        return $liste;
    }

    private function filterPreciseRange($liste, $frequence, $start, $end) {
        if ($frequence === 'Annuelle' || !$start || !$end) return $liste;
        $final = [];
        $recording = false;
        foreach ($liste as $lib) {
            if ($lib === $start) $recording = true;
            if ($recording) $final[] = $lib;
            if ($lib === $end) break;
        }
        return count($final) > 0 ? $final : $liste;
    }

    private function finalizeExcelStyle($sheet, $currentRow) {
        $lastCol = $sheet->getHighestColumn();
        $totalRows = $currentRow - 1;
        if ($totalRows >= 7) {
            $sheet->getStyle("A7:{$lastCol}{$totalRows}")->getBorders()->getAllBorders()->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN);
            if ($totalRows >= 8) {
                // Déverrouillage des zones de saisie uniquement
                $sheet->getStyle("B8:{$lastCol}{$totalRows}")->getProtection()->setLocked(Protection::PROTECTION_UNPROTECTED);
            }
        }
        // Auto-size pour toutes les colonnes, même après 'Z'
        $col = 'A';
        while ($col !== $lastCol) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
            $col++; // PHP transforme intelligemment 'Z' en 'AA', 'AA' en 'AB', etc.
        }
        // N'oublie pas la toute dernière colonne
        $sheet->getColumnDimension($lastCol)->setAutoSize(true);
    }
}
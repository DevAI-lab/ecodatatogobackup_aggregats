<?php

namespace App\Controller;

use App\Entity\DomaineEconomique;
use App\Entity\Indicateur;
use App\Entity\ImportLog;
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
        if (!$this->isGranted('DOMAINE_IMPORT', $domaine)) {
            return new JsonResponse(['error' => 'Accès non autorisé à ce domaine'], 403);
        }

        $indicateurs = $repo->findBy(['domaineEconomique' => $domaine]);

        $data = array_map(function ($ind) use ($valeurRepo) {
            $uneValeur = $valeurRepo->findOneBy(['indicateur' => $ind]);
            $frequence = $uneValeur?->getPeriode()?->getTypePeriode() ?? 'Annuelle';

            return [
                'id'        => $ind->getId(),
                'libelle'   => $ind->getLibelle(),
                'frequence' => $frequence,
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
        $this->denyAccessUnlessGranted('DOMAINE_IMPORT', $indicateur->getDomaineEconomique());

        $anneeDebut          = (int) $request->query->get('debut', date('Y'));
        $anneeFin            = (int) $request->query->get('fin', date('Y'));
        $frequence           = $request->query->get('frequence');
        $periodeDebutPrecise = $request->query->get('periode_debut');
        $periodeFinPrecise   = $request->query->get('periode_fin');

        if (!$frequence) {
            $uneValeur = $valeurRepo->findOneBy(['indicateur' => $indicateur]);
            $frequence = $uneValeur?->getPeriode()?->getTypePeriode() ?? 'Annuelle';
        }

        $spreadsheet = new Spreadsheet();
        $sheet       = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Template Importation');

        $sheet->getProtection()->setPassword('MemoWorldSecretKey');
        $sheet->getProtection()->setSheet(true);

        $domaine         = $indicateur->getDomaineEconomique();
        $sousIndicateurs = $indicateur->getSousIndicateur();
        $uneValeur       = $valeurRepo->findOneBy(['indicateur' => $indicateur]);
        $uniteLibelle    = $uneValeur?->getUnite()?->getLibelle() ?? 'Valeur';

        $this->buildExcelHeader($sheet, $domaine, $indicateur, $frequence, $uniteLibelle, $sousIndicateurs);

        $listeGlobale        = $this->generatePeriodLabels($anneeDebut, $anneeFin, $frequence);
        $listeLibellesFinaux = $this->filterPreciseRange($listeGlobale, $frequence, $periodeDebutPrecise, $periodeFinPrecise);

        $currentRow = 8;
        foreach ($listeLibellesFinaux as $libelle) {
            $sheet->setCellValue('A' . $currentRow, $libelle);
            $periodeExistante = $periodeRepo->findOneBy(['libelle' => $libelle, 'typePeriode' => $frequence]);

            $colData = 'B';
            foreach ($sousIndicateurs as $si) {
                if ($periodeExistante) {
                    $valObj = $valeurRepo->findOneBy(['sousIndicateur' => $si, 'periode' => $periodeExistante]);
                    if ($valObj) {
                        $sheet->setCellValue($colData . $currentRow, $valObj->getValeur());
                    }
                }
                $colData++;
            }
            $currentRow++;
        }

        $this->finalizeExcelStyle($sheet, $currentRow);

        $writer   = new Xlsx($spreadsheet);
        $fileName = 'Template_' . str_replace(' ', '_', $indicateur->getLibelle()) . '.xlsx';

        return new StreamedResponse(function () use ($writer) {
            $writer->save('php://output');
        }, 200, [
            'Content-Type'        => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment;filename="' . $fileName . '"',
        ]);
    }

    /**
     * ANALYSE : Première étape de l'import (Simulation / dry-run).
     *
     * CORRECTIF #1 : l'extension du fichier est extraite depuis le nom du fichier uploadé
     *                et transmise en 3e argument à importerFichier().
     * CORRECTIF #1 : dryRun=true est désormais passé en 4e argument (simulation sans écriture).
     */
    #[Route('/import/analyze', name: 'app_import_analyze', methods: ['POST'])]
    public function analyze(Request $request, IndicateurRepository $indRepo): JsonResponse
    {
        $file         = $request->files->get('file');
        $indicateurId = $request->request->get('indicateurId');

        if (!$file || !$indicateurId) {
            return new JsonResponse(['error' => 'Fichier ou indicateur manquant'], 400);
        }

        $indicateur = $indRepo->find($indicateurId);
        if (!$indicateur) {
            return new JsonResponse(['error' => 'Indicateur introuvable'], 404);
        }

        $domaine = $indicateur->getDomaineEconomique();
        $this->denyAccessUnlessGranted('DOMAINE_IMPORT', $domaine);

        // ✅ CORRECTIF #1 — extraire l'extension réelle du fichier uploadé
        $extension = strtolower($file->getClientOriginalExtension());

        if (!in_array($extension, ['xlsx', 'xls', 'csv'])) {
            return new JsonResponse(['error' => 'Format non supporté. Utilisez .xlsx, .xls ou .csv'], 400);
        }

        try {
            // ✅ CORRECTIF #1 — $extension transmis + dryRun = true (aucune écriture en base)
            $rapport = $this->importService->importerFichier(
                $file->getPathname(),
                $domaine,
                $extension,
                true
            );

            return new JsonResponse($rapport);
        } catch (\Exception $e) {
            return new JsonResponse(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * CONFIRMATION : Enregistrement final et Journalisation.
     *
     * CORRECTIF #1 : l'extension du fichier est extraite depuis le nom du fichier uploadé
     *                et transmise en 3e argument à importerFichier().
     * CORRECTIF #1 : dryRun=false est désormais passé en 4e argument (écriture réelle).
     * CORRECTIF #2 : vérification de $file et $indicateurId ajoutée (manquait dans l'original).
     */
    #[Route('/import/confirm', name: 'app_import_confirm', methods: ['POST'])]
    public function confirm(Request $request, IndicateurRepository $indRepo): JsonResponse
    {
        $file         = $request->files->get('file');
        $indicateurId = $request->request->get('indicateurId');

        // ✅ CORRECTIF #2 — garde défensive absente dans la version originale
        if (!$file || !$indicateurId) {
            return new JsonResponse(['status' => 'error', 'message' => 'Fichier ou indicateur manquant.'], 400);
        }

        $indicateur = $indRepo->find($indicateurId);
        if (!$indicateur) {
            return new JsonResponse(['status' => 'error', 'message' => 'Indicateur introuvable.'], 404);
        }

        $domaine = $indicateur->getDomaineEconomique();
        $this->denyAccessUnlessGranted('DOMAINE_IMPORT', $domaine);

        // ✅ CORRECTIF #1 — extraire l'extension réelle du fichier uploadé
        $extension = strtolower($file->getClientOriginalExtension());

        if (!in_array($extension, ['xlsx', 'xls', 'csv'])) {
            return new JsonResponse(['status' => 'error', 'message' => 'Format non supporté.'], 400);
        }

        try {
            // ✅ CORRECTIF #1 — $extension transmis + dryRun = false (écriture réelle en base)
            $rapport = $this->importService->importerFichier(
                $file->getPathname(),
                $domaine,
                $extension,
                false
            );

            // LOGGING : Traçabilité de l'action
            $history = new ImportLog();
            $history->setAuteur($this->getUser());
            $history->setDomaine($domaine);
            $history->setType('IMPORT');
            $history->setMessage(
                'Succès : ' . $rapport['succes'] . ' données importées pour ' . $indicateur->getLibelle()
            );

            $this->em->persist($history);
            $this->em->flush();

            return new JsonResponse([
                'status'  => 'success',
                'message' => $rapport['succes'] . ' données enregistrées.',
            ]);
        } catch (\Exception $e) {
            return new JsonResponse(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }

    // -------------------------------------------------------------------------
    // MÉTHODES PRIVÉES DE STRUCTURATION
    // -------------------------------------------------------------------------

    private function buildExcelHeader($sheet, $domaine, $indicateur, $frequence, $unite, $sousIndicateurs): void
    {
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

    private function generatePeriodLabels(int $anneeDebut, int $anneeFin, string $frequence): array
    {
        $liste = [];
        for ($annee = $anneeDebut; $annee <= $anneeFin; $annee++) {
            if ($frequence === 'Annuelle') {
                $liste[] = (string) $annee;
            } elseif ($frequence === 'Trimestrielle') {
                for ($i = 1; $i <= 4; $i++) {
                    $liste[] = "T$i $annee";
                }
            } elseif ($frequence === 'Mensuelle') {
                $mois = ['Janv', 'Fév', 'Mars', 'Avr', 'Mai', 'Juin', 'Juil', 'Août', 'Sept', 'Oct', 'Nov', 'Déc'];
                foreach ($mois as $m) {
                    $liste[] = $m . '-' . substr((string) $annee, -2);
                }
            }
        }
        return $liste;
    }

    private function filterPreciseRange(array $liste, string $frequence, ?string $start, ?string $end): array
    {
        if ($frequence === 'Annuelle' || !$start || !$end) {
            return $liste;
        }
        $final     = [];
        $recording = false;
        foreach ($liste as $lib) {
            if ($lib === $start) {
                $recording = true;
            }
            if ($recording) {
                $final[] = $lib;
            }
            if ($lib === $end) {
                break;
            }
        }
        return count($final) > 0 ? $final : $liste;
    }

    private function finalizeExcelStyle($sheet, int $currentRow): void
    {
        $lastCol   = $sheet->getHighestColumn();
        $totalRows = $currentRow - 1;

        if ($totalRows >= 7) {
            $sheet->getStyle("A7:{$lastCol}{$totalRows}")
                ->getBorders()
                ->getAllBorders()
                ->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN);

            if ($totalRows >= 8) {
                $sheet->getStyle("B8:{$lastCol}{$totalRows}")
                    ->getProtection()
                    ->setLocked(Protection::PROTECTION_UNPROTECTED);
            }
        }

        // Auto-size sûr au-delà de la colonne Z
        // PHP incrémente 'Z' → 'AA', 'AZ' → 'BA', etc. nativement
        $col = 'A';
        while (true) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
            if ($col === $lastCol) {
                break;
            }
            $col++;
        }
    }
}

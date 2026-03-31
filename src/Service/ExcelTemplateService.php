<?php

namespace App\Service;

use App\Entity\DomaineEconomique;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExcelTemplateService
{
    public function generateImportTemplate(DomaineEconomique $domaine, array $indicateurs, array $sousIndicateurs, string $frequence): Spreadsheet
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Template Import');

        // 1. STYLE DES ENTÊTES
        $headerStyle = [
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => '4B5563']],
            'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER],
        ];

        // 2. CONTEXTE (Lignes 1 à 4)
        $sheet->setCellValue('A1', 'DOMAINE :')->setCellValue('B1', $domaine->getLibelle());
        $sheet->setCellValue('A2', 'FRÉQUENCE :')->setCellValue('B2', strtoupper($frequence));
        
        $nomsInds = array_map(fn($i) => $i->getLibelle(), $indicateurs);
        $sheet->setCellValue('A3', 'INDICATEURS :')->setCellValue('B3', implode(', ', $nomsInds));
        $sheet->getStyle('A1:A3')->getFont()->setBold(true);

        // 3. LIGNE DE SAISIE (Ligne 6)
        $sheet->setCellValue('A6', 'PÉRIODE');
        
        $colIndex = 2; // On commence à B (index 2)
        foreach ($sousIndicateurs as $si) {
            $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colIndex);
            
            // On récupère l'unité via l'indicateur parent (getUniteAxeY dans votre entité)
            $unite = $si->getIndicateur() && $si->getIndicateur()->getUniteAxeY() 
                ? ' (' . $si->getIndicateur()->getUniteAxeY() . ')' 
                : '';

            $sheet->setCellValue($colLetter . '6', $si->getLibelle() . $unite);
            $colIndex++;
        }

        // Appliquer le style à la ligne 6
        $lastCol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colIndex - 1);
        $sheet->getStyle("A6:$lastCol")->applyFromArray($headerStyle);
        foreach (range('A', $lastCol) as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        return $spreadsheet;
    }

    public function createResponse(Spreadsheet $spreadsheet, string $filename): StreamedResponse
    {
        $writer = new Xlsx($spreadsheet);
        $response = new StreamedResponse(fn() => $writer->save('php://output'));
        $response->headers->set('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $response->headers->set('Content-Disposition', 'attachment;filename="' . $filename . '"');
        return $response;
    }
}
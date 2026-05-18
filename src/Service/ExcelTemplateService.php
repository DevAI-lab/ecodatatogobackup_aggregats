<?php

namespace App\Service;

use App\Entity\DomaineEconomique;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExcelTemplateService
{
    /**
     * Génère un template Excel prêt à l'importation pour un domaine donné.
     *
     * CORRECTIF #4 : remplacement de `foreach (range('A', $lastCol) as $col)`
     *                par une boucle while sûre.
     *
     * Explication : la fonction PHP range() avec des chaînes ne fonctionne que pour
     * des séquences à un seul caractère (A → Z).
     * Dès que le template contient plus de 26 colonnes ($lastCol = 'AA', 'AB'…),
     * range('A', 'AA') retourne un tableau vide ou un résultat inattendu, et
     * aucune colonne ne bénéficie de l'auto-size.
     *
     * PHP incrémente nativement les chaînes alphabétiques ('Z'++ → 'AA',
     * 'AZ'++ → 'BA', etc.), ce qui rend la boucle while totalement sûre
     * quel que soit le nombre de colonnes.
     */
    public function generateImportTemplate(
        DomaineEconomique $domaine,
        array $indicateurs,
        array $sousIndicateurs,
        string $frequence
    ): Spreadsheet {
        $spreadsheet = new Spreadsheet();
        $sheet       = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Template Import');

        // 1. STYLE DES EN-TÊTES
        $headerStyle = [
            'font'      => [
                'bold'  => true,
                'color' => ['rgb' => 'FFFFFF'],
            ],
            'fill'      => [
                'fillType'   => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                'startColor' => ['rgb' => '4B5563'],
            ],
            'alignment' => [
                'horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER,
            ],
        ];

        // 2. CONTEXTE (Lignes 1 à 3)
        $sheet->setCellValue('A1', 'DOMAINE :')->setCellValue('B1', $domaine->getLibelle());
        $sheet->setCellValue('A2', 'FRÉQUENCE :')->setCellValue('B2', strtoupper($frequence));

        $nomsInds = array_map(fn ($i) => $i->getLibelle(), $indicateurs);
        $sheet->setCellValue('A3', 'INDICATEURS :')->setCellValue('B3', implode(', ', $nomsInds));
        $sheet->getStyle('A1:A3')->getFont()->setBold(true);

        // 3. LIGNE D'EN-TÊTE DES DONNÉES (Ligne 6)
        $sheet->setCellValue('A6', 'PÉRIODE');

        $colIndex = 2; // On commence à B (index 2)
        foreach ($sousIndicateurs as $si) {
            $colLetter = Coordinate::stringFromColumnIndex($colIndex);

            $unite = ($si->getIndicateur() && $si->getIndicateur()->getUniteAxeY())
                ? ' (' . $si->getIndicateur()->getUniteAxeY() . ')'
                : '';

            $sheet->setCellValue($colLetter . '6', $si->getLibelle() . $unite);
            $colIndex++;
        }

        // Calcul de la dernière colonne utilisée
        $lastCol = Coordinate::stringFromColumnIndex($colIndex - 1);

        // Appliquer le style à la ligne 6
        $sheet->getStyle("A6:{$lastCol}6")->applyFromArray($headerStyle);

        // ✅ CORRECTIF #4 — auto-size sûr au-delà de la colonne Z.
        // L'ancien code utilisait `foreach (range('A', $lastCol) as $col)` qui
        // ne fonctionne pas pour les colonnes à deux lettres (AA, AB, …).
        // PHP incrémente les lettres nativement : 'Z'++ → 'AA', 'AZ'++ → 'BA', etc.
        $col = 'A';
        while (true) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
            if ($col === $lastCol) {
                break;
            }
            $col++;
        }

        return $spreadsheet;
    }

    /**
     * Encapsule le Spreadsheet dans une StreamedResponse téléchargeable.
     */
    public function createResponse(Spreadsheet $spreadsheet, string $filename): StreamedResponse
    {
        $writer   = new Xlsx($spreadsheet);
        $response = new StreamedResponse(fn () => $writer->save('php://output'));
        $response->headers->set(
            'Content-Type',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
        );
        $response->headers->set(
            'Content-Disposition',
            'attachment;filename="' . $filename . '"'
        );
        return $response;
    }
}

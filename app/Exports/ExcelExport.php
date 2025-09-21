<?php

namespace App\Exports;

use App\Services\DataExportService;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class ExcelExport implements FromArray, WithHeadings, WithStyles, WithTitle, WithColumnWidths
{
    protected array $data;
    protected array $options;

    public function __construct(array $data, array $options = [])
    {
        $this->data = $data;
        $this->options = $options;
    }

    public function array(): array
    {
        // Flatten data for Excel format
        $exportService = new DataExportService();
        $flattened = $exportService->flattenDataForCSV($this->data);

        return $flattened;
    }

    public function headings(): array
    {
        if (empty($this->data)) {
            return [];
        }

        $exportService = new DataExportService();
        $flattened = $exportService->flattenDataForCSV($this->data);

        return !empty($flattened) ? array_keys($flattened[0]) : [];
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            // Header row styling
            1 => [
                'font' => [
                    'bold' => true,
                    'color' => ['rgb' => 'FFFFFF'],
                ],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => '4472C4'],
                ],
                'alignment' => [
                    'horizontal' => Alignment::HORIZONTAL_CENTER,
                ],
            ],
            // Data rows styling
            'A:ZZ' => [
                'alignment' => [
                    'vertical' => Alignment::VERTICAL_TOP,
                ],
            ],
        ];
    }

    public function columnWidths(): array
    {
        $headings = $this->headings();
        $widths = [];

        foreach ($headings as $column => $heading) {
            // Auto-size based on header length, minimum 15, maximum 50
            $width = max(15, min(50, strlen($heading) + 5));
            $widths[chr(65 + $column)] = $width;
        }

        return $widths;
    }

    public function title(): string
    {
        return $this->options['sheet_title'] ?? 'Export';
    }
}

/**
 * Multi-sheet Excel export for complex reports
 */
class MultiSheetExcelExport implements WithMultipleSheets
{
    protected array $sheets;

    public function __construct(array $sheets)
    {
        $this->sheets = $sheets;
    }

    public function sheets(): array
    {
        $exports = [];

        foreach ($this->sheets as $sheetName => $sheetData) {
            $exports[] = new ExcelExport($sheetData['data'], [
                'sheet_title' => $sheetName,
                ...$sheetData['options'] ?? []
            ]);
        }

        return $exports;
    }
}
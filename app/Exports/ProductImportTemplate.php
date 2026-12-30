<?php

namespace App\Exports;

use App\Models\productcategory;
use App\Services\Products\ProductImportService;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Excel template for product imports: an empty Products sheet with dropdowns,
 * plus instructions and the current categories on their own sheets.
 */
class ProductImportTemplate
{
    public function save(string $path): void
    {
        $spreadsheet = new Spreadsheet;
        $categories = productcategory::orderBy('name')->get(['name', 'code', 'type']);

        // The importer reads the first sheet only
        $this->productsSheet($spreadsheet->getActiveSheet(), $categories->count());

        $instructions = [];
        foreach (ProductImportService::COLUMNS as $name => $column) {
            $instructions[] = [$name, $column['required'] ? 'Yes' : 'No', $column['help'], $column['example']];
        }
        $this->tableSheet($spreadsheet->createSheet(), 'Instructions', ['Column', 'Required', 'Accepted values', 'Example'], $instructions);

        $this->tableSheet(
            $spreadsheet->createSheet(),
            'Categories',
            ['Name', 'Code', 'Type'],
            $categories->map(fn ($category) => [$category->name, $category->code, $category->type])->all()
        );

        $spreadsheet->setActiveSheetIndex(0);
        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();
    }

    protected function productsSheet(Worksheet $sheet, int $categoryCount): void
    {
        $sheet->setTitle('Products');
        $lastRow = ProductImportService::MAX_ROWS + 1;

        $lists = [
            'type' => '"'.implode(',', ProductImportService::TYPES).'"',
            'status' => '"'.implode(',', ProductImportService::STATUSES).'"',
            'track_stock' => '"yes,no"',
            'is_serialized' => '"yes,no"',
            'requires_approval' => '"yes,no"',
        ];
        if ($categoryCount > 0) {
            $lists['category'] = 'Categories!$A$2:$A$'.($categoryCount + 1);
        }

        foreach (array_keys(ProductImportService::COLUMNS) as $index => $name) {
            $letter = Coordinate::stringFromColumnIndex($index + 1);
            $sheet->setCellValue($letter.'1', $name);
            $sheet->getColumnDimension($letter)->setWidth(in_array($name, ['name', 'category', 'description']) ? 32 : 18);

            // Text format keeps leading zeros and long numbers intact
            if (in_array($name, ['code', 'barcode'])) {
                $sheet->getStyle($letter.':'.$letter)->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
            }

            if (isset($lists[$name])) {
                $validation = (new DataValidation)
                    ->setType(DataValidation::TYPE_LIST)
                    ->setAllowBlank(true)
                    ->setShowDropDown(true)
                    ->setFormula1($lists[$name]);
                $sheet->setDataValidation("{$letter}2:{$letter}{$lastRow}", $validation);
            }
        }

        $this->styleHeading($sheet);
    }

    protected function tableSheet(Worksheet $sheet, string $title, array $headings, array $rows): void
    {
        $sheet->setTitle($title);

        foreach ([$headings, ...$rows] as $rowIndex => $row) {
            foreach ($row as $columnIndex => $value) {
                // Explicit strings: a category name must never be read as a formula
                $sheet->setCellValueExplicit([$columnIndex + 1, $rowIndex + 1], (string) $value, DataType::TYPE_STRING);
            }
        }

        foreach (array_keys($headings) as $index) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($index + 1))->setAutoSize(true);
        }

        $this->styleHeading($sheet);
    }

    protected function styleHeading(Worksheet $sheet): void
    {
        $sheet->getStyle('A1:'.$sheet->getHighestColumn().'1')->getFont()->setBold(true);
        $sheet->freezePane('A2');
    }
}

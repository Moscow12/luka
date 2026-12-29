<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class AttendanceReportExport extends DefaultValueBinder implements FromArray, ShouldAutoSize, WithCustomValueBinder, WithStrictNullComparison, WithStyles, WithTitle
{
    public function __construct(protected Collection $rows, protected string $period) {}

    public function array(): array
    {
        $headings = [
            '#', 'Full Name', 'Fingerprint ID', 'Phone Number', 'Department', 'Designation', 'Title',
            'Days Attended', 'Expected Days', 'Hours Attended', 'Late', 'Absent', 'On Leave',
            'Days Attended %', 'Average Hours / Day', 'Leave Types', 'Shifts',
        ];

        return [
            ['Staff Attendance Report: '.$this->period],
            $headings,
            ...$this->rows->values()->map(fn ($row, $i) => [
                $i + 1, $row['name'], $row['fpid'], $row['phone'], $row['department'], $row['designation'], $row['title'],
                $row['days_attended'], $row['expected_days'], $row['hours'], $row['late'], $row['absent'], $row['leave'],
                $row['percent'], $row['avg_hours'], self::counts($row['leave_types']), self::counts($row['shifts']),
            ])->all(),
        ];
    }

    /** ["Annual Leave" => 3] becomes "Annual Leave: 3" */
    public static function counts(array $counts): string
    {
        return implode(', ', array_map(fn ($name, $days) => "{$name}: {$days}", array_keys($counts), $counts));
    }

    /** Text stays text: keeps leading zeros in phone numbers and never evaluates a name as a formula. */
    public function bindValue(Cell $cell, $value): bool
    {
        if (is_string($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    public function title(): string
    {
        return 'Attendance Report';
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->mergeCells('A1:Q1');
        $sheet->freezePane('C3');

        return [
            1 => ['font' => ['bold' => true, 'size' => 14]],
            2 => [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => '0D6EFD']],
            ],
        ];
    }
}

<?php

namespace App\Services\Products;

use App\Models\productcategory;
use App\Models\products;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

/**
 * Reads, validates and stores products from an uploaded Excel/CSV file.
 */
class ProductImportService
{
    public const MAX_ROWS = 1000;

    public const TYPES = ['good', 'asset', 'service', 'work', 'mixed'];

    public const STATUSES = ['active', 'inactive'];

    /** Template columns, in order. The keys are the column headings. */
    public const COLUMNS = [
        'name' => ['required' => true, 'example' => 'A4 Printing Paper', 'help' => 'Product name, up to 255 characters'],
        'category' => ['required' => true, 'example' => 'Stationery', 'help' => 'Name or code of an existing category'],
        'code' => ['required' => false, 'example' => 'PRD-001', 'help' => 'Unique product code, up to 100 characters'],
        'barcode' => ['required' => false, 'example' => '6001234567890', 'help' => 'Barcode number'],
        'type' => ['required' => false, 'example' => 'good', 'help' => 'good, asset, service, work or mixed (default: mixed)'],
        'unit' => ['required' => false, 'example' => 'ream', 'help' => 'Unit of measure, e.g. pcs, kg, box'],
        'cost_price' => ['required' => false, 'example' => '10000', 'help' => 'Number, 0 or more (default: 0)'],
        'selling_price' => ['required' => false, 'example' => '12500', 'help' => 'Number, 0 or more (default: 0)'],
        'reorder_level' => ['required' => false, 'example' => '20', 'help' => 'Whole number (default: 0)'],
        'useful_life' => ['required' => false, 'example' => '0', 'help' => 'Whole number of years (default: 0)'],
        'track_stock' => ['required' => false, 'example' => 'yes', 'help' => 'yes or no (default: no)'],
        'is_serialized' => ['required' => false, 'example' => 'no', 'help' => 'yes or no (default: no)'],
        'requires_approval' => ['required' => false, 'example' => 'no', 'help' => 'yes or no (default: no)'],
        'status' => ['required' => false, 'example' => 'active', 'help' => 'active or inactive (default: active)'],
        'description' => ['required' => false, 'example' => '80gsm, 500 sheets', 'help' => 'Up to 255 characters'],
    ];

    protected const BOOLEANS = ['track_stock', 'is_serialized', 'requires_approval'];

    /**
     * Parse and validate the file without writing anything.
     *
     * @return list<array{row: int, data: array<string, mixed>, category_id: ?string, errors: list<string>, warnings: list<string>}>
     *
     * @throws DomainException when the file as a whole cannot be used
     */
    public function preview(UploadedFile $file): array
    {
        $rows = $this->read($file);
        $categories = $this->categoryLookup();

        $existingCodes = $this->existing('code', $rows);
        $existingNames = $this->existing('name', $rows);

        $seenCodes = [];
        $seenNames = [];

        foreach ($rows as &$row) {
            $data = $row['data'];
            $errors = Validator::make($data, $this->rules(), [
                'boolean' => 'The :attribute must be yes or no.',
                'type.in' => 'The type must be one of: '.implode(', ', self::TYPES).'.',
                'status.in' => 'The status must be active or inactive.',
            ])->errors()->all();
            $warnings = [];

            $matches = $categories[Str::lower((string) $data['category'])] ?? [];
            if ($data['category'] !== null && count($matches) !== 1) {
                $errors[] = $matches === []
                    ? "Category '{$data['category']}' does not exist."
                    : "Category '{$data['category']}' matches several categories. Use the category code.";
            }

            if ($data['code'] !== null) {
                $code = Str::lower($data['code']);
                if (isset($existingCodes[$code])) {
                    $errors[] = "Code '{$data['code']}' is already used by another product.";
                } elseif (isset($seenCodes[$code])) {
                    $errors[] = "Code '{$data['code']}' is repeated (first used on row {$seenCodes[$code]}).";
                }
                $seenCodes[$code] ??= $row['row'];
            }

            if ($data['name'] !== null) {
                $name = Str::lower($data['name']);
                if (isset($existingNames[$name])) {
                    $warnings[] = 'A product with this name already exists.';
                } elseif (isset($seenNames[$name])) {
                    $warnings[] = "Same name as row {$seenNames[$name]}.";
                }
                $seenNames[$name] ??= $row['row'];
            }

            $row['category_id'] = count($matches) === 1 ? $matches[0] : null;
            $row['errors'] = $errors;
            $row['warnings'] = $warnings;
        }

        return $rows;
    }

    /**
     * Validate the file again and create its valid rows, all or nothing.
     *
     * @return array{imported: int, skipped: int}
     */
    public function import(UploadedFile $file, string $userId): array
    {
        $rows = $this->preview($file);
        $valid = array_filter($rows, fn ($row) => $row['errors'] === []);

        DB::transaction(function () use ($valid, $userId) {
            foreach ($valid as $row) {
                $data = $row['data'];
                unset($data['category']);

                products::create($data + [
                    'product_category_id' => $row['category_id'],
                    'added_by' => $userId,
                ]);
            }
        });

        return ['imported' => count($valid), 'skipped' => count($rows) - count($valid)];
    }

    protected function rules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'category' => 'required|string',
            'code' => 'nullable|string|max:100',
            'barcode' => 'nullable|string|max:255',
            'type' => 'required|in:'.implode(',', self::TYPES),
            'unit' => 'nullable|string|max:50',
            'cost_price' => 'numeric|min:0|max:9999999999999',
            'selling_price' => 'numeric|min:0|max:9999999999999',
            'reorder_level' => 'integer|min:0|max:2147483647',
            'useful_life' => 'integer|min:0|max:2147483647',
            'track_stock' => 'boolean',
            'is_serialized' => 'boolean',
            'requires_approval' => 'boolean',
            'status' => 'required|in:'.implode(',', self::STATUSES),
            'description' => 'nullable|string|max:255',
        ];
    }

    /** @return list<array{row: int, data: array<string, mixed>}> */
    protected function read(UploadedFile $file): array
    {
        try {
            $sheet = Excel::toArray([], $file)[0] ?? [];
        } catch (Throwable $e) {
            report($e);

            throw new DomainException('The file could not be read. Check that it is a valid Excel or CSV file.');
        }

        $headers = array_map(
            fn ($header) => trim(preg_replace('/[^a-z0-9]+/', '_', Str::lower((string) $header)), '_'),
            array_shift($sheet) ?? []
        );

        $required = array_keys(array_filter(self::COLUMNS, fn ($column) => $column['required']));
        if ($missing = array_diff($required, $headers)) {
            throw new DomainException('Missing required columns: '.implode(', ', $missing).'. Use the template for the correct headings.');
        }

        $positions = array_intersect_key(array_flip($headers), self::COLUMNS);
        $rows = [];

        foreach ($sheet as $index => $cells) {
            $values = array_map(fn ($position) => $this->cell($cells[$position] ?? null), $positions);

            if (array_filter($values, fn ($value) => $value !== null) === []) {
                continue;
            }

            if (count($rows) >= self::MAX_ROWS) {
                throw new DomainException('The file has more than '.self::MAX_ROWS.' products. Split it into smaller files.');
            }

            // +2: the heading row was removed and spreadsheet rows start at 1
            $rows[] = ['row' => $index + 2, 'data' => $this->normalise($values)];
        }

        if ($rows === []) {
            throw new DomainException('The file has no products. Add them below the heading row.');
        }

        return $rows;
    }

    protected function cell(mixed $value): ?string
    {
        if (is_bool($value)) {
            return $value ? 'yes' : 'no';
        }

        // Long barcodes typed as numbers would otherwise become 6.0E+15
        if (is_float($value) && floor($value) === $value && abs($value) < 1e18) {
            $value = sprintf('%.0f', $value);
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    /** Fill in defaults and convert values to what the products table stores. */
    protected function normalise(array $values): array
    {
        $data = array_merge(array_fill_keys(array_keys(self::COLUMNS), null), $values);

        $data['type'] = Str::lower($data['type'] ?? 'mixed');
        $data['status'] = Str::lower($data['status'] ?? 'active');

        foreach (['cost_price', 'selling_price', 'reorder_level', 'useful_life'] as $field) {
            // Accept thousands separators such as 1,250,000.00
            if ($data[$field] !== null && preg_match('/^\d{1,3}(,\d{3})+(\.\d+)?$/', $data[$field])) {
                $data[$field] = str_replace(',', '', $data[$field]);
            }
        }

        foreach (['cost_price', 'selling_price', 'reorder_level', 'useful_life'] as $field) {
            $data[$field] ??= 0;
        }

        foreach (self::BOOLEANS as $field) {
            $data[$field] = match (Str::lower($data[$field] ?? 'no')) {
                'yes', 'y', 'true', '1' => true,
                'no', 'n', 'false', '0' => false,
                default => $data[$field],
            };
        }

        return $data;
    }

    /** @return array<string, true> lower-case values from the file that products already use */
    protected function existing(string $column, array $rows): array
    {
        $values = array_filter(array_map(fn ($row) => Str::lower((string) $row['data'][$column]), $rows), 'strlen');

        return products::whereIn(DB::raw("LOWER({$column})"), array_values(array_unique($values)))
            ->pluck($column)
            ->mapWithKeys(fn ($value) => [Str::lower($value) => true])
            ->all();
    }

    /** @return array<string, list<string>> category ids by lower-case name and code */
    protected function categoryLookup(): array
    {
        $byCode = [];
        $byName = [];

        foreach (productcategory::get(['id', 'name', 'code']) as $category) {
            $byName[Str::lower(trim($category->name))][] = $category->id;
            if (filled($category->code)) {
                $byCode[Str::lower(trim($category->code))] = [$category->id];
            }
        }

        // Codes are unique, so they win over a category that happens to be named the same
        return $byCode + $byName;
    }
}

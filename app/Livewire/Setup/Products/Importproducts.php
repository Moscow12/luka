<?php

namespace App\Livewire\Setup\Products;

use App\Exports\ProductImportTemplate;
use App\Services\Products\ProductImportService;
use DomainException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Import modal on the Products tab: template, upload, preview, import.
 *
 * Only the uploaded file is kept between requests. Its rows are read again each
 * time, so what gets imported never depends on data sent back by the browser.
 */
class Importproducts extends Component
{
    use WithFileUploads;

    protected const PER_PAGE = 25;

    public bool $show = false;

    public $file = null;

    /** all | valid | invalid */
    public string $filter = 'all';

    public int $page = 1;

    #[On('open-product-import')]
    public function open(): void
    {
        $this->clearFile();
        $this->show = true;
    }

    public function close(): void
    {
        $this->clearFile();
        $this->show = false;
    }

    public function clearFile(): void
    {
        $this->reset('file', 'filter', 'page');
        $this->resetValidation();
    }

    public function updatedFile(): void
    {
        $this->reset('filter', 'page');
        $this->resetValidation();
        $this->validateFile();
    }

    public function updatedFilter(): void
    {
        $this->page = 1;
    }

    public function downloadTemplate()
    {
        return response()->streamDownload(
            fn () => app(ProductImportTemplate::class)->save('php://output'),
            'product_import_template.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
        );
    }

    public function import(ProductImportService $service): void
    {
        $this->validateFile();

        try {
            $result = $service->import($this->file, Auth::id());
        } catch (DomainException $e) {
            $this->addError('file', $e->getMessage());

            return;
        } catch (UniqueConstraintViolationException) {
            $this->addError('file', 'A product code was taken while importing. Nothing was imported; check the preview and try again.');

            return;
        }

        if ($result['imported'] === 0) {
            $this->addError('file', 'There are no valid products to import.');

            return;
        }

        $this->close();
        $this->dispatch('products-imported', imported: $result['imported'], skipped: $result['skipped']);
    }

    protected function validateFile(): void
    {
        $this->validate(['file' => 'required|file|mimes:xlsx,xls,csv,txt|extensions:xlsx,xls,csv|max:5120']);
    }

    public function render(ProductImportService $service)
    {
        $rows = null;

        if ($this->show && $this->file && ! $this->getErrorBag()->has('file')) {
            try {
                $rows = collect($service->preview($this->file));
            } catch (DomainException $e) {
                $this->addError('file', $e->getMessage());
            }
        }

        $valid = $rows?->where('errors', []) ?? collect();
        $invalid = $rows?->where('errors', '!=', []) ?? collect();
        $filtered = match ($this->filter) {
            'valid' => $valid,
            'invalid' => $invalid,
            default => $rows ?? collect(),
        };
        $lastPage = max(1, (int) ceil($filtered->count() / self::PER_PAGE));
        $this->page = min(max(1, $this->page), $lastPage);

        return view('livewire.setup.products.importproducts', [
            'columns' => ProductImportService::COLUMNS,
            'maxRows' => ProductImportService::MAX_ROWS,
            'hasPreview' => $rows !== null,
            'rows' => $filtered->forPage($this->page, self::PER_PAGE),
            'lastPage' => $lastPage,
            'totalCount' => $rows?->count() ?? 0,
            'validCount' => $valid->count(),
            'invalidCount' => $invalid->count(),
        ]);
    }
}

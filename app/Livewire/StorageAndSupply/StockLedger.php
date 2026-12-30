<?php

namespace App\Livewire\StorageAndSupply;

use App\Exports\EngineeringTableExport;
use App\Models\DepartmentStore;
use App\Models\productcategory;
use App\Models\products as Product;
use App\Models\StockLedgerControl;
use App\Models\StoreIssue;
use Livewire\Component;
use Livewire\WithPagination;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Stock ledger report: every stock movement, with a stock card summary for one product.
 */
class StockLedger extends Component
{
    use WithPagination;

    public $dateFrom;

    public $dateTo;

    public $storeId = '';

    public $categoryId = '';

    public $movementType = '';

    public $itemId = null;

    public $itemSearch = '';

    protected $paginationTheme = 'bootstrap';

    public function mount()
    {
        $this->resetFilters();
    }

    public function resetFilters()
    {
        $this->reset('storeId', 'categoryId', 'movementType', 'itemId', 'itemSearch');
        $this->dateFrom = now()->startOfMonth()->toDateString();
        $this->dateTo = now()->toDateString();
        $this->resetPage();
    }

    public function updated($property)
    {
        if ($property !== 'itemSearch' && ! str_starts_with($property, 'paginators')) {
            $this->resetPage();
        }
    }

    public function selectItem($id)
    {
        $this->itemId = Product::findOrFail($id)->id;
        $this->itemSearch = '';
        $this->categoryId = '';
        $this->resetPage();
    }

    public function clearItem()
    {
        $this->itemId = null;
        $this->resetPage();
    }

    public function export()
    {
        $movements = $this->movements()->get();
        $references = $this->issues($movements);

        $rows = $movements->map(fn ($movement) => [
            $movement->movement_date->format('Y-m-d'),
            $movement->item->name ?? 'N/A',
            $movement->item->code ?? '',
            $movement->item->unit ?? '',
            $movement->departmentStore->name ?? 'N/A',
            $this->typeLabel($movement->movement_type),
            $references->get($this->issueNumber($movement))?->reference ?? '',
            $references->get($this->issueNumber($movement))?->employee?->getFullName() ?? '',
            // Strings, because the export leaves integer zeros blank
            (string) $movement->pre_balance,
            (string) max(0, $movement->qty),
            (string) max(0, -$movement->qty),
            (string) $movement->post_balance,
            $movement->addedBy->full_name ?? '',
        ])->all();

        $product = $this->itemId ? Product::find($this->itemId) : null;
        $meta = [
            'Period: '.($this->dateFrom ?: 'start').' to '.($this->dateTo ?: 'today'),
            'Store: '.($this->storeId ? DepartmentStore::find($this->storeId)?->name : 'All'),
            'Product: '.($product->name ?? 'All'),
            'Category: '.($this->categoryId ? productcategory::find($this->categoryId)?->name : 'All'),
            'Movement: '.($this->movementType ? $this->typeLabel($this->movementType) : 'All'),
        ];
        if ($summary = $this->summary()) {
            $meta[] = "Opening: {$summary['opening']}   In: {$summary['in']}   Out: {$summary['out']}   Closing: {$summary['closing']}";
        }
        $meta[] = 'Generated: '.now()->format('Y-m-d H:i').' by '.(auth()->user()->full_name ?? '');

        return Excel::download(new EngineeringTableExport('Stock Ledger', [
            'Date', 'Product', 'Code', 'Unit', 'Store', 'Movement', 'Reference', 'Received By',
            'Balance Before', 'In', 'Out', 'Balance After', 'Recorded By',
        ], $rows, $meta), 'stock_ledger_'.now()->format('Ymd_His').'.xlsx');
    }

    public function typeLabel(string $type): string
    {
        return $type === 'ADJUSTMENT' ? 'Adjustment' : $type;
    }

    /** Movements matching the filters, oldest first as on a stock card. */
    protected function movements()
    {
        return $this->filtered()
            ->with(['item', 'departmentStore', 'addedBy'])
            ->orderBy('movement_date')
            ->orderBy('created_at')
            ->orderBy('id');
    }

    protected function filtered()
    {
        return StockLedgerControl::query()
            ->when($this->dateFrom, fn ($q) => $q->whereDate('movement_date', '>=', $this->dateFrom))
            ->when($this->dateTo, fn ($q) => $q->whereDate('movement_date', '<=', $this->dateTo))
            ->when($this->storeId, fn ($q) => $q->where('department_store_id', $this->storeId))
            ->when($this->itemId, fn ($q) => $q->where('item_id', $this->itemId))
            ->when($this->categoryId, fn ($q) => $q->whereHas('item', fn ($i) => $i->where('product_category_id', $this->categoryId)))
            ->when($this->movementType, fn ($q) => $q->where('movement_type', $this->movementType));
    }

    /**
     * Opening and closing stock only mean something for a single product with every
     * movement type included.
     *
     * @return array{opening: int, in: int, out: int, closing: int}|null
     */
    protected function summary(): ?array
    {
        if (! $this->itemId || $this->movementType) {
            return null;
        }

        $totals = $this->filtered()->toBase()->selectRaw(
            'COALESCE(SUM(CASE WHEN post_balance > pre_balance THEN post_balance - pre_balance ELSE 0 END), 0) AS total_in, '
            .'COALESCE(SUM(CASE WHEN post_balance < pre_balance THEN pre_balance - post_balance ELSE 0 END), 0) AS total_out'
        )->first();

        return [
            'opening' => $this->dateFrom ? $this->stockAt('<', $this->dateFrom) : 0,
            'in' => (int) $totals->total_in,
            'out' => (int) $totals->total_out,
            'closing' => $this->stockAt('<=', $this->dateTo ?: '9999-12-31'),
        ];
    }

    /** Stock of the chosen product at a date, added up over the chosen store or all stores. */
    protected function stockAt(string $operator, string $date): int
    {
        return (int) StockLedgerControl::where('item_id', $this->itemId)
            ->when($this->storeId, fn ($q) => $q->where('department_store_id', $this->storeId))
            ->whereDate('movement_date', $operator, $date)
            ->orderByDesc('movement_date')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get(['department_store_id', 'post_balance'])
            ->unique('department_store_id')
            ->sum('post_balance');
    }

    public function issueNumber(StockLedgerControl $movement): ?int
    {
        return $movement->movement_type === 'Issue Note' ? $movement->document_number : null;
    }

    /** Store issues behind the given movements, by issue number. */
    protected function issues($movements)
    {
        $numbers = $movements->map(fn ($movement) => $this->issueNumber($movement))->filter()->unique();

        return $numbers->isEmpty()
            ? collect()
            : StoreIssue::with('employee')->whereIn('issue_number', $numbers)->get()->keyBy('issue_number');
    }

    protected function itemResults()
    {
        $search = trim($this->itemSearch);

        if ($search === '') {
            return collect();
        }

        return Product::where(fn ($q) => $q->where('name', 'like', "%{$search}%")
            ->orWhere('code', 'like', "%{$search}%")
            ->orWhere('barcode', 'like', "%{$search}%"))
            ->orderBy('name')
            ->limit(15)
            ->get();
    }

    public function render()
    {
        $movements = $this->movements()->paginate(25);

        return view('livewire.storage-and-supply.stock-ledger', [
            'movements' => $movements,
            'issues' => $this->issues($movements->getCollection()),
            'summary' => $this->summary(),
            'item' => $this->itemId ? Product::find($this->itemId) : null,
            'itemResults' => $this->itemResults(),
            'stores' => DepartmentStore::orderBy('name')->get(['id', 'name']),
            'categories' => productcategory::orderBy('name')->get(['id', 'name']),
            'types' => StockLedgerControl::distinct()->orderBy('movement_type')->pluck('movement_type'),
        ]);
    }
}

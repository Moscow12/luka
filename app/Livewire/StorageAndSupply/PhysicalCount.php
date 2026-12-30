<?php

namespace App\Livewire\StorageAndSupply;

use App\Models\DepartmentStore;
use App\Models\PhysicalCount as ModelsPhysicalCount;
use App\Models\PhysicalCountItem;
use App\Models\productcategory;
use App\Models\products as Product;
use App\Models\StockLedgerControl;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Component;

class PhysicalCount extends Component
{
    public $counts;

    public $departmentStores;

    public $search = '';

    public $department_store_id;

    public $count_date;

    public $remarks;

    /** Category to load and show in the modal; empty means all. */
    public $category_id = '';

    /** Narrows the loaded items shown in the modal; all of them are still saved. */
    public $itemSearch = '';

    public $lines = [];

    public $count_id;

    public $modalMode = 'create'; // or 'view'

    public $showModal = false;

    public function mount()
    {
        $this->count_date = now()->toDateString();
        $this->departmentStores = DepartmentStore::where('status', 'active')->orderBy('name')->get();
        $this->listdata();
    }

    public function listdata()
    {
        $this->counts = ModelsPhysicalCount::with(['departmentStore', 'addedBy'])
            ->when($this->search, function ($query) {
                $query->whereHas('departmentStore', function ($q) {
                    $q->where('name', 'like', '%'.$this->search.'%');
                });
            })
            ->latest('count_date')
            ->get();
    }

    public function updatedSearch()
    {
        $this->listdata();
    }

    public function openModal()
    {
        $this->resetErrorBag();
        $this->resetValidation();
        $this->modalMode = 'create';
        $this->count_date = now()->toDateString();
        $this->department_store_id = null;
        $this->remarks = null;
        $this->category_id = '';
        $this->itemSearch = '';
        $this->lines = [];
        $this->count_id = null;
        $this->showModal = true;
    }

    /** System quantities belong to the store, so refresh them and keep what was counted. */
    public function updatedDepartmentStoreId()
    {
        if ($this->modalMode !== 'create') {
            return;
        }

        foreach ($this->lines as $index => $line) {
            $this->lines[$index]['system_qty'] = $this->currentBalance($line['item_id'], $this->department_store_id);
        }
    }

    /** Add the stockable items of the chosen category, keeping lines already loaded. */
    public function loadStockableItems()
    {
        $this->validate([
            'department_store_id' => ['required', 'exists:department_stores,id'],
        ]);

        $items = Product::with('category')
            ->where('status', 'active')
            ->where('track_stock', true)
            ->when($this->category_id, fn ($query) => $query->where('product_category_id', $this->category_id))
            ->whereNotIn('id', array_column($this->lines, 'item_id'))
            ->orderBy('name')
            ->get();

        // Append only: the inputs are bound to line indexes, which must not shift
        foreach ($items as $item) {
            $this->lines[] = [
                'item_id' => $item->id,
                'name' => $item->name,
                'code' => $item->code,
                'barcode' => $item->barcode,
                'category_id' => $item->product_category_id,
                'category' => $item->category?->name,
                'unit' => $item->unit,
                'system_qty' => $this->currentBalance($item->id, $this->department_store_id),
                'counted_qty' => null,
                'remarks' => null,
            ];
        }
    }

    protected function currentBalance($itemId, $departmentStoreId)
    {
        return StockLedgerControl::balance($itemId, $departmentStoreId);
    }

    public function save()
    {
        $this->validate([
            'department_store_id' => ['required', 'exists:department_stores,id'],
            'count_date' => ['required', 'date'],
            'lines' => ['required', 'array', 'min:1'],
        ]);

        DB::transaction(function () {
            $count = ModelsPhysicalCount::create([
                'department_store_id' => $this->department_store_id,
                'count_date' => $this->count_date,
                'status' => 'draft',
                'remarks' => $this->remarks,
                'added_by' => Auth::id(),
            ]);

            foreach ($this->lines as $line) {
                PhysicalCountItem::create([
                    'physical_count_id' => $count->id,
                    'item_id' => $line['item_id'],
                    'system_qty' => $line['system_qty'],
                    'counted_qty' => $line['counted_qty'] === '' ? null : $line['counted_qty'],
                    'remarks' => $line['remarks'] ?: null,
                ]);
            }

            $this->count_id = $count->id;
        });

        $this->showModal = false;
        $this->listdata();
        session()->flash('success', 'Physical count recorded successfully!');
    }

    public function view($id)
    {
        $count = ModelsPhysicalCount::with(['departmentStore', 'items.item.category', 'addedBy', 'approvedBy'])->findOrFail($id);
        $this->count_id = $count->id;
        $this->department_store_id = $count->department_store_id;
        $this->count_date = $count->count_date->toDateString();
        $this->remarks = $count->remarks;
        $this->modalMode = 'view';
        $this->category_id = '';
        $this->itemSearch = '';
        $this->lines = $count->items->map(function ($line) {
            return [
                'item_id' => $line->item_id,
                'name' => $line->item->name,
                'code' => $line->item->code,
                'barcode' => $line->item->barcode,
                'category_id' => $line->item->product_category_id,
                'category' => $line->item->category?->name,
                'unit' => $line->item->unit,
                'system_qty' => $line->system_qty,
                'counted_qty' => $line->counted_qty,
                'remarks' => $line->remarks,
            ];
        })->toArray();
        $this->showModal = true;
    }

    public function approve($id)
    {
        DB::transaction(function () use ($id) {
            $count = ModelsPhysicalCount::with('items')->findOrFail($id);

            if ($count->status === 'approved') {
                return;
            }

            foreach ($count->items as $line) {
                if (is_null($line->counted_qty) || $line->counted_qty === $line->system_qty) {
                    continue;
                }

                StockLedgerControl::create([
                    'item_id' => $line->item_id,
                    'department_store_id' => $count->department_store_id,
                    'document_number' => 0,
                    'pre_balance' => $line->system_qty,
                    'post_balance' => $line->counted_qty,
                    'movement_type' => 'ADJUSTMENT',
                    'movement_date' => $count->count_date,
                    'added_by' => Auth::id(),
                ]);
            }

            $count->update([
                'status' => 'approved',
                'approved_by' => Auth::id(),
                'approved_at' => now(),
            ]);
        });

        $this->listdata();
        session()->flash('success', 'Physical count approved and stock adjusted!');
    }

    public function delete($id)
    {
        $count = ModelsPhysicalCount::findOrFail($id);

        if ($count->status === 'approved') {
            session()->flash('error', 'Cannot delete an approved physical count.');

            return;
        }

        $count->delete();
        $this->listdata();
        session()->flash('success', 'Physical count deleted successfully!');
    }

    public function render()
    {
        $creating = $this->showModal && $this->modalMode === 'create';

        return view('livewire.storage-and-supply.physical-count', [
            'categories' => $creating
                ? productcategory::whereHas('products', fn ($query) => $query->where('status', 'active')->where('track_stock', true))
                    ->orderBy('name')
                    ->get(['id', 'name'])
                : collect(),
            // Keys are kept because the inputs are bound to them
            'visibleLines' => collect($this->lines)
                ->when($this->category_id, fn ($lines) => $lines->where('category_id', $this->category_id))
                ->when(trim($this->itemSearch) !== '', fn ($lines) => $lines->filter(
                    fn ($line) => Str::contains($line['name'].' '.$line['code'].' '.$line['barcode'], trim($this->itemSearch), true)
                ))
                ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE),
        ]);
    }
}

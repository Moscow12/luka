<?php

namespace App\Livewire\StorageAndSupply;

use App\Models\DepartmentStore;
use App\Models\Employee;
use App\Models\products as Product;
use App\Models\StockLedgerControl;
use App\Models\StoreIssue;
use App\Services\Storage\StoreIssueService;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\WithPagination;

class IssueProducts extends Component
{
    use WithPagination;

    protected const RESULTS = 15;

    public $search = '';

    public $showModal = false;

    public $viewingId = null;

    // Issue form
    public $department_store_id = '';

    public $employee_id = null;

    public $staffSearch = '';

    public $productSearch = '';

    /** Quantity to issue by product id. */
    public array $quantities = [];

    public $remarks = '';

    protected $paginationTheme = 'bootstrap';

    public function updatedSearch()
    {
        $this->resetPage();
    }

    public function openModal()
    {
        $this->reset('department_store_id', 'employee_id', 'staffSearch', 'productSearch', 'quantities', 'remarks');
        $this->resetValidation();
        $this->showModal = true;
    }

    public function closeModal()
    {
        $this->showModal = false;
        $this->viewingId = null;
    }

    public function view($id)
    {
        $this->viewingId = $id;
    }

    public function updatedDepartmentStoreId()
    {
        // Stock differs by store, so earlier shortage messages no longer apply
        $this->resetValidation();
    }

    public function selectStaff($id)
    {
        $this->employee_id = Employee::active()->findOrFail($id)->id;
        $this->staffSearch = '';
        $this->resetValidation('employee_id');
    }

    public function clearStaff()
    {
        $this->employee_id = null;
    }

    public function addProduct($id)
    {
        $this->validateOnly('department_store_id');
        $product = $this->issuableProducts()->findOrFail($id);

        if (StockLedgerControl::balance($product->id, $this->department_store_id) <= 0) {
            $this->addError('productSearch', "{$product->name} is out of stock in this store.");

            return;
        }

        $this->quantities[$product->id] ??= 1;
        $this->productSearch = '';
        $this->resetValidation(['productSearch', 'quantities']);
    }

    public function removeProduct($id)
    {
        unset($this->quantities[$id]);
        $this->resetValidation("quantities.{$id}");
    }

    public function save(StoreIssueService $service)
    {
        $this->validate();

        $issue = $service->issue(
            DepartmentStore::where('status', 'active')->findOrFail($this->department_store_id),
            Employee::active()->findOrFail($this->employee_id),
            Auth::user(),
            array_map('intval', $this->quantities),
            $this->remarks
        );

        $this->closeModal();
        $this->resetPage();
        session()->flash('success', "Issue {$issue->reference} recorded and stock deducted.");
    }

    protected function rules(): array
    {
        return [
            'department_store_id' => 'required|exists:department_stores,id,status,active',
            'employee_id' => 'required|exists:employees,id,status,active',
            'quantities' => 'required|array|min:1',
            'quantities.*' => 'required|integer|min:1',
            'remarks' => 'nullable|string|max:255',
        ];
    }

    protected function messages(): array
    {
        return [
            'department_store_id.required' => 'Select the store to issue from.',
            'employee_id.required' => 'Select the staff member receiving the items.',
            'quantities.required' => 'Add at least one product.',
            'quantities.*.required' => 'Enter a quantity.',
            'quantities.*.integer' => 'Enter a whole number.',
            'quantities.*.min' => 'Issue at least 1.',
        ];
    }

    protected function issuableProducts()
    {
        return Product::where('status', 'active')->where('track_stock', true);
    }

    protected function like(string $term): string
    {
        return '%'.trim($term).'%';
    }

    protected function staffResults()
    {
        if (blank($this->staffSearch)) {
            return collect();
        }

        $query = Employee::active()->with('department');

        // Every word must match, so "John Doe" works across the name columns
        foreach (preg_split('/\s+/', trim($this->staffSearch)) as $word) {
            $query->where(fn ($q) => $q->where('first_name', 'like', $this->like($word))
                ->orWhere('middle_name', 'like', $this->like($word))
                ->orWhere('last_name', 'like', $this->like($word))
                ->orWhere('employee_no', 'like', $this->like($word)));
        }

        return $query->orderBy('first_name')->orderBy('last_name')->limit(self::RESULTS)->get();
    }

    protected function productResults()
    {
        if (blank($this->department_store_id) || blank($this->productSearch)) {
            return collect();
        }

        return $this->withBalance($this->issuableProducts()
            ->where(fn ($q) => $q->where('name', 'like', $this->like($this->productSearch))
                ->orWhere('code', 'like', $this->like($this->productSearch))
                ->orWhere('barcode', 'like', $this->like($this->productSearch)))
            ->whereNotIn('id', array_keys($this->quantities))
            ->orderBy('name')
            ->limit(self::RESULTS)
            ->get());
    }

    protected function withBalance($products)
    {
        return $products->each(fn ($product) => $product->balance = $this->department_store_id
            ? StockLedgerControl::balance($product->id, $this->department_store_id)
            : 0);
    }

    public function render()
    {
        $issues = StoreIssue::with(['departmentStore', 'employee', 'department', 'issuedBy'])
            ->withCount('items')
            ->when(trim($this->search) !== '', function ($query) {
                $term = $this->like($this->search);
                $number = (int) preg_replace('/\D/', '', $this->search);

                $query->where(fn ($q) => $q
                    ->whereHas('employee', fn ($e) => $e->where('first_name', 'like', $term)
                        ->orWhere('last_name', 'like', $term)
                        ->orWhere('employee_no', 'like', $term))
                    ->orWhereHas('department', fn ($d) => $d->where('name', 'like', $term))
                    ->orWhereHas('departmentStore', fn ($s) => $s->where('name', 'like', $term))
                    ->orWhereHas('items.item', fn ($i) => $i->where('name', 'like', $term))
                    ->when($number > 0, fn ($n) => $n->orWhere('issue_number', $number)));
            })
            ->orderByDesc('issue_number')
            ->paginate(15);

        return view('livewire.storage-and-supply.issue-products', [
            'issues' => $issues,
            'viewing' => $this->viewingId
                ? StoreIssue::with(['departmentStore', 'employee', 'department', 'issuedBy', 'items.item'])->find($this->viewingId)
                : null,
            'stores' => $this->showModal ? DepartmentStore::where('status', 'active')->orderBy('name')->get() : collect(),
            'staff' => $this->showModal && $this->employee_id ? Employee::with('department')->find($this->employee_id) : null,
            'staffResults' => $this->showModal && ! $this->employee_id ? $this->staffResults() : collect(),
            'productResults' => $this->showModal ? $this->productResults() : collect(),
            'lines' => $this->showModal && $this->quantities !== []
                ? $this->withBalance(Product::whereKey(array_keys($this->quantities))->orderBy('name')->get())
                : collect(),
        ]);
    }
}

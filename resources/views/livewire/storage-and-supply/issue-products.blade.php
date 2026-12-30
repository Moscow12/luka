<div>
    <h5 class="mb-5">Issue Products</h5>

    @if (session()->has('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    <div class="d-flex flex-md-row flex-column gap-2 justify-content-between mb-4">
        <div class="col-md-4">
            <input class="form-control" type="search" wire:model.live.debounce.300ms="search"
                placeholder="Search issue no, staff, department, store or product" />
        </div>
        <button class="btn btn-primary" wire:click="openModal">
            <i class="fa-solid fa-plus"></i> NEW ISSUE
        </button>
    </div>

    <div class="card overflow-hidden">
        <div class="table-responsive">
            <table class="table text-nowrap mb-0 table-centered table-hover">
                <thead>
                    <tr>
                        <th>Issue No</th>
                        <th>Date</th>
                        <th>Store</th>
                        <th>Received By</th>
                        <th>Department</th>
                        <th>Products</th>
                        <th>Issued By</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($issues as $issue)
                        <tr wire:key="issue-{{ $issue->id }}">
                            <td>{{ $issue->reference }}</td>
                            <td>{{ $issue->issue_date->format('Y-m-d') }}</td>
                            <td>{{ $issue->departmentStore->name ?? 'N/A' }}</td>
                            <td>{{ $issue->employee?->getFullName() ?? 'N/A' }}</td>
                            <td>{{ $issue->department->name ?? 'N/A' }}</td>
                            <td>{{ $issue->items_count }}</td>
                            <td>{{ $issue->issuedBy->full_name ?? 'N/A' }}</td>
                            <td>
                                <button class="btn btn-sm btn-secondary" wire:click="view({{ Js::from((string) $issue->id) }})">View</button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="text-center text-muted">
                                {{ $search ? 'No issues match your search.' : 'No products issued yet.' }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($issues->hasPages())
            <div class="card-footer">{{ $issues->links() }}</div>
        @endif
    </div>

    {{-- New issue --}}
    @if($showModal)
    <div class="modal fade show d-block" tabindex="-1" style="background: rgba(0,0,0,0.5); overflow-y: auto;">
        <div class="modal-dialog modal-xl modal-fullscreen-lg-down">
            <div class="modal-content">
                <form wire:submit="save">
                    <div class="modal-header">
                        <h5 class="modal-title">Issue Products</h5>
                        <button type="button" class="btn-close" wire:click="closeModal" aria-label="Close"></button>
                    </div>

                    <div class="modal-body">
                        <div class="row g-3 mb-4">
                            <div class="col-md-4">
                                <label class="form-label" for="issue-store">Store <span class="text-danger">*</span></label>
                                <select id="issue-store" class="form-select" wire:model.live="department_store_id">
                                    <option value="">-- Select Store --</option>
                                    @foreach($stores as $store)
                                        <option value="{{ $store->id }}">{{ $store->name }}</option>
                                    @endforeach
                                </select>
                                @error('department_store_id') <small class="text-danger d-block">{{ $message }}</small> @enderror
                            </div>

                            <div class="col-md-4">
                                <label class="form-label" for="issue-staff">Received By <span class="text-danger">*</span></label>
                                @if($staff)
                                    <div class="input-group">
                                        <input type="text" class="form-control" value="{{ $staff->getFullName() }} ({{ $staff->employee_no }})" readonly wire:key="staff-{{ $staff->id }}">
                                        <button type="button" class="btn btn-outline-secondary" wire:click="clearStaff">Change</button>
                                    </div>
                                @else
                                    <div class="position-relative" wire:key="staff-search">
                                        <input type="search" id="issue-staff" class="form-control" autocomplete="off"
                                            wire:model.live.debounce.300ms="staffSearch" wire:keydown.enter.prevent
                                            placeholder="Search staff name or number">
                                        @if(filled($staffSearch))
                                            <div class="list-group position-absolute w-100 shadow" style="z-index: 10; max-height: 260px; overflow-y: auto;">
                                                @forelse($staffResults as $person)
                                                    <button type="button" class="list-group-item list-group-item-action" wire:key="person-{{ $person->id }}"
                                                        wire:click="selectStaff({{ Js::from((string) $person->id) }})">
                                                        {{ $person->getFullName() }}
                                                        <small class="text-muted d-block">{{ $person->employee_no }} · {{ $person->department->name ?? 'No department' }}</small>
                                                    </button>
                                                @empty
                                                    <div class="list-group-item text-muted">No active staff found</div>
                                                @endforelse
                                            </div>
                                        @endif
                                    </div>
                                @endif
                                @error('employee_id') <small class="text-danger d-block">{{ $message }}</small> @enderror
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Department</label>
                                <input type="text" class="form-control" value="{{ $staff?->department?->name }}" wire:key="department-{{ $staff?->id }}"
                                    placeholder="Filled in from the staff member" readonly>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label" for="issue-product">Add Product <span class="text-danger">*</span></label>
                            <div class="position-relative">
                                <input type="search" id="issue-product" class="form-control" autocomplete="off"
                                    wire:model.live.debounce.300ms="productSearch" wire:keydown.enter.prevent
                                    placeholder="{{ $department_store_id ? 'Search product name, code or barcode' : 'Select a store first' }}"
                                    @disabled(! $department_store_id)>
                                @if($department_store_id && filled($productSearch))
                                    <div class="list-group position-absolute w-100 shadow" style="z-index: 10; max-height: 260px; overflow-y: auto;">
                                        @forelse($productResults as $product)
                                            <button type="button" wire:key="product-{{ $product->id }}"
                                                class="list-group-item list-group-item-action d-flex justify-content-between align-items-center"
                                                wire:click="addProduct({{ Js::from((string) $product->id) }})" @disabled($product->balance <= 0)>
                                                <span>{{ $product->name }} <small class="text-muted">{{ $product->code }}</small></span>
                                                @if($product->balance > 0)
                                                    <span class="badge bg-success">{{ $product->balance }} {{ $product->unit }}</span>
                                                @else
                                                    <span class="badge bg-danger">Out of stock</span>
                                                @endif
                                            </button>
                                        @empty
                                            <div class="list-group-item text-muted">No other stock-tracked products found</div>
                                        @endforelse
                                    </div>
                                @endif
                            </div>
                            @error('productSearch') <small class="text-danger d-block">{{ $message }}</small> @enderror
                            @error('quantities') <small class="text-danger d-block">{{ $message }}</small> @enderror
                        </div>

                        <div class="table-responsive mb-3" style="min-height: 220px;">
                            <table class="table table-sm table-bordered align-middle">
                                <thead class="table-light">
                                    <tr>
                                        <th>Product</th>
                                        <th>Unit</th>
                                        <th>In Stock</th>
                                        <th style="width: 200px;">Quantity Issued</th>
                                        <th style="width: 60px;"></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($lines as $line)
                                        <tr wire:key="line-{{ $line->id }}">
                                            <td>{{ $line->name }} <small class="text-muted">{{ $line->code }}</small></td>
                                            <td>{{ $line->unit ?: '-' }}</td>
                                            <td class="{{ $line->balance <= 0 ? 'text-danger' : '' }}">{{ $line->balance }}</td>
                                            <td>
                                                <input type="number" min="1" max="{{ max(1, $line->balance) }}" step="1" aria-label="Quantity of {{ $line->name }}"
                                                    class="form-control form-control-sm @error('quantities.'.$line->id) is-invalid @enderror"
                                                    wire:model="quantities.{{ $line->id }}">
                                                @error('quantities.'.$line->id) <small class="text-danger d-block">{{ $message }}</small> @enderror
                                            </td>
                                            <td class="text-center">
                                                <button type="button" class="btn btn-sm btn-outline-danger" title="Remove"
                                                    wire:click="removeProduct({{ Js::from((string) $line->id) }})"><i class="fa-solid fa-trash"></i></button>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="5" class="text-center text-muted py-4">No products added yet.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>

                        <label class="form-label" for="issue-remarks">Remarks</label>
                        <textarea id="issue-remarks" class="form-control" wire:model="remarks" rows="2" maxlength="255" placeholder="Optional remarks"></textarea>
                        @error('remarks') <small class="text-danger d-block">{{ $message }}</small> @enderror
                    </div>

                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" wire:click="closeModal">Cancel</button>
                        <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" @disabled($lines->isEmpty())>Issue Products</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    @endif

    {{-- View issue --}}
    @if($viewing)
    <div class="modal fade show d-block" tabindex="-1" style="background: rgba(0,0,0,0.5); overflow-y: auto;">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Issue {{ $viewing->reference }}</h5>
                    <button type="button" class="btn-close" wire:click="closeModal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <dl class="row mb-3">
                        <dt class="col-sm-3">Date</dt>
                        <dd class="col-sm-9">{{ $viewing->issue_date->format('Y-m-d') }}</dd>
                        <dt class="col-sm-3">Store</dt>
                        <dd class="col-sm-9">{{ $viewing->departmentStore->name ?? 'N/A' }}</dd>
                        <dt class="col-sm-3">Received By</dt>
                        <dd class="col-sm-9">{{ $viewing->employee?->getFullName() ?? 'N/A' }}</dd>
                        <dt class="col-sm-3">Department</dt>
                        <dd class="col-sm-9">{{ $viewing->department->name ?? 'N/A' }}</dd>
                        <dt class="col-sm-3">Issued By</dt>
                        <dd class="col-sm-9">{{ $viewing->issuedBy->full_name ?? 'N/A' }}</dd>
                        <dt class="col-sm-3">Remarks</dt>
                        <dd class="col-sm-9">{{ $viewing->remarks ?? '-' }}</dd>
                    </dl>
                    <table class="table table-sm table-bordered mb-0">
                        <thead class="table-light">
                            <tr><th>Product</th><th>Unit</th><th>Quantity Issued</th></tr>
                        </thead>
                        <tbody>
                            @foreach($viewing->items as $line)
                                <tr>
                                    <td>{{ $line->item->name ?? 'N/A' }}</td>
                                    <td>{{ $line->item->unit ?? '-' }}</td>
                                    <td>{{ $line->quantity }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" wire:click="closeModal">Close</button>
                </div>
            </div>
        </div>
    </div>
    @endif
</div>

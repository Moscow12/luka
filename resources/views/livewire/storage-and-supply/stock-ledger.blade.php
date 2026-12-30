<div>
    <div class="d-flex flex-md-row flex-column gap-2 justify-content-between align-items-md-center mb-4">
        <div>
            <h5 class="mb-1">Stock Ledger Report</h5>
            <p class="text-muted mb-0">Movement of products in and out of each store</p>
        </div>
        <button class="btn btn-success" wire:click="export" wire:loading.attr="disabled" wire:target="export" @disabled($movements->total() === 0)>
            <i class="fa-solid fa-file-excel me-1"></i> Export Excel
        </button>
    </div>

    <div class="card mb-4">
        <div class="card-body">
            <div class="row g-3 align-items-end">
                <div class="col-md-6">
                    <label class="form-label" for="ledger-item">Product</label>
                    @if($item)
                        <div class="input-group" wire:key="ledger-item-{{ $item->id }}">
                            <input type="text" id="ledger-item" class="form-control" value="{{ $item->name }}{{ $item->code ? ' ('.$item->code.')' : '' }}" readonly>
                            <button type="button" class="btn btn-outline-secondary" wire:click="clearItem">Clear</button>
                        </div>
                    @else
                        <div class="position-relative" wire:key="ledger-item-search">
                            <input type="search" id="ledger-item" class="form-control" autocomplete="off"
                                wire:model.live.debounce.300ms="itemSearch" placeholder="All products. Search name, code or barcode">
                            @if(filled(trim($itemSearch)))
                                <div class="list-group position-absolute w-100 shadow" style="z-index: 10; max-height: 260px; overflow-y: auto;">
                                    @forelse($itemResults as $product)
                                        <button type="button" class="list-group-item list-group-item-action" wire:key="result-{{ $product->id }}"
                                            wire:click="selectItem({{ Js::from((string) $product->id) }})">
                                            {{ $product->name }} <small class="text-muted">{{ $product->code }}</small>
                                        </button>
                                    @empty
                                        <div class="list-group-item text-muted">No products found</div>
                                    @endforelse
                                </div>
                            @endif
                        </div>
                    @endif
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="ledger-from">From</label>
                    <input type="date" id="ledger-from" class="form-control" wire:model.live="dateFrom">
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="ledger-to">To</label>
                    <input type="date" id="ledger-to" class="form-control" wire:model.live="dateTo">
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="ledger-store">Store</label>
                    <select id="ledger-store" class="form-select" wire:model.live="storeId">
                        <option value="">All Stores</option>
                        @foreach($stores as $store)
                            <option value="{{ $store->id }}">{{ $store->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="ledger-category">Category</label>
                    <select id="ledger-category" class="form-select" wire:model.live="categoryId" @disabled($item)>
                        <option value="">All Categories</option>
                        @foreach($categories as $category)
                            <option value="{{ $category->id }}">{{ $category->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="ledger-type">Movement</label>
                    <select id="ledger-type" class="form-select" wire:model.live="movementType">
                        <option value="">All Movements</option>
                        @foreach($types as $type)
                            <option value="{{ $type }}">{{ $this->typeLabel($type) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <button type="button" class="btn btn-light w-100" wire:click="resetFilters">
                        <i class="fa-solid fa-rotate-left me-1"></i> Reset
                    </button>
                </div>
            </div>
        </div>
    </div>

    @if($summary)
        <div class="row g-3 mb-4">
            @foreach(['Opening Balance' => [$summary['opening'], ''], 'Total In' => [$summary['in'], 'text-success'], 'Total Out' => [$summary['out'], 'text-danger'], 'Closing Balance' => [$summary['closing'], '']] as $label => [$value, $colour])
                <div class="col-6 col-md-3">
                    <div class="card h-100">
                        <div class="card-body py-3">
                            <small class="text-muted">{{ $label }}</small>
                            <h4 class="mb-0 {{ $colour }}">{{ number_format($value) }} <small class="text-muted fs-6">{{ $item?->unit }}</small></h4>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    <div class="card overflow-hidden">
        <div class="table-responsive">
            <table class="table text-nowrap mb-0 table-centered table-hover">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Product</th>
                        <th>Store</th>
                        <th>Movement</th>
                        <th class="text-end">Before</th>
                        <th class="text-end">In</th>
                        <th class="text-end">Out</th>
                        <th class="text-end">Balance</th>
                        <th>Recorded By</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($movements as $movement)
                        @php($issue = $issues->get($this->issueNumber($movement)))
                        <tr wire:key="movement-{{ $movement->id }}">
                            <td>{{ $movement->movement_date->format('Y-m-d') }}</td>
                            <td>
                                @if($item || ! $movement->item)
                                    {{ $movement->item->name ?? 'N/A' }}
                                @else
                                    <a href="#" wire:click.prevent="selectItem({{ Js::from((string) $movement->item_id) }})" title="Show this product only">{{ $movement->item->name }}</a>
                                @endif
                                <small class="text-muted d-block">{{ $movement->item?->code }}</small>
                            </td>
                            <td>{{ $movement->departmentStore->name ?? 'N/A' }}</td>
                            <td>
                                {{ $this->typeLabel($movement->movement_type) }}
                                @if($issue)
                                    <small class="text-muted d-block">{{ $issue->reference }} to {{ $issue->employee?->getFullName() ?? 'N/A' }}</small>
                                @endif
                            </td>
                            <td class="text-end">{{ number_format($movement->pre_balance) }}</td>
                            <td class="text-end text-success">{{ $movement->qty > 0 ? number_format($movement->qty) : '-' }}</td>
                            <td class="text-end text-danger">{{ $movement->qty < 0 ? number_format(-$movement->qty) : '-' }}</td>
                            <td class="text-end fw-semibold">{{ number_format($movement->post_balance) }}</td>
                            <td>{{ $movement->addedBy->full_name ?? 'N/A' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="text-center text-muted py-4">No stock movements for these filters.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($movements->hasPages())
            <div class="card-footer">{{ $movements->links() }}</div>
        @endif
    </div>
</div>

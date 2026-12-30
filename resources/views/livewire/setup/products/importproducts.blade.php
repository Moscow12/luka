<div>
    @if($show)
    <div class="modal fade show d-block" tabindex="-1" style="background: rgba(0,0,0,0.5); position: fixed; inset: 0; z-index: 1050; overflow-y: auto;">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-xl">
            <div class="modal-content">
                <div class="modal-header border-bottom">
                    <div>
                        <h5 class="modal-title mb-0">
                            <i class="fa-solid fa-file-import me-2 text-success"></i>
                            Import Products
                        </h5>
                        <small class="text-muted">
                            {{ $hasPreview ? 'Check the products below, then import them' : 'Upload an Excel or CSV file and preview it before importing' }}
                        </small>
                    </div>
                    <button type="button" class="btn-close" wire:click="close" aria-label="Close"></button>
                </div>

                <div class="modal-body">
                    @error('file')
                        <div class="alert alert-danger" role="alert">
                            <i class="fa-solid fa-circle-exclamation me-2"></i>{{ $message }}
                        </div>
                    @enderror

                    @if(!$hasPreview)
                        {{-- Upload --}}
                        <div class="mb-4">
                            <label class="form-label" for="product-import-file">Product file</label>
                            <input type="file" id="product-import-file" class="form-control"
                                wire:model="file" accept=".xlsx,.xls,.csv">
                            <div class="form-text">Excel (.xlsx, .xls) or CSV, up to 5 MB and {{ number_format($maxRows) }} products.</div>
                            <div wire:loading wire:target="file" class="text-muted mt-2">
                                <span class="spinner-border spinner-border-sm me-1"></span> Reading file...
                            </div>
                        </div>

                        {{-- Template --}}
                        <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center mb-3 gap-2">
                            <div>
                                <h6 class="mb-1">Upload template</h6>
                                <p class="text-muted mb-0">The first row must hold these column names. Only name and category are required.</p>
                            </div>
                            <button type="button" class="btn btn-outline-success btn-sm text-nowrap"
                                wire:click="downloadTemplate" wire:loading.attr="disabled" wire:target="downloadTemplate">
                                <i class="fa-solid fa-download me-1"></i> Download Template
                            </button>
                        </div>
                        <div class="table-responsive border rounded">
                            <table class="table table-sm mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th class="ps-3">Column</th>
                                        <th>Required</th>
                                        <th>Accepted values</th>
                                        <th>Example</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($columns as $name => $column)
                                    <tr>
                                        <td class="ps-3"><code>{{ $name }}</code></td>
                                        <td>
                                            @if($column['required'])
                                                <span class="badge bg-danger-subtle text-danger">Required</span>
                                            @else
                                                <span class="text-muted">Optional</span>
                                            @endif
                                        </td>
                                        <td>{{ $column['help'] }}</td>
                                        <td class="text-muted">{{ $column['example'] }}</td>
                                    </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @else
                        {{-- Preview --}}
                        <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center mb-3 gap-2">
                            <div class="btn-group btn-group-sm" role="group" aria-label="Filter preview">
                                @foreach(['all' => ['All', $totalCount], 'valid' => ['Ready', $validCount], 'invalid' => ['With errors', $invalidCount]] as $key => [$label, $count])
                                <button type="button" class="btn {{ $filter === $key ? 'btn-primary' : 'btn-outline-primary' }}"
                                    wire:click="$set('filter', '{{ $key }}')">
                                    {{ $label }} ({{ $count }})
                                </button>
                                @endforeach
                            </div>
                            <button type="button" class="btn btn-light btn-sm" wire:click="clearFile">
                                <i class="fa-solid fa-rotate-left me-1"></i> Choose another file
                            </button>
                        </div>

                        @if($invalidCount > 0)
                        <div class="alert alert-warning py-2" role="alert">
                            Rows with errors are skipped. To include them, correct the file and upload it again.
                        </div>
                        @endif

                        <div class="table-responsive border rounded">
                            <table class="table table-sm table-hover align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th class="ps-3">Row</th>
                                        <th style="min-width: 240px;">Result</th>
                                        @foreach($columns as $name => $column)
                                        <th class="text-nowrap">{{ Str::headline($name) }}</th>
                                        @endforeach
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($rows as $row)
                                    <tr wire:key="import-row-{{ $row['row'] }}" class="{{ $row['errors'] ? 'table-danger' : '' }}">
                                        <td class="ps-3">{{ $row['row'] }}</td>
                                        <td>
                                            @if(!$row['errors'])
                                                <span class="badge bg-success">Ready</span>
                                            @endif
                                            @foreach($row['errors'] as $error)
                                                <small class="text-danger d-block">{{ $error }}</small>
                                            @endforeach
                                            @foreach($row['warnings'] as $warning)
                                                <small class="text-muted d-block"><i class="fa-solid fa-triangle-exclamation me-1"></i>{{ $warning }}</small>
                                            @endforeach
                                        </td>
                                        @foreach(array_keys($columns) as $name)
                                        @php($value = $row['data'][$name])
                                        <td class="{{ $name === 'description' ? '' : 'text-nowrap' }}">{{ is_bool($value) ? ($value ? 'Yes' : 'No') : ($value ?? '-') }}</td>
                                        @endforeach
                                    </tr>
                                    @empty
                                    <tr>
                                        <td colspan="{{ count($columns) + 2 }}" class="text-center text-muted py-4">No rows to show</td>
                                    </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>

                        @if($lastPage > 1)
                        <div class="d-flex justify-content-between align-items-center mt-3">
                            <button type="button" class="btn btn-light btn-sm" wire:click="$set('page', {{ $page - 1 }})" @disabled($page <= 1)>Previous</button>
                            <span class="text-muted">Page {{ $page }} of {{ $lastPage }}</span>
                            <button type="button" class="btn btn-light btn-sm" wire:click="$set('page', {{ $page + 1 }})" @disabled($page >= $lastPage)>Next</button>
                        </div>
                        @endif
                    @endif
                </div>

                <div class="modal-footer border-top">
                    <button type="button" class="btn btn-light" wire:click="close">
                        <i class="fa-solid fa-times me-1"></i> Cancel
                    </button>
                    @if($hasPreview)
                    <button type="button" class="btn btn-success" wire:click="import"
                        wire:loading.attr="disabled" @disabled($validCount === 0)>
                        <span wire:loading.remove wire:target="import">
                            <i class="fa-solid fa-check me-1"></i>
                            Import {{ $validCount }} {{ Str::plural('Product', $validCount) }}
                        </span>
                        <span wire:loading wire:target="import">
                            <span class="spinner-border spinner-border-sm me-1"></span>
                            Importing...
                        </span>
                    </button>
                    @endif
                </div>
            </div>
        </div>
    </div>
    @endif
</div>

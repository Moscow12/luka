<div class="custom-container">
    <style>
        .attendance-report-table th, .attendance-report-table td { padding-left: .6rem; padding-right: .6rem; }
        .attendance-report-table th { white-space: normal; vertical-align: bottom; }
    </style>
    <x-pages.breadcrumn title="ATTENDANCE REPORT" :breadcrumbs="[
        ['label' => 'Home', 'url' => route('dashboard')],
        ['label' => 'Human Resources', 'url' => route('hr.index')],
        ['label' => 'Attendance Report', 'url' => '#'],
    ]">
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-outline-success" wire:click="exportExcel" wire:loading.attr="disabled" @disabled($periodError)>
                <i class="fa-solid fa-file-excel me-1" wire:loading.remove wire:target="exportExcel"></i>
                <span class="spinner-border spinner-border-sm me-1" wire:loading wire:target="exportExcel"></span> Excel
            </button>
            <button type="button" class="btn btn-outline-danger" wire:click="exportPdf" wire:loading.attr="disabled" @disabled($periodError)>
                <i class="fa-solid fa-file-pdf me-1" wire:loading.remove wire:target="exportPdf"></i>
                <span class="spinner-border spinner-border-sm me-1" wire:loading wire:target="exportPdf"></span> PDF
            </button>
        </div>
    </x-pages.breadcrumn>

    {{-- Filters --}}
    <div class="card card-lg mb-4">
        <div class="card-body">
            <div class="row g-3 align-items-end">
                <div class="col-6 col-lg-3">
                    <label for="ar-from" class="form-label">From date</label>
                    <input id="ar-from" type="date" class="form-control" wire:model.live="dateFrom" max="{{ now()->toDateString() }}">
                </div>
                <div class="col-6 col-lg-3">
                    <label for="ar-to" class="form-label">To date</label>
                    <input id="ar-to" type="date" class="form-control" wire:model.live="dateTo" max="{{ now()->toDateString() }}">
                </div>
                <div class="col-12 col-lg-6">
                    <label for="ar-search" class="form-label">Search</label>
                    <input id="ar-search" type="search" class="form-control" wire:model.live.debounce.400ms="search" placeholder="Name or fingerprint ID">
                </div>
                <div class="col-12 col-md-4 col-lg-3">
                    <label for="ar-department" class="form-label">Department</label>
                    <select id="ar-department" class="form-select" wire:model.live="department">
                        <option value="">All departments</option>
                        @foreach($departments as $item)
                            <option value="{{ $item->id }}">{{ $item->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-4 col-lg-3">
                    <label for="ar-designation" class="form-label">Designation</label>
                    <select id="ar-designation" class="form-select" wire:model.live="designation">
                        <option value="">All designations</option>
                        @foreach($designations as $item)
                            <option value="{{ $item->id }}">{{ $item->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-4 col-lg-3">
                    <label for="ar-title" class="form-label">Title</label>
                    <select id="ar-title" class="form-select" wire:model.live="title">
                        <option value="">All titles</option>
                        @foreach($titles as $item)
                            <option value="{{ $item->id }}">{{ $item->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-lg-3">
                    <button type="button" class="btn btn-outline-secondary w-100" wire:click="clearFilters">
                        <i class="fa-solid fa-rotate-left me-1"></i> Reset
                    </button>
                </div>
            </div>
        </div>
    </div>

    @if($periodError)
        <div class="alert alert-danger">{{ $periodError }}</div>
    @else
        @if($summary['days_without_data'])
            <div class="alert alert-warning">
                {{ $summary['days_without_data'] }} of {{ $summary['days_in_period'] }} days in this period have no check-in data from anyone, so they are not counted as absent.
                @if($lastPunchDate)
                    The latest check-in data is from {{ \Carbon\Carbon::parse($lastPunchDate)->format('d M Y') }}.
                @endif
            </div>
        @endif
        @if($summary['unlinked'])
            <div class="alert alert-info">
                {{ $summary['unlinked'] }} of {{ $summary['staff'] }} staff have no valid fingerprint ID on their profile, so only their leave can be calculated. They are listed last.
            </div>
        @endif

        {{-- Summary --}}
        <div class="row g-3 mb-4">
            @foreach([
                ['Average attendance', $summary['avg_percent'] === null ? '–' : $summary['avg_percent'].'%'],
                ['Average hours / day', $summary['avg_hours'] ?? '–'],
                ['Hours attended', number_format($summary['hours'], 1)],
                ['Late', number_format($summary['late'])],
                ['Absent days', number_format($summary['absent'])],
                ['Leave days', number_format($summary['leave'])],
            ] as [$label, $value])
                <div class="col-6 col-md-4 col-xl-2">
                    <div class="card h-100">
                        <div class="card-body">
                            <div class="text-muted small">{{ $label }}</div>
                            <div class="h3 mb-0">{{ $value }}</div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="card card-lg">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0">{{ $staff->total() }} staff</h5>
                <select class="form-select form-select-sm w-auto" wire:model.live="perPage" aria-label="Rows per page">
                    <option value="25">25 per page</option>
                    <option value="50">50 per page</option>
                    <option value="100">100 per page</option>
                </select>
            </div>
            <div class="table-responsive" wire:loading.class="opacity-50">
                <table class="table table-hover align-middle mb-0 attendance-report-table">
                    <thead class="table-light">
                        <tr>
                            <th>#</th>
                            <th>Full name</th>
                            <th>Fingerprint ID</th>
                            <th>Phone number</th>
                            <th class="text-end">Days attended</th>
                            <th class="text-end">Hours attended</th>
                            <th class="text-end">Late</th>
                            <th class="text-end">Absent</th>
                            <th class="text-end">On leave</th>
                            <th class="text-end" title="Scheduled days attended ÷ scheduled days, excluding leave">Days attended %</th>
                            <th class="text-end" title="Hours attended ÷ days with both a clock-in and a clock-out">Average hours / day</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($staff as $row)
                            <tr wire:key="staff-{{ $row['id'] }}">
                                <td>{{ $staff->firstItem() + $loop->index }}</td>
                                <td>
                                    <div class="fw-semibold">{{ $row['name'] }}</div>
                                    <small class="text-muted">{{ collect([$row['department'], $row['designation'], $row['title']])->filter()->unique()->join(' · ') }}</small>
                                    <small class="d-block text-muted">{{ \App\Exports\AttendanceReportExport::counts($row['shifts']) }}</small>
                                </td>
                                <td>{{ $row['fpid'] ?? '–' }}</td>
                                <td>{{ $row['phone'] ?: '–' }}</td>
                                <td class="text-end">
                                    {{ $row['days_attended'] ?? '–' }}
                                    @if($row['incomplete'])
                                        <small class="d-block text-muted">{{ $row['incomplete'] }} without in or out</small>
                                    @endif
                                </td>
                                <td class="text-end">{{ $row['hours'] === null ? '–' : number_format($row['hours'], 1) }}</td>
                                <td class="text-end">{{ $row['late'] ?? '–' }}</td>
                                <td class="text-end">{{ $row['absent'] ?? '–' }}</td>
                                <td class="text-end">
                                    {{ $row['leave'] }}
                                    @foreach($row['leave_types'] as $type => $days)
                                        <small class="d-block text-muted">{{ $type }}: {{ $days }}</small>
                                    @endforeach
                                </td>
                                <td class="text-end">
                                    @if($row['percent'] === null)
                                        –
                                    @else
                                        <span class="badge {{ $row['percent'] >= 90 ? 'bg-success' : ($row['percent'] >= 60 ? 'bg-warning text-dark' : 'bg-danger') }}">{{ $row['percent'] }}%</span>
                                    @endif
                                </td>
                                <td class="text-end">{{ $row['avg_hours'] ?? '–' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="11" class="text-center text-muted py-5">No staff match these filters.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($staff->hasPages())
                <div class="card-footer">{{ $staff->links() }}</div>
            @endif
        </div>
    @endif
</div>

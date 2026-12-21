<div>
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-4">
        <div>
            <h4 class="mb-1"><i class="fa-solid fa-ranking-star text-warning me-2"></i>Employee of the Year – Results</h4>
            <p class="text-muted small mb-0">Nominees ranked by <strong>average weighted score per ballot</strong> (out of {{ $campaign?->maxTotal() ?? 100 }}). Criterion columns show the average rating (1–5). Equal averages share a rank and are marked as a tie.</p>
        </div>
        <div class="d-flex gap-2 align-items-center">
            @if($campaigns->isNotEmpty())
                <select class="form-select form-select-sm" style="min-width: 240px;" wire:model.live="campaignId" aria-label="Campaign">
                    @foreach($campaigns as $c)
                        <option value="{{ $c->id }}">{{ $c->title }} ({{ ucfirst($c->status) }})</option>
                    @endforeach
                </select>
            @endif
            @if($campaign && $released && $ranking->isNotEmpty())
                <button class="btn btn-outline-success btn-sm text-nowrap" wire:click="export"><i class="fa-solid fa-file-csv me-1"></i>Export</button>
            @endif
        </div>
    </div>

    @if(! $campaign)
        <div class="card shadow-sm"><div class="card-body text-center text-muted py-5">No campaign has opened voting yet.</div></div>
    @elseif(! $released)
        <div class="card shadow-sm">
            <div class="card-body text-center py-5">
                <i class="fa-solid fa-hourglass-half fa-2x text-muted mb-3"></i>
                <p class="mb-1">Results for <strong>{{ $campaign->title }}</strong> are released on {{ \App\Support\StaffAward\LocalTime::show($campaign->results_visible_at, 'd M Y, H:i') }}.</p>
                <p class="small text-muted mb-0">{{ $totalBallots }} ballot(s) received so far.</p>
            </div>
        </div>
    @else
        @php($leader = $ranking->first(fn ($r) => $r['rank'] === 1))
        <div class="row g-3 mb-3">
            <div class="col-md-4">
                <div class="card shadow-sm h-100">
                    <div class="card-body">
                        <div class="small text-muted">Ballots received</div>
                        <div class="fs-3 fw-semibold">{{ $totalBallots }}</div>
                        <div class="small text-muted">Status: {{ ucfirst($campaign->status) }}{{ $campaign->status === 'open' ? ' — results may still change' : '' }}</div>
                    </div>
                </div>
            </div>
            <div class="col-md-8">
                <div class="card shadow-sm h-100 border-warning">
                    <div class="card-body d-flex align-items-center gap-3">
                        <i class="fa-solid fa-trophy fa-2x text-warning"></i>
                        <div>
                            <div class="small text-muted">Current leader{{ $leader && $leader['tied'] ? 's (tie)' : '' }}</div>
                            @if($leader)
                                @foreach($ranking->filter(fn ($r) => $r['rank'] === 1) as $top)
                                    <div class="fw-semibold fs-5">{{ $top['nominee']->display_name_snapshot }}
                                        <span class="small text-muted fw-normal">· {{ $top['nominee']->department_snapshot }}</span></div>
                                @endforeach
                                <div class="small">Average {{ number_format($leader['average'], 2) }} / {{ $campaign->maxTotal() }} from {{ $leader['ballots'] }} ballot(s)</div>
                            @else
                                <div class="text-muted">No ballots yet.</div>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card shadow-sm">
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 70px;">Rank</th>
                            <th>Nominee</th>
                            <th class="text-center">Ballots</th>
                            <th class="text-center">Total points</th>
                            <th style="min-width: 180px;">Average score</th>
                            @foreach($campaign->criteria as $c)
                                <th class="text-center small" title="{{ $c->criterion_text }} (weight {{ $c->max_score }})">K{{ $c->sequence }}<br><span class="text-muted fw-normal">/5</span></th>
                            @endforeach
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($ranking as $row)
                            @php($n = $row['nominee'])
                            <tr wire:key="r-{{ $n->id }}" class="{{ $row['rank'] === 1 ? 'table-warning' : '' }}">
                                <td class="fw-semibold">
                                    @if($row['rank'])
                                        @if($row['rank'] <= 3)
                                            <i class="fa-solid fa-medal {{ [1 => 'text-warning', 2 => 'text-secondary', 3 => 'text-danger-emphasis'][$row['rank']] }}"></i>
                                        @endif
                                        {{ $row['rank'] }}
                                        @if($row['tied'])<span class="badge bg-info-subtle text-info-emphasis ms-1">Tie</span>@endif
                                    @else
                                        <span class="text-muted">—</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="fw-semibold">{{ $n->display_name_snapshot }}</div>
                                    <div class="small text-muted">{{ $n->department_snapshot ?? '—' }}</div>
                                </td>
                                <td class="text-center">{{ $row['ballots'] }}</td>
                                <td class="text-center">{{ number_format($row['total_points'], 2) }}</td>
                                <td>
                                    @if($row['ballots'])
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="fw-semibold">{{ number_format($row['average'], 2) }}</span>
                                            <div class="progress flex-grow-1" style="height: 6px;">
                                                <div class="progress-bar bg-success" style="width: {{ $campaign->maxTotal() ? $row['average'] / $campaign->maxTotal() * 100 : 0 }}%"></div>
                                            </div>
                                        </div>
                                    @else
                                        <span class="text-muted small">No votes</span>
                                    @endif
                                </td>
                                @foreach($campaign->criteria as $c)
                                    <td class="text-center small">{{ isset($row['criteria'][$c->id]) ? number_format($row['criteria'][$c->id], 1) : '—' }}</td>
                                @endforeach
                                <td class="text-end">
                                    @if($row['ballots'])
                                        <button class="btn btn-sm btn-outline-secondary" wire:click="toggleNominee({{ Js::from($n->id) }})" title="Show individual ballots">
                                            <i class="fa-solid fa-chevron-{{ $expandedNomineeId === $n->id ? 'up' : 'down' }}"></i>
                                        </button>
                                    @endif
                                </td>
                            </tr>
                            @if($expandedNomineeId === $n->id)
                                <tr wire:key="d-{{ $n->id }}">
                                    <td></td>
                                    <td colspan="{{ 5 + $campaign->criteria->count() }}" class="bg-light">
                                        <div class="small text-muted mb-2"><i class="fa-solid fa-user-secret me-1"></i>Individual ballots, highest first. K columns are the 1–5 ratings given. Voter identities are not shown.</div>
                                        <table class="table table-sm table-bordered bg-white mb-0">
                                            <thead>
                                                <tr>
                                                    <th class="text-center" style="width: 70px;">Score</th>
                                                    @foreach($campaign->criteria as $c)<th class="text-center small">K{{ $c->sequence }}</th>@endforeach
                                                    <th>Reason</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach($ballots as $b)
                                                    @php($byCriterion = $b->scores->keyBy('criterion_id'))
                                                    <tr wire:key="b-{{ $b->id }}">
                                                        <td class="text-center fw-semibold">{{ number_format($b->total_score, 2) }}</td>
                                                        @foreach($campaign->criteria as $c)<td class="text-center small" title="{{ isset($byCriterion[$c->id]) ? number_format($byCriterion[$c->id]->weighted_score, 2).' marks' : '' }}">{{ $byCriterion[$c->id]->rating ?? '—' }}</td>@endforeach
                                                        <td class="small" style="white-space: pre-line;">{{ $b->reason }}</td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </td>
                                </tr>
                            @endif
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="card-footer bg-white small text-muted">
                @foreach($campaign->criteria as $c)
                    <span class="me-3"><strong>K{{ $c->sequence }}</strong> {{ $c->criterion_text }} (uzito {{ $c->max_score }})</span>
                @endforeach
            </div>
        </div>
    @endif
</div>

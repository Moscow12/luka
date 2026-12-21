<div>
    @php
        $statusBadge = ['draft' => 'secondary', 'open' => 'success', 'paused' => 'warning', 'closed' => 'dark', 'cancelled' => 'danger'];
    @endphp

    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-4">
        <div>
            <h4 class="mb-1"><i class="fa-solid fa-award text-warning me-2"></i>Employee of the Year – Campaigns</h4>
            <p class="text-muted small mb-0">Set up the vote, choose nominees, then open and close voting. Criteria and nominees lock once voting opens.</p>
        </div>
        <button class="btn btn-primary btn-sm" wire:click="openCampaignModal">
            <i class="fa-solid fa-plus me-1"></i>New Campaign
        </button>
    </div>

    @if(session()->has('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="fa-solid fa-circle-check me-1"></i>{{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif
    @if(session()->has('error'))
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="fa-solid fa-circle-exclamation me-1"></i>{{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    <div class="row g-3">
        {{-- Campaign list --}}
        <div class="col-lg-4">
            <div class="card shadow-sm">
                <div class="card-header bg-white fw-semibold">Campaigns</div>
                <div class="list-group list-group-flush">
                    @forelse($campaigns as $c)
                        <button type="button" wire:key="c-{{ $c->id }}" wire:click="selectCampaign({{ Js::from($c->id) }})"
                                class="list-group-item list-group-item-action {{ $campaign?->id === $c->id ? 'active' : '' }}">
                            <div class="d-flex justify-content-between align-items-start">
                                <span class="fw-semibold">{{ $c->title }}</span>
                                <span class="badge bg-{{ $statusBadge[$c->status] }}">{{ ucfirst($c->status) }}</span>
                            </div>
                            <div class="small {{ $campaign?->id === $c->id ? '' : 'text-muted' }}">
                                {{ \App\Support\StaffAward\LocalTime::show($c->starts_at, 'd M Y') }} – {{ \App\Support\StaffAward\LocalTime::show($c->ends_at, 'd M Y') }} · {{ $c->nominees_count }} nominees · {{ $c->ballots_count }} ballots
                            </div>
                        </button>
                    @empty
                        <div class="list-group-item text-muted small">No campaigns yet.</div>
                    @endforelse
                </div>
            </div>
        </div>

        <div class="col-lg-8">
            @if($campaign)
                {{-- Summary + lifecycle --}}
                <div class="card shadow-sm mb-3">
                    <div class="card-body">
                        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                            <div>
                                <h5 class="mb-1">{{ $campaign->title }} <span class="badge bg-{{ $statusBadge[$campaign->status] }} align-middle">{{ ucfirst($campaign->status) }}</span></h5>
                                <div class="small text-muted">
                                    Voting: {{ \App\Support\StaffAward\LocalTime::show($campaign->starts_at, 'd M Y H:i') }} – {{ \App\Support\StaffAward\LocalTime::show($campaign->ends_at, 'd M Y H:i') }}<br>
                                    Results visible: {{ $campaign->results_visible_at ? \App\Support\StaffAward\LocalTime::show($campaign->results_visible_at, 'd M Y H:i') : 'immediately to authorized management' }}<br>
                                    Self-voting: {{ $campaign->allow_self_voting ? 'allowed' : 'not allowed' }}
                                </div>
                            </div>
                            <div class="d-flex flex-wrap gap-1">
                                @unless(in_array($campaign->status, ['closed', 'cancelled']))
                                    <button class="btn btn-outline-secondary btn-sm" wire:click="openCampaignModal({{ Js::from($campaign->id) }})"><i class="fa-solid fa-pen"></i> Edit</button>
                                @endunless
                                @if($campaign->status === 'draft')
                                    <button class="btn btn-success btn-sm" wire:click="changeStatus('open')" wire:confirm="Open voting? Criteria and nominees will be locked."><i class="fa-solid fa-play"></i> Open voting</button>
                                @elseif($campaign->status === 'open')
                                    <button class="btn btn-warning btn-sm" wire:click="changeStatus('paused')"><i class="fa-solid fa-pause"></i> Pause</button>
                                @elseif($campaign->status === 'paused')
                                    <button class="btn btn-success btn-sm" wire:click="changeStatus('open')"><i class="fa-solid fa-play"></i> Resume</button>
                                @endif
                                @if(in_array($campaign->status, ['open', 'paused']))
                                    <button class="btn btn-dark btn-sm" wire:click="changeStatus('closed')" wire:confirm="Close voting? No more ballots will be accepted."><i class="fa-solid fa-lock"></i> Close</button>
                                @endif
                                @if(in_array($campaign->status, ['draft', 'open', 'paused']))
                                    <button class="btn btn-outline-danger btn-sm" wire:click="changeStatus('cancelled')" wire:confirm="Cancel this campaign? It will be void, but its records are kept."><i class="fa-solid fa-ban"></i> Cancel</button>
                                @endif
                                @if($campaign->isEditable())
                                    <button class="btn btn-outline-danger btn-sm" wire:click="deleteCampaign({{ Js::from($campaign->id) }})" wire:confirm="Delete this draft campaign?"><i class="fa-solid fa-trash"></i></button>
                                @endif
                            </div>
                        </div>

                        @if($campaign->status !== 'draft')
                            <hr>
                            <div class="d-flex justify-content-between small mb-1">
                                <span>Participation</span>
                                <span><strong>{{ $participation['ballots'] }}</strong> of {{ $participation['eligible'] }} eligible staff ({{ $participation['percent'] }}%)</span>
                            </div>
                            <div class="progress" style="height: 8px;" role="progressbar" aria-valuenow="{{ $participation['percent'] }}" aria-valuemin="0" aria-valuemax="100">
                                <div class="progress-bar" style="width: {{ min(100, $participation['percent']) }}%"></div>
                            </div>
                        @endif
                    </div>
                </div>

                {{-- Nominees --}}
                <div class="card shadow-sm mb-3">
                    <div class="card-header bg-white fw-semibold d-flex justify-content-between">
                        <span>Nominees ({{ $nominees->where('status', 'active')->count() }} active)</span>
                        @unless($campaign->isEditable())<span class="small text-muted"><i class="fa-solid fa-lock me-1"></i>Locked</span>@endunless
                    </div>
                    <div class="card-body">
                        @if($campaign->isEditable())
                            <div class="position-relative mb-3">
                                <input type="search" class="form-control" wire:model.live.debounce.300ms="staffSearch" placeholder="Search active staff by name or employee no. to nominate...">
                                @if($candidates->isNotEmpty())
                                    <div class="list-group position-absolute w-100 shadow" style="z-index: 10;">
                                        @foreach($candidates as $emp)
                                            <button type="button" class="list-group-item list-group-item-action" wire:key="cand-{{ $emp->id }}" wire:click="addNominee({{ Js::from($emp->id) }})">
                                                <i class="fa-solid fa-plus text-primary me-1"></i>
                                                {{ trim($emp->first_name.' '.$emp->middle_name.' '.$emp->last_name) }}
                                                <span class="small text-muted">· {{ $emp->department?->name }} {{ $emp->employee_no ? '· '.$emp->employee_no : '' }}</span>
                                            </button>
                                        @endforeach
                                    </div>
                                @elseif(strlen(trim($staffSearch)) >= 2)
                                    <div class="small text-muted mt-1">No matching active staff (or already nominated).</div>
                                @endif
                            </div>
                        @endif

                        <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0">
                                <thead class="table-light"><tr><th>Name</th><th>Department</th><th>Status</th>@if($campaign->isEditable())<th class="text-end"></th>@endif</tr></thead>
                                <tbody>
                                    @forelse($nominees as $n)
                                        <tr wire:key="n-{{ $n->id }}">
                                            <td>{{ $n->display_name_snapshot }}</td>
                                            <td class="small">{{ $n->department_snapshot ?? '—' }}</td>
                                            <td><span class="badge bg-{{ $n->status === 'active' ? 'success' : 'secondary' }}">{{ ucfirst($n->status) }}</span></td>
                                            @if($campaign->isEditable())
                                                <td class="text-end">
                                                    <div class="btn-group btn-group-sm">
                                                        <button class="btn btn-outline-secondary" wire:click="toggleNominee({{ Js::from($n->id) }})">{{ $n->status === 'active' ? 'Disable' : 'Enable' }}</button>
                                                        <button class="btn btn-outline-danger" wire:click="removeNominee({{ Js::from($n->id) }})" title="Remove"><i class="fa-solid fa-xmark"></i></button>
                                                    </div>
                                                </td>
                                            @endif
                                        </tr>
                                    @empty
                                        <tr><td colspan="4" class="text-muted small text-center py-3">No nominees yet. Search above to add staff.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                {{-- Criteria --}}
                @php($editable = $campaign->isEditable())
                <div class="card shadow-sm mb-3">
                    <div class="card-header bg-white fw-semibold d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <span>Assessment criteria ({{ count($criteriaForm) }})</span>
                        <div class="d-flex align-items-center gap-2">
                            <span class="badge {{ $criteriaTotal === 100 ? 'bg-success' : 'bg-danger' }}">Total {{ $criteriaTotal }} / 100</span>
                            @if($editable)
                                <button type="button" class="btn btn-outline-secondary btn-sm" wire:click="resetCriteria"
                                        wire:confirm="Replace all criteria with the approved seven-question questionnaire?">
                                    <i class="fa-solid fa-rotate-left me-1"></i>Reset to approved
                                </button>
                            @else
                                <span class="small text-muted fw-normal"><i class="fa-solid fa-lock me-1"></i>Locked</span>
                            @endif
                        </div>
                    </div>
                    <div class="card-body">
                        @if($editable && $criteriaTotal !== 100)
                            <div class="alert alert-warning py-2 small"><i class="fa-solid fa-triangle-exclamation me-1"></i>Weights must add up to exactly 100 before voting can open.</div>
                        @endif
                        <form wire:submit="saveCriteria">
                            <div class="table-responsive">
                            <table class="table table-sm align-middle mb-2">
                                <thead class="table-light">
                                    <tr>
                                        <th style="width: 40px;">Na.</th>
                                        <th>Kigezo cha tathmini</th>
                                        <th style="width: 110px;">Uzito (weight)</th>
                                        @if($editable)<th style="width: 120px;"></th>@endif
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($campaign->criteria as $c)
                                        <tr wire:key="crit-{{ $c->id }}">
                                            <td>{{ $c->sequence }}</td>
                                            @if($editable)
                                                <td>
                                                    <input type="text" class="form-control form-control-sm @error('criteriaForm.'.$c->id.'.text') is-invalid @enderror" wire:model="criteriaForm.{{ $c->id }}.text" aria-label="Criterion {{ $c->sequence }}">
                                                    @error('criteriaForm.'.$c->id.'.text') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                                </td>
                                                <td>
                                                    <input type="number" min="1" max="100" class="form-control form-control-sm @error('criteriaForm.'.$c->id.'.max') is-invalid @enderror" wire:model.live.debounce.300ms="criteriaForm.{{ $c->id }}.max" aria-label="Weight {{ $c->sequence }}">
                                                    @error('criteriaForm.'.$c->id.'.max') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                                </td>
                                                <td class="text-end">
                                                    <div class="btn-group btn-group-sm">
                                                        <button type="button" class="btn btn-outline-secondary" wire:click="moveCriterion({{ Js::from($c->id) }}, 'up')" @disabled($loop->first) title="Move up"><i class="fa-solid fa-arrow-up"></i></button>
                                                        <button type="button" class="btn btn-outline-secondary" wire:click="moveCriterion({{ Js::from($c->id) }}, 'down')" @disabled($loop->last) title="Move down"><i class="fa-solid fa-arrow-down"></i></button>
                                                        <button type="button" class="btn btn-outline-danger" wire:click="removeCriterion({{ Js::from($c->id) }})" wire:confirm="Remove this criterion?" title="Remove"><i class="fa-solid fa-trash"></i></button>
                                                    </div>
                                                </td>
                                            @else
                                                <td>{{ $c->criterion_text }}</td>
                                                <td class="fw-semibold">{{ $c->max_score }}</td>
                                            @endif
                                        </tr>
                                    @empty
                                        <tr><td colspan="4" class="text-muted small text-center py-3">No criteria. Add one below or reset to the approved questionnaire.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                            </div>
                            @if($editable && $campaign->criteria->isNotEmpty())
                                <div class="text-end mb-3"><button type="submit" class="btn btn-outline-primary btn-sm"><i class="fa-solid fa-floppy-disk me-1"></i>Save changes</button></div>
                            @endif
                        </form>

                        @if($editable)
                            <form wire:submit="addCriterion" class="border-top pt-3">
                                <div class="small fw-semibold mb-2">Add criterion</div>
                                <div class="row g-2 align-items-start">
                                    <div class="col-md-8">
                                        <input type="text" class="form-control form-control-sm @error('newCriterionText') is-invalid @enderror" wire:model="newCriterionText" placeholder="Kigezo kipya cha tathmini..." aria-label="New criterion">
                                        @error('newCriterionText') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                    </div>
                                    <div class="col-6 col-md-2">
                                        <input type="number" min="1" max="100" class="form-control form-control-sm @error('newCriterionMax') is-invalid @enderror" wire:model="newCriterionMax" placeholder="Weight" aria-label="New criterion weight">
                                        @error('newCriterionMax') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                    </div>
                                    <div class="col-6 col-md-2 d-grid">
                                        <button type="submit" class="btn btn-primary btn-sm"><i class="fa-solid fa-plus me-1"></i>Add</button>
                                    </div>
                                </div>
                            </form>
                        @endif
                    </div>
                </div>
            @else
                <div class="card shadow-sm"><div class="card-body text-center text-muted py-5">Create a campaign to get started.</div></div>
            @endif
        </div>
    </div>

    {{-- Campaign modal --}}
    @if($showCampaignModal)
        <div class="modal fade show d-block" tabindex="-1" style="background: rgba(0,0,0,0.5);">
            <div class="modal-dialog modal-lg">
                <form class="modal-content" wire:submit="saveCampaign">
                    <div class="modal-header">
                        <h5 class="modal-title">{{ $editingId ? 'Edit Campaign' : 'New Campaign' }}</h5>
                        <button type="button" class="btn-close" wire:click="$set('showCampaignModal', false)"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Title <span class="text-danger">*</span></label>
                            <input type="text" class="form-control @error('title') is-invalid @enderror" wire:model="title">
                            @error('title') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Instructions shown to voters</label>
                            <textarea class="form-control" rows="3" wire:model="instructions"></textarea>
                        </div>
                        <div class="row g-3 mb-3">
                            <div class="col-md-4">
                                <label class="form-label">Voting starts <span class="text-danger">*</span></label>
                                <input type="datetime-local" class="form-control @error('startsAt') is-invalid @enderror" wire:model="startsAt">
                                @error('startsAt') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Voting ends <span class="text-danger">*</span></label>
                                <input type="datetime-local" class="form-control @error('endsAt') is-invalid @enderror" wire:model="endsAt">
                                @error('endsAt') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Results visible from</label>
                                <input type="datetime-local" class="form-control @error('resultsVisibleAt') is-invalid @enderror" wire:model="resultsVisibleAt">
                                <div class="form-text">Blank = management with results access can see live scores.</div>
                                @error('resultsVisibleAt') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                        </div>
                        <div class="form-text mt-n2 mb-3"><i class="fa-regular fa-clock me-1"></i>All times are local time ({{ \App\Support\StaffAward\LocalTime::zone() }}).</div>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="allowSelfVoting" wire:model="allowSelfVoting"
                                   @disabled($editingId && $campaign && ! $campaign->isEditable())>
                            <label class="form-check-label" for="allowSelfVoting">Allow staff to vote for themselves (not recommended)</label>
                        </div>
                        @unless($editingId)
                            <div class="alert alert-info small mt-3 mb-0"><i class="fa-solid fa-circle-info me-1"></i>The seven approved criteria (weights total 100) are added automatically. Voters rate each 1–5; marks = (rating ÷ 5) × weight.</div>
                        @endunless
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" wire:click="$set('showCampaignModal', false)">Cancel</button>
                        <button type="submit" class="btn btn-primary">{{ $editingId ? 'Update' : 'Create draft' }}</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>

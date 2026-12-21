<div>
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-4">
        <div>
            <h4 class="mb-1"><i class="fa-solid fa-award text-warning me-2"></i>Kura ya Mtumishi Bora wa Mwaka</h4>
            <p class="text-muted small mb-0">Employee of the Year vote. One ballot per staff member per campaign.</p>
        </div>
        @if($campaigns->count() > 1)
            <div style="min-width: 260px;">
                <select class="form-select form-select-sm" wire:model.live="campaignId" aria-label="Campaign">
                    @foreach($campaigns as $c)
                        <option value="{{ $c->id }}">{{ $c->title }} ({{ ucfirst($c->status) }})</option>
                    @endforeach
                </select>
            </div>
        @endif
    </div>

    @if(! $campaign)
        <div class="card shadow-sm">
            <div class="card-body text-center text-muted py-5">
                <i class="fa-solid fa-box-archive fa-2x mb-3"></i>
                <p class="mb-0">Hakuna kampeni ya kura iliyo wazi kwa sasa. <br><small>No Employee of the Year vote is open right now.</small></p>
            </div>
        </div>
    @elseif($ballot)
        <div class="card shadow-sm border-success">
            <div class="card-body text-center py-5">
                <i class="fa-solid fa-circle-check fa-3x text-success mb-3"></i>
                <h5 class="mb-2">Kura yako imepokelewa kikamilifu.</h5>
                <p class="mb-3">Asante kwa kushiriki katika uchaguzi wa Mtumishi Bora wa Mwaka.</p>
                <div class="small text-muted">
                    <div><strong>Kampeni:</strong> {{ $campaign->title }}</div>
                    <div><strong>Namba ya risiti:</strong> <code>{{ $ballot->receipt_no }}</code></div>
                    <div><strong>Tarehe ya kupiga kura:</strong> {{ \App\Support\StaffAward\LocalTime::show($ballot->submitted_at, 'd M Y, H:i') }}</div>
                </div>
                <div class="alert alert-light border small mt-4 mb-0 text-start">
                    <i class="fa-solid fa-lock me-1"></i>Tayari umeshapiga kura katika kampeni hii. Kura moja tu inaruhusiwa kwa kila mtumishi.
                </div>
            </div>
        </div>
    @elseif($blocked)
        <div class="card shadow-sm">
            <div class="card-body py-4">
                <h6 class="mb-2">{{ $campaign->title }}</h6>
                <div class="alert alert-warning mb-0" role="alert">
                    <i class="fa-solid fa-circle-info me-1"></i>{{ $blocked }}
                    <div class="small mt-1">Voting window: {{ \App\Support\StaffAward\LocalTime::show($campaign->starts_at, 'd M Y H:i') }} – {{ \App\Support\StaffAward\LocalTime::show($campaign->ends_at, 'd M Y H:i') }}</div>
                </div>
            </div>
        </div>
    @else
        <form wire:submit="review">
            @error('ballot')
                <div class="alert alert-danger" role="alert"><i class="fa-solid fa-circle-exclamation me-1"></i>{{ $message }}</div>
            @enderror

            <div class="card shadow-sm mb-3">
                <div class="card-body">
                    <h5 class="mb-1">{{ $campaign->title }}</h5>
                    <div class="small text-muted mb-2">
                        <i class="fa-regular fa-clock me-1"></i>Mwisho wa kupiga kura: <strong>{{ \App\Support\StaffAward\LocalTime::show($campaign->ends_at, 'd M Y, H:i') }}</strong>
                    </div>
                    @if($campaign->instructions)
                        <p class="mb-0" style="white-space: pre-line;">{{ $campaign->instructions }}</p>
                    @endif
                </div>
            </div>

            {{-- Section A --}}
            <div class="card shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold">A. Taarifa za mpiga kura</div>
                <div class="card-body row g-3">
                    <div class="col-md-6">
                        <label class="form-label small text-muted mb-0">Idara</label>
                        <div class="form-control-plaintext fw-semibold">{{ $voter->department?->name ?? '—' }}</div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small text-muted mb-0">Tarehe ya kupiga kura</label>
                        <div class="form-control-plaintext">Itawekwa na mfumo wakati wa kuwasilisha kura</div>
                    </div>
                </div>
            </div>

            {{-- Section C first in the flow: the nominee being scored --}}
            <div class="card shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold">B. Taarifa za mtumishi anayependekezwa</div>
                <div class="card-body">
                    <p class="mb-2">Weka tiki kwenye jina la mtumishi unayempendekeza. <span class="text-danger">*</span></p>
                    @error('nomineeId')
                        <div class="alert alert-danger py-2 small" role="alert"><i class="fa-solid fa-circle-exclamation me-1"></i>{{ $message }}</div>
                    @enderror
                    @php($pickedNominee = $nomineeId ? $nominees->firstWhere('id', $nomineeId) : null)
                    <div x-data="{
                            q: '',
                            visibleCount() {
                                const q = this.q.trim().toLowerCase();
                                return [...this.$refs.list.querySelectorAll('[data-search]')].filter(el => el.dataset.search.includes(q)).length;
                            },
                        }">
                        @if($pickedNominee)
                            {{-- One nominee chosen: show it alone, with a way back to the list --}}
                            <div class="border border-primary bg-primary-subtle rounded p-3 d-flex align-items-center gap-3">
                                <i class="fa-solid fa-circle-check fa-lg text-primary"></i>
                                <div class="flex-grow-1">
                                    <div class="fw-semibold">{{ $pickedNominee->display_name_snapshot }}</div>
                                    <div class="small text-muted">{{ $pickedNominee->department_snapshot ?? '—' }}</div>
                                </div>
                                <button type="button" class="btn btn-sm btn-outline-primary" wire:click="$set('nomineeId', null)">
                                    <i class="fa-solid fa-arrow-right-arrow-left me-1"></i>Badilisha
                                </button>
                            </div>
                        @elseif($nominees->isEmpty())
                            <div class="text-muted small">Hakuna mtumishi aliyependekezwa katika kampeni hii.</div>
                        @else
                            <div class="input-group mb-2">
                                <span class="input-group-text bg-white"><i class="fa-solid fa-magnifying-glass text-muted"></i></span>
                                <input type="search" class="form-control" x-model="q" @keydown.escape.prevent="q = ''" @keydown.enter.prevent
                                       placeholder="Tafuta kwa jina au idara..." aria-label="Tafuta mtumishi" autocomplete="off">
                            </div>
                            <div class="small text-muted mb-2">
                                <span x-text="visibleCount()">{{ $nominees->count() }}</span> kati ya {{ $nominees->count() }} watumishi
                            </div>
                            <div class="border rounded" style="max-height: 320px; overflow-y: auto !important; overscroll-behavior: contain; scrollbar-gutter: stable;" role="radiogroup" aria-label="Orodha ya watumishi" x-ref="list">
                                @foreach($nominees as $nominee)
                                    {{-- Filter on a plain wrapper: Bootstrap's d-flex is !important and would beat x-show's display:none --}}
                                    <div wire:key="nominee-{{ $nominee->id }}"
                                         data-search="{{ mb_strtolower($nominee->display_name_snapshot.' '.$nominee->department_snapshot) }}"
                                         x-show="$el.dataset.search.includes(q.trim().toLowerCase())">
                                        <label class="d-flex align-items-center gap-2 px-3 py-2 border-bottom m-0" style="cursor: pointer;">
                                            <input type="radio" class="form-check-input m-0 flex-shrink-0" name="nominee" value="{{ $nominee->id }}" wire:model.live="nomineeId">
                                            <span class="flex-grow-1">
                                                <span class="fw-semibold d-block">{{ $nominee->display_name_snapshot }}</span>
                                                <span class="small text-muted">{{ $nominee->department_snapshot ?? '—' }}</span>
                                            </span>
                                        </label>
                                    </div>
                                @endforeach
                                <div class="text-center text-muted small py-4" x-show="visibleCount() === 0" style="display: none;">
                                    <i class="fa-solid fa-user-slash me-1"></i>Hakuna mtumishi anayelingana na "<span x-text="q"></span>"
                                </div>
                            </div>
                        @endif
                    </div>
                </div>
            </div>

            {{-- Criteria: a 1–5 rating each; marks are worked out from the weights --}}
            <div class="card shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold d-flex justify-content-between align-items-center">
                    <span>C. Vigezo vya kumpima mtumishi bora</span>
                    <span class="badge {{ $runningTotal > 0 ? 'bg-primary' : 'bg-secondary' }} fs-6">{{ number_format($runningTotal, 2) }} / {{ $campaign->maxTotal() }}</span>
                </div>
                <div class="card-body">
                    <p class="small text-muted mb-3">
                        Chagua kiwango kimoja (1–5) kwa kila kigezo. Alama hukokotolewa na mfumo kwa uzito wa kigezo:
                        <span class="text-nowrap">(kiwango ÷ 5) × uzito</span>.
                    </p>
                    <div class="d-flex flex-wrap gap-2 small mb-3" aria-hidden="true">
                        @foreach(\App\Models\StaffAward\Criterion::RATINGS as $value => [$label])
                            <span class="badge text-bg-light border fw-normal"><strong>{{ $value }}</strong> – {{ $label }}</span>
                        @endforeach
                    </div>

                    @foreach($campaign->criteria as $criterion)
                        @php($selected = (int) ($ratings[$criterion->id] ?? 0))
                        <fieldset class="border rounded p-3 mb-3 {{ $errors->has('ratings.'.$criterion->id) ? 'border-danger' : '' }}" wire:key="criterion-{{ $criterion->id }}">
                            <legend class="float-none w-auto fs-6 mb-2 px-0">
                                <span class="fw-semibold">{{ $criterion->sequence }}. {{ $criterion->criterion_text }}</span>
                                <span class="badge bg-secondary-subtle text-secondary-emphasis ms-1">Uzito {{ $criterion->max_score }}</span>
                            </legend>
                            <div class="row row-cols-2 row-cols-sm-3 row-cols-md-5 g-2" role="radiogroup">
                                @foreach(\App\Models\StaffAward\Criterion::RATINGS as $value => [$label, $meaning])
                                    <div class="col">
                                        <input type="radio" class="btn-check" id="rate-{{ $criterion->id }}-{{ $value }}" name="rating-{{ $criterion->id }}"
                                               value="{{ $value }}" wire:model.live="ratings.{{ $criterion->id }}" autocomplete="off">
                                        <label class="btn btn-outline-primary w-100 h-100 py-2" for="rate-{{ $criterion->id }}-{{ $value }}" title="{{ $meaning }}">
                                            <span class="d-block fs-5 fw-bold">{{ $value }}</span>
                                            <span class="d-block small">{{ $label }}</span>
                                        </label>
                                    </div>
                                @endforeach
                            </div>
                            <div class="small mt-2 {{ $selected ? 'text-muted' : 'text-body-tertiary' }}">
                                @if($selected)
                                    Alama: <strong>{{ number_format($criterion->marksFor($selected), 2) }}</strong> / {{ $criterion->max_score }}
                                @else
                                    Bado hujachagua kiwango.
                                @endif
                            </div>
                            @error('ratings.'.$criterion->id)
                                <div class="text-danger small mt-1"><i class="fa-solid fa-circle-exclamation me-1"></i>{{ $message }}</div>
                            @enderror
                        </fieldset>
                    @endforeach

                    <div class="d-flex justify-content-end align-items-center gap-2 border-top pt-3">
                        <span class="fw-semibold">JUMLA</span>
                        <span class="fs-5 fw-bold">{{ number_format($runningTotal, 2) }}</span>
                        <span class="text-muted">/ {{ $campaign->maxTotal() }}</span>
                    </div>
                </div>
            </div>

            {{-- Reason + declaration --}}
            <div class="card shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold">D. Sababu na tamko la mpiga kura</div>
                <div class="card-body">
                    <label for="reason" class="form-label">Kwa kifupi, eleza sababu kuu iliyokufanya umpendekeze mtumishi huyu. <span class="text-danger">*</span></label>
                    <textarea id="reason" rows="4" maxlength="2000" class="form-control @error('reason') is-invalid @enderror" wire:model="reason"></textarea>
                    @error('reason') <div class="invalid-feedback">{{ $message }}</div> @enderror

                    <div class="form-check mt-3">
                        <input class="form-check-input @error('declaration') is-invalid @enderror" type="checkbox" id="declaration" wire:model="declaration">
                        <label class="form-check-label" for="declaration">
                            Nathibitisha kuwa pendekezo langu limetolewa kwa kuzingatia utendaji, mwenendo na mchango wa mtumishi katika taasisi, bila upendeleo binafsi. <span class="text-danger">*</span>
                        </label>
                        @error('declaration') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                </div>
            </div>

            <div class="text-end mb-4">
                <button type="submit" class="btn btn-primary" wire:loading.attr="disabled">
                    <i class="fa-solid fa-paper-plane me-1"></i>Wasilisha Kura
                </button>
            </div>
        </form>

        @if($confirming)
            @php($chosen = $nominees->firstWhere('id', $nomineeId))
            <div class="modal fade show d-block" tabindex="-1" style="background: rgba(0,0,0,0.5);" role="dialog" aria-modal="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title">Thibitisha kura yako</h5>
                            <button type="button" class="btn-close" wire:click="$set('confirming', false)"></button>
                        </div>
                        <div class="modal-body">
                            <p class="mb-2">Unampendekeza:</p>
                            <div class="border rounded p-2 mb-3">
                                <div class="fw-semibold">{{ $chosen?->display_name_snapshot }}</div>
                                <div class="small text-muted">{{ $chosen?->department_snapshot }}</div>
                            </div>
                            <p class="mb-2">Jumla ya alama: <strong>{{ number_format($runningTotal, 2) }} / {{ $campaign->maxTotal() }}</strong></p>
                            <div class="alert alert-warning small mb-0">
                                <i class="fa-solid fa-triangle-exclamation me-1"></i>Kura ikishawasilishwa haiwezi kubadilishwa.
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" wire:click="$set('confirming', false)">Rudi</button>
                            <button type="button" class="btn btn-primary" wire:click="submit" wire:loading.attr="disabled" wire:target="submit">
                                <span wire:loading wire:target="submit" class="spinner-border spinner-border-sm me-1"></span>Ndiyo, wasilisha
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        @endif
    @endif
</div>

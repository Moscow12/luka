<?php

namespace App\Livewire\StaffAward;

use App\Models\Employee;
use App\Models\StaffAward\Campaign;
use App\Models\StaffAward\Criterion;
use App\Models\StaffAward\Nominee;
use App\Services\StaffAward\BallotService;
use App\Support\StaffAward\LocalTime;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

/** HR administration of Employee of the Year campaigns: setup, nominees, criteria and the voting lifecycle. */
class ManageCampaigns extends Component
{
    public $selectedId = null;

    // Campaign modal
    public $showCampaignModal = false;

    public $editingId = null;

    public $title = '';

    public $instructions = '';

    public $startsAt = '';

    public $endsAt = '';

    public $resultsVisibleAt = '';

    public $allowSelfVoting = false;

    // Nominees
    public $staffSearch = '';

    // Criteria (draft only): id => [text, max]
    public $criteriaForm = [];

    public $newCriterionText = '';

    public $newCriterionMax = '';

    public function mount(): void
    {
        $this->authorizeManage();
        $this->selectedId = Campaign::latest()->value('id');
        $this->loadCriteriaForm();
    }

    protected function authorizeManage(): void
    {
        $user = Auth::user();
        abort_unless($user && ($user->isSuperAdmin() || $user->can('manage-staff-award')), 403);
    }

    protected function selected(): ?Campaign
    {
        return $this->selectedId ? Campaign::with('criteria')->find($this->selectedId) : null;
    }

    public function selectCampaign($id): void
    {
        $this->selectedId = Campaign::findOrFail($id)->id;
        $this->staffSearch = '';
        $this->loadCriteriaForm();
        $this->resetErrorBag();
    }

    protected function loadCriteriaForm(): void
    {
        $this->criteriaForm = $this->selected()?->criteria
            ->mapWithKeys(fn ($c) => [$c->id => ['text' => $c->criterion_text, 'max' => $c->max_score]])
            ->all() ?? [];
    }

    // ── Campaign ──────────────────────────────────────────────────

    public function openCampaignModal($id = null): void
    {
        $this->authorizeManage();
        $this->resetErrorBag();
        $campaign = $id ? Campaign::findOrFail($id) : null;

        if ($campaign && in_array($campaign->status, ['closed', 'cancelled'], true)) {
            session()->flash('error', 'A closed or cancelled campaign can no longer be edited.');

            return;
        }

        $this->editingId = $campaign?->id;
        $this->title = $campaign?->title ?? 'Mtumishi Bora wa Mwaka '.now()->year;
        $this->instructions = $campaign?->instructions
            ?? 'Kila mtumishi anatakiwa kumpendekeza mtumishi mmoja anayemwona anastahili kuwa Mtumishi Bora wa Mwaka kwa kuzingatia vigezo vifuatavyo.';
        // Form fields are in hospital local time; storage is UTC
        $localNow = now(LocalTime::zone());
        $this->startsAt = $campaign ? LocalTime::toInput($campaign->starts_at) : $localNow->copy()->startOfDay()->format('Y-m-d\TH:i');
        $this->endsAt = $campaign ? LocalTime::toInput($campaign->ends_at) : $localNow->copy()->addWeeks(2)->endOfDay()->format('Y-m-d\TH:i');
        $this->resultsVisibleAt = LocalTime::toInput($campaign?->results_visible_at);
        $this->allowSelfVoting = (bool) ($campaign?->allow_self_voting ?? false);
        $this->showCampaignModal = true;
    }

    public function saveCampaign(): void
    {
        $this->authorizeManage();

        $this->validate([
            'title' => ['required', 'string', 'max:255'],
            'instructions' => ['nullable', 'string', 'max:5000'],
            'startsAt' => ['required', 'date'],
            'endsAt' => ['required', 'date', 'after:startsAt'],
            'resultsVisibleAt' => ['nullable', 'date'],
            'allowSelfVoting' => ['boolean'],
        ], [], ['startsAt' => 'voting start', 'endsAt' => 'voting end', 'resultsVisibleAt' => 'results release']);

        $data = [
            'title' => trim($this->title),
            'instructions' => trim((string) $this->instructions) ?: null,
            'starts_at' => LocalTime::fromInput($this->startsAt),
            'ends_at' => LocalTime::fromInput($this->endsAt),
            'results_visible_at' => LocalTime::fromInput($this->resultsVisibleAt ?: null),
        ];

        if ($this->editingId) {
            $campaign = Campaign::findOrFail($this->editingId);
            // Self-voting is part of the rules voters signed up to: fixed once voting starts
            if ($campaign->isEditable()) {
                $data['allow_self_voting'] = (bool) $this->allowSelfVoting;
            }
            $campaign->update($data);
        } else {
            $campaign = DB::transaction(function () use ($data) {
                $campaign = Campaign::create($data + [
                    'allow_self_voting' => (bool) $this->allowSelfVoting,
                    'status' => 'draft',
                    'created_by' => Auth::id(),
                ]);
                foreach (Criterion::DEFAULTS as $i => [$text, $max]) {
                    $campaign->criteria()->create(['sequence' => $i + 1, 'criterion_text' => $text, 'max_score' => $max]);
                }

                return $campaign;
            });
            $this->selectedId = $campaign->id;
        }

        $this->showCampaignModal = false;
        $this->loadCriteriaForm();
        session()->flash('success', $this->editingId ? 'Campaign updated.' : 'Campaign created as a draft with the seven approved criteria. Add nominees, then open voting.');
    }

    public function deleteCampaign($id): void
    {
        $this->authorizeManage();
        $campaign = Campaign::findOrFail($id);

        if (! $campaign->isEditable()) {
            session()->flash('error', 'Only a draft campaign without ballots can be deleted. Cancel it instead.');

            return;
        }

        $campaign->delete();
        $this->selectedId = Campaign::latest()->value('id');
        $this->loadCriteriaForm();
        session()->flash('success', 'Draft campaign deleted.');
    }

    // ── Lifecycle ─────────────────────────────────────────────────

    public function changeStatus($status): void
    {
        $this->authorizeManage();
        $campaign = $this->selected() ?? abort(404);

        $allowed = [
            'draft' => ['open', 'cancelled'],
            'open' => ['paused', 'closed', 'cancelled'],
            'paused' => ['open', 'closed', 'cancelled'],
        ][$campaign->status] ?? [];

        if (! in_array($status, $allowed, true)) {
            session()->flash('error', "A {$campaign->status} campaign cannot be set to {$status}.");

            return;
        }

        if ($status === 'open' && $campaign->status === 'draft') {
            if ($problem = $this->openingProblem($campaign)) {
                session()->flash('error', $problem);

                return;
            }
        }

        $campaign->update(['status' => $status]);
        session()->flash('success', 'Campaign is now '.$status.'.');
    }

    protected function openingProblem(Campaign $campaign): ?string
    {
        if ($campaign->nominees()->active()->count() < 2) {
            return 'Add at least two active nominees before opening voting.';
        }
        if ($campaign->criteria->isEmpty() || $campaign->maxTotal() !== 100) {
            return 'The criteria weights must add up to 100 (currently '.$campaign->maxTotal().').';
        }
        if ($campaign->ends_at->isPast()) {
            return 'The voting end date has already passed. Edit the campaign dates first.';
        }

        return null;
    }

    // ── Criteria (draft campaigns only) ──────────────────────────

    /** The draft campaign whose criteria may change, or a 403. */
    protected function editableCampaign(): Campaign
    {
        $this->authorizeManage();
        $campaign = $this->selected() ?? abort(404);
        abort_unless($campaign->isEditable(), 403, 'Criteria are locked once voting has opened.');

        return $campaign;
    }

    /** Saves wording and maximum scores of all rows. The total may be off while HR works; opening voting requires 100. */
    public function saveCriteria(): void
    {
        $campaign = $this->editableCampaign();

        $this->validate([
            'criteriaForm.*.text' => ['required', 'string', 'max:500'],
            'criteriaForm.*.max' => ['required', 'integer', 'min:1', 'max:100'],
        ], [], ['criteriaForm.*.text' => 'criterion', 'criteriaForm.*.max' => 'weight']);

        foreach ($campaign->criteria as $criterion) {
            if (isset($this->criteriaForm[$criterion->id])) {
                $criterion->update([
                    'criterion_text' => trim($this->criteriaForm[$criterion->id]['text']),
                    'max_score' => (int) $this->criteriaForm[$criterion->id]['max'],
                ]);
            }
        }

        $sum = $campaign->fresh('criteria')->maxTotal();
        session()->flash($sum === 100 ? 'success' : 'error', $sum === 100
            ? 'Criteria saved.'
            : "Criteria saved, but weights add up to {$sum}. They must total 100 before voting can open.");
    }

    public function addCriterion(): void
    {
        $campaign = $this->editableCampaign();

        $this->validate([
            'newCriterionText' => ['required', 'string', 'max:500'],
            'newCriterionMax' => ['required', 'integer', 'min:1', 'max:100'],
        ], [], ['newCriterionText' => 'criterion', 'newCriterionMax' => 'weight']);

        $criterion = $campaign->criteria()->create([
            'sequence' => (int) $campaign->criteria()->max('sequence') + 1,
            'criterion_text' => trim($this->newCriterionText),
            'max_score' => (int) $this->newCriterionMax,
        ]);

        // Keep unsaved edits to the other rows
        $this->criteriaForm[$criterion->id] = ['text' => $criterion->criterion_text, 'max' => $criterion->max_score];
        $this->reset(['newCriterionText', 'newCriterionMax']);
    }

    public function removeCriterion($criterionId): void
    {
        $campaign = $this->editableCampaign();
        $campaign->criteria()->findOrFail($criterionId)->delete();
        unset($this->criteriaForm[$criterionId]);

        $this->resequence($campaign, $campaign->criteria()->pluck('id')->all());
    }

    public function moveCriterion($criterionId, $direction): void
    {
        $campaign = $this->editableCampaign();
        $ids = $campaign->criteria()->pluck('id')->all();
        $from = array_search($criterionId, $ids, true);
        abort_if($from === false, 404);

        $to = $direction === 'up' ? $from - 1 : $from + 1;
        if ($to < 0 || $to >= count($ids)) {
            return;
        }
        [$ids[$from], $ids[$to]] = [$ids[$to], $ids[$from]];

        $this->resequence($campaign, $ids);
    }

    /** Replace the campaign's criteria with the approved seven-question questionnaire. */
    public function resetCriteria(): void
    {
        $campaign = $this->editableCampaign();

        DB::transaction(function () use ($campaign) {
            $campaign->criteria()->delete();
            foreach (Criterion::DEFAULTS as $i => [$text, $max]) {
                $campaign->criteria()->create(['sequence' => $i + 1, 'criterion_text' => $text, 'max_score' => $max]);
            }
        });

        $this->loadCriteriaForm();
        $this->resetErrorBag();
        session()->flash('success', 'Criteria reset to the approved questionnaire.');
    }

    /** Number criteria 1..n in the given order. Two passes so the unique (campaign, sequence) index never collides. */
    protected function resequence(Campaign $campaign, array $orderedIds): void
    {
        DB::transaction(function () use ($campaign, $orderedIds) {
            foreach ($orderedIds as $i => $id) {
                Criterion::whereKey($id)->where('campaign_id', $campaign->id)->update(['sequence' => 1000 + $i]);
            }
            foreach ($orderedIds as $i => $id) {
                Criterion::whereKey($id)->where('campaign_id', $campaign->id)->update(['sequence' => $i + 1]);
            }
        });
    }

    // ── Nominees ──────────────────────────────────────────────────

    public function addNominee($employeeId): void
    {
        $this->authorizeManage();
        $campaign = $this->selected() ?? abort(404);
        abort_unless($campaign->isEditable(), 403);

        $employee = Employee::with('department')->where('status', 'active')->findOrFail($employeeId);

        Nominee::firstOrCreate(
            ['campaign_id' => $campaign->id, 'employee_id' => $employee->id],
            [
                'display_name_snapshot' => BallotService::employeeName($employee),
                'department_snapshot' => $employee->department?->name,
                'status' => 'active',
            ]
        );
    }

    public function toggleNominee($nomineeId): void
    {
        $this->authorizeManage();
        $campaign = $this->selected() ?? abort(404);
        abort_unless($campaign->isEditable(), 403);

        $nominee = $campaign->nominees()->findOrFail($nomineeId);
        $nominee->update(['status' => $nominee->status === 'active' ? 'inactive' : 'active']);
    }

    public function removeNominee($nomineeId): void
    {
        $this->authorizeManage();
        $campaign = $this->selected() ?? abort(404);
        abort_unless($campaign->isEditable(), 403);

        $campaign->nominees()->findOrFail($nomineeId)->delete();
    }

    public function render()
    {
        $campaign = $this->selected();

        $candidates = collect();
        if ($campaign && $campaign->isEditable() && strlen(trim($this->staffSearch)) >= 2) {
            $term = '%'.trim($this->staffSearch).'%';
            $candidates = Employee::with('department')
                ->where('status', 'active')
                ->whereNotIn('id', $campaign->nominees()->select('employee_id'))
                ->where(fn ($q) => $q->where('first_name', 'like', $term)->orWhere('middle_name', 'like', $term)
                    ->orWhere('last_name', 'like', $term)->orWhere('employee_no', 'like', $term))
                ->orderBy('first_name')->limit(10)->get();
        }

        $activeStaff = BallotService::eligibleVoterCount();
        $ballots = $campaign?->ballots()->count() ?? 0;

        return view('livewire.staff-award.manage-campaigns', [
            'campaigns' => Campaign::withCount(['nominees', 'ballots'])->latest()->get(),
            'campaign' => $campaign,
            'nominees' => $campaign?->nominees()->orderBy('display_name_snapshot')->get() ?? collect(),
            'candidates' => $candidates,
            'participation' => ['ballots' => $ballots, 'eligible' => $activeStaff, 'percent' => $activeStaff ? round($ballots / $activeStaff * 100, 1) : 0],
            'criteriaTotal' => collect($this->criteriaForm)->sum(fn ($c) => (int) ($c['max'] ?? 0)),
        ]);
    }
}

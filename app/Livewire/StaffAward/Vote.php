<?php

namespace App\Livewire\StaffAward;

use App\Models\Employee;
use App\Models\StaffAward\Ballot;
use App\Models\StaffAward\Campaign;
use App\Services\StaffAward\BallotService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

/** Kura ya Mtumishi Bora wa Mwaka — the staff ballot page. */
class Vote extends Component
{
    public $campaignId = null;

    public $nomineeId = null;

    /** @var array<string, mixed> criterion id => rating 1–5 */
    public $ratings = [];

    public $reason = '';

    public $declaration = false;

    public $confirming = false;

    public function mount(): void
    {
        $this->campaignId = $this->votableCampaigns()->first()?->id
            ?? Campaign::whereIn('status', ['open', 'paused', 'closed'])->latest('starts_at')->value('id');
    }

    protected function votableCampaigns()
    {
        return Campaign::where('status', 'open')
            ->where('starts_at', '<=', now())->where('ends_at', '>=', now())
            ->orderBy('ends_at')->get();
    }

    protected function voter(): ?Employee
    {
        return Employee::with('department')->where('user_id', Auth::id())->first();
    }

    protected function campaign(): ?Campaign
    {
        return $this->campaignId ? Campaign::with('criteria')->find($this->campaignId) : null;
    }

    public function updatedCampaignId(): void
    {
        $this->reset(['nomineeId', 'ratings', 'reason', 'declaration', 'confirming']);
        $this->resetErrorBag();
    }

    /** First step: check the form, then ask the voter to confirm before the ballot is final. */
    public function review(BallotService $service): void
    {
        $this->confirming = false;
        $campaign = $this->campaign() ?? abort(404);

        try {
            $service->check($campaign, $this->voter(), $this->nomineeId, $this->ratings, $this->reason, (bool) $this->declaration);
            $this->resetErrorBag();
            $this->confirming = true;
        } catch (ValidationException $e) {
            $this->setErrorBag($e->errors());
        }
    }

    public function submit(BallotService $service): void
    {
        $campaign = $this->campaign() ?? abort(404);
        // Livewire actions all share one endpoint, so the named limiter is applied here rather than as route middleware
        $limit = RateLimiter::limiter('staff-award-vote')(request());
        $key = 'staff-award-vote:'.$limit->key;

        if (RateLimiter::tooManyAttempts($key, $limit->maxAttempts)) {
            $this->confirming = false;
            $this->addError('ballot', 'Umejaribu kuwasilisha kura mara nyingi ndani ya muda mfupi. Tafadhali subiri kidogo kisha ujaribu tena.');

            return;
        }
        RateLimiter::hit($key, $limit->decaySeconds);

        try {
            $service->submit($campaign, $this->voter(), $this->nomineeId, $this->ratings, $this->reason, (bool) $this->declaration);
            $this->reset(['nomineeId', 'ratings', 'reason', 'declaration', 'confirming']);
        } catch (ValidationException $e) {
            $this->confirming = false;
            $this->setErrorBag($e->errors());
        }
    }

    public function render(BallotService $service)
    {
        $campaign = $this->campaign();
        $voter = $this->voter();

        $ballot = ($campaign && $voter)
            ? Ballot::where('campaign_id', $campaign->id)->where('voter_employee_id', $voter->id)->first()
            : null;

        $nominees = $campaign
            ? $campaign->nominees()->active()
                ->when(! $campaign->allow_self_voting && $voter, fn ($q) => $q->where('employee_id', '!=', $voter->id))
                ->orderBy('display_name_snapshot')->get()
            : collect();

        // Convenience only — the server recomputes the total on submit
        $runningTotal = $campaign
            ? round($campaign->criteria->sum(fn ($c) => in_array((int) ($this->ratings[$c->id] ?? 0), [1, 2, 3, 4, 5], true)
                ? $c->marksFor((int) $this->ratings[$c->id]) : 0), 2)
            : 0;

        return view('livewire.staff-award.vote', [
            'campaign' => $campaign,
            'campaigns' => Campaign::whereIn('status', ['open', 'paused', 'closed'])->latest('starts_at')->get(),
            'voter' => $voter,
            'ballot' => $ballot,
            'blocked' => $campaign && ! $ballot ? $service->ineligibilityReason($campaign, $voter) : null,
            'nominees' => $nominees,
            'runningTotal' => $runningTotal,
        ]);
    }
}

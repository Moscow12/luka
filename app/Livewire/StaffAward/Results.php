<?php

namespace App\Livewire\StaffAward;

use App\Models\StaffAward\Ballot;
use App\Models\StaffAward\Campaign;
use App\Services\StaffAward\ResultsService;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Management view: nominees ranked by average score, with per-criterion averages and each ballot's scores. */
class Results extends Component
{
    public $campaignId = null;

    /** Nominee whose individual ballots are expanded */
    public $expandedNomineeId = null;

    public function mount(): void
    {
        $this->authorizeView();
        $this->campaignId = Campaign::where('status', '!=', 'draft')->latest('starts_at')->value('id');
    }

    protected function authorizeView(): void
    {
        $user = Auth::user();
        abort_unless($user && ($user->isSuperAdmin() || $user->can('view-staff-award-results')), 403);
    }

    protected function campaign(): ?Campaign
    {
        return $this->campaignId ? Campaign::with('criteria')->where('status', '!=', 'draft')->find($this->campaignId) : null;
    }

    public function updatedCampaignId(): void
    {
        $this->expandedNomineeId = null;
    }

    public function toggleNominee($nomineeId): void
    {
        $this->expandedNomineeId = $this->expandedNomineeId === $nomineeId ? null : $nomineeId;
    }

    public function export(ResultsService $results): ?StreamedResponse
    {
        $this->authorizeView();
        $campaign = $this->campaign() ?? abort(404);
        abort_unless($campaign->resultsReleased(), 403);

        activity('staff-award')->performedOn($campaign)->log('Results exported');

        $ranking = $results->ranking($campaign);
        $criteria = $campaign->criteria;

        return response()->streamDownload(function () use ($ranking, $criteria) {
            $out = fopen('php://output', 'w');
            fputcsv($out, array_merge(
                ['Rank', 'Nominee', 'Department', 'Ballots', 'Total points', 'Average score (/100)'],
                $criteria->map(fn ($c) => "{$c->sequence}. {$c->criterion_text} – average rating /5 (weight {$c->max_score})")->all()
            ));
            foreach ($ranking as $row) {
                fputcsv($out, array_merge(
                    [$row['rank'] ? $row['rank'].($row['tied'] ? ' (tie)' : '') : '-', $row['nominee']->display_name_snapshot,
                        $row['nominee']->department_snapshot, $row['ballots'], number_format($row['total_points'], 2, '.', ''), number_format($row['average'], 2, '.', '')],
                    $criteria->map(fn ($c) => isset($row['criteria'][$c->id]) ? number_format($row['criteria'][$c->id], 2, '.', '') : '')->all()
                ));
            }
            fclose($out);
        }, 'employee-of-the-year-results-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv']);
    }

    public function render(ResultsService $results)
    {
        $this->authorizeView();
        $campaign = $this->campaign();
        $released = $campaign?->resultsReleased() ?? false;

        $ballots = collect();
        if ($campaign && $released && $this->expandedNomineeId) {
            // Ballot detail without voter identity: management sees the scores and reasons, not who cast them
            $ballots = Ballot::with('scores')
                ->where('campaign_id', $campaign->id)
                ->where('nominee_id', $this->expandedNomineeId)
                ->orderByDesc('total_score')->orderBy('submitted_at')
                ->get(['id', 'nominee_id', 'total_score', 'reason', 'submitted_at']);
        }

        return view('livewire.staff-award.results', [
            'campaigns' => Campaign::where('status', '!=', 'draft')->latest('starts_at')->get(),
            'campaign' => $campaign,
            'released' => $released,
            'ranking' => $campaign && $released ? $results->ranking($campaign) : collect(),
            'totalBallots' => $campaign?->ballots()->count() ?? 0,
            'ballots' => $ballots,
        ]);
    }
}

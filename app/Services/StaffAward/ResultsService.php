<?php

namespace App\Services\StaffAward;

use App\Models\StaffAward\Ballot;
use App\Models\StaffAward\BallotScore;
use App\Models\StaffAward\Campaign;
use Illuminate\Support\Collection;

/** Aggregates ballots into the nominee ranking. Ranked by average weighted score (out of 100) per ballot, never raw sums. */
class ResultsService
{
    /**
     * @return Collection<int, array{nominee: \App\Models\StaffAward\Nominee, rank: int|null, tied: bool, ballots: int, total_points: float, average: float, criteria: array<string, float>} criteria = average 1–5 rating per criterion>
     */
    public function ranking(Campaign $campaign): Collection
    {
        $totals = Ballot::where('campaign_id', $campaign->id)
            ->selectRaw('nominee_id, COUNT(*) as ballots, SUM(total_score) as points')
            ->groupBy('nominee_id')
            ->get()
            ->keyBy('nominee_id');

        $criterionAverages = BallotScore::query()
            ->join('staff_award_ballots', 'staff_award_ballots.id', '=', 'staff_award_ballot_scores.ballot_id')
            ->where('staff_award_ballots.campaign_id', $campaign->id)
            ->selectRaw('staff_award_ballots.nominee_id, staff_award_ballot_scores.criterion_id, AVG(staff_award_ballot_scores.rating) as avg_rating')
            ->groupBy('staff_award_ballots.nominee_id', 'staff_award_ballot_scores.criterion_id')
            ->get()
            ->groupBy('nominee_id');

        $rows = $campaign->nominees()->with('employee.department')->get()->map(function ($nominee) use ($totals, $criterionAverages) {
            $t = $totals->get($nominee->id);
            $ballots = (int) ($t->ballots ?? 0);
            $points = round((float) ($t->points ?? 0), 2);

            return [
                'nominee' => $nominee,
                'ballots' => $ballots,
                'total_points' => $points,
                'average' => $ballots ? round($points / $ballots, 2) : 0.0,
                'criteria' => ($criterionAverages->get($nominee->id) ?? collect())
                    ->mapWithKeys(fn ($r) => [$r->criterion_id => round((float) $r->avg_rating, 2)])
                    ->all(),
            ];
        })->sort(function ($a, $b) {
            // Nominees with votes first, then highest average; ballots count and name only order the display of ties
            return [$b['ballots'] > 0, $b['average'], $b['ballots'], $a['nominee']->display_name_snapshot]
                <=> [$a['ballots'] > 0, $a['average'], $a['ballots'], $b['nominee']->display_name_snapshot];
        })->values();

        // Standard competition ranking (1, 1, 3): equal averages share a rank and are flagged as a tie
        $rank = 0;
        $previous = null;

        return $rows->map(function ($row, $i) use (&$rank, &$previous, $rows) {
            if ($row['ballots'] === 0) {
                return $row + ['rank' => null, 'tied' => false];
            }
            if ($previous === null || $row['average'] !== $previous) {
                $rank = $i + 1;
            }
            $previous = $row['average'];
            $tied = $rows->filter(fn ($r) => $r['ballots'] > 0 && $r['average'] === $row['average'])->count() > 1;

            return $row + ['rank' => $rank, 'tied' => $tied];
        });
    }
}

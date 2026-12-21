<?php

namespace App\Services\StaffAward;

use App\Models\Employee;
use App\Models\StaffAward\Ballot;
use App\Models\StaffAward\Campaign;
use App\Models\StaffAward\Nominee;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Validates and records one Employee of the Year ballot. */
class BallotService
{
    /** Voting is open to staff who may request leave — the portal's marker of a regular staff account. */
    public const VOTER_PERMISSION = 'request-leave';

    public const ALREADY_VOTED = 'Tayari umeshapiga kura katika kampeni hii. Kura moja tu inaruhusiwa kwa kila mtumishi.';

    public static function employeeName(Employee $employee): string
    {
        return Str::squish("{$employee->first_name} {$employee->middle_name} {$employee->last_name}");
    }

    /** Why this employee may not vote in the campaign, or null when they may. */
    public function ineligibilityReason(Campaign $campaign, ?Employee $voter): ?string
    {
        if (! $voter) {
            return 'Akaunti yako haijaunganishwa na taarifa za mtumishi. Wasiliana na Idara ya Utumishi.';
        }
        // Stored lowercase since the 2026-05 status migration; compare without case to be safe
        if (strcasecmp((string) $voter->status, 'active') !== 0) {
            return 'Ni watumishi walio kazini (Active) pekee wanaoweza kupiga kura.';
        }
        if (! self::canVote($voter->account)) {
            return 'Akaunti yako haina ruhusa ya kupiga kura. Wasiliana na Idara ya Utumishi.';
        }
        if (! $campaign->isAcceptingVotes()) {
            return 'Upigaji kura haupo wazi kwa sasa katika kampeni hii.';
        }
        if ($this->hasVoted($campaign, $voter)) {
            return self::ALREADY_VOTED;
        }

        return null;
    }

    /** Account-level voting right: same people who can request leave. */
    public static function canVote(?User $user): bool
    {
        return $user !== null && ($user->isSuperAdmin() || $user->can(self::VOTER_PERMISSION));
    }

    /** Active employees whose account may vote — the participation denominator. */
    public static function eligibleVoterCount(): int
    {
        $userIds = User::permission(self::VOTER_PERMISSION)->pluck('id')
            ->merge(User::where('is_super_admin', true)->pluck('id'))
            ->unique();

        return Employee::where('status', 'active')->whereIn('user_id', $userIds)->count();
    }

    public function hasVoted(Campaign $campaign, Employee $voter): bool
    {
        return Ballot::where('campaign_id', $campaign->id)->where('voter_employee_id', $voter->id)->exists();
    }

    /**
     * Run every ballot rule without saving.
     *
     * @param  array<string, mixed>  $ratings  criterion id => rating 1–5
     * @return array{0: Nominee, 1: array<string, array{rating: int, weighted_score: float}>, 2: float, 3: string} nominee, per-criterion rows, total, reason
     *
     * @throws ValidationException
     */
    public function check(Campaign $campaign, ?Employee $voter, ?string $nomineeId, array $ratings, ?string $reason, bool $declaration): array
    {
        if ($why = $this->ineligibilityReason($campaign, $voter)) {
            throw ValidationException::withMessages(['ballot' => $why]);
        }

        $errors = [];

        $nominee = $nomineeId
            ? Nominee::where('campaign_id', $campaign->id)->active()->find($nomineeId)
            : null;
        if (! $nominee) {
            $errors['nomineeId'] = 'Chagua mtumishi mmoja kutoka kwenye orodha ya wanaopendekezwa.';
        } elseif (! $campaign->allow_self_voting && $nominee->employee_id === $voter->id) {
            $errors['nomineeId'] = 'Huwezi kujipigia kura mwenyewe.';
        }

        // Ratings: exactly this campaign's criteria, each a whole number 1–5. Marks and total are computed
        // here from the weights — never taken from the browser.
        $total = 0.0;
        $rows = [];
        foreach ($campaign->criteria as $criterion) {
            $value = $ratings[$criterion->id] ?? null;
            $valid = is_int($value) || (is_string($value) && preg_match('/^\d+$/', trim($value)));
            if (! $valid || (int) $value < 1 || (int) $value > 5) {
                $errors["ratings.{$criterion->id}"] = 'Chagua kiwango kati ya 1 na 5.';

                continue;
            }
            $marks = $criterion->marksFor((int) $value);
            $rows[$criterion->id] = ['rating' => (int) $value, 'weighted_score' => round($marks, 2)];
            $total += $marks;
        }
        if (array_diff_key($ratings, $campaign->criteria->keyBy('id')->all())) {
            $errors['ballot'] = 'Vigezo vilivyowasilishwa havilingani na vya kampeni hii.';
        }
        $total = round($total, 2);

        $reason = trim((string) $reason);
        if ($reason === '') {
            $errors['reason'] = 'Eleza sababu kuu ya pendekezo lako.';
        } elseif (mb_strlen($reason) > 2000) {
            $errors['reason'] = 'Sababu isizidi herufi 2,000.';
        }

        if (! $declaration) {
            $errors['declaration'] = 'Lazima uthibitishe tamko la mpiga kura.';
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return [$nominee, $rows, $total, $reason];
    }

    /**
     * @param  array<string, mixed>  $ratings  criterion id => rating 1–5
     *
     * @throws ValidationException
     */
    public function submit(Campaign $campaign, ?Employee $voter, ?string $nomineeId, array $ratings, ?string $reason, bool $declaration): Ballot
    {
        [$nominee, $rows, $total, $reason] = $this->check($campaign, $voter, $nomineeId, $ratings, $reason, $declaration);

        try {
            return DB::transaction(function () use ($campaign, $voter, $nominee, $rows, $total, $reason) {
                $ballot = Ballot::create([
                    'campaign_id' => $campaign->id,
                    'voter_employee_id' => $voter->id,
                    'nominee_id' => $nominee->id,
                    'total_score' => $total,
                    'reason' => $reason,
                    'declaration_accepted' => true,
                    'voter_name_snapshot' => self::employeeName($voter),
                    'voter_department_snapshot' => $voter->department?->name,
                    'receipt_no' => 'EOY-'.strtoupper(Str::random(8)),
                    'submitted_at' => now(),
                ]);

                foreach ($rows as $criterionId => $row) {
                    $ballot->scores()->create(['criterion_id' => $criterionId] + $row);
                }

                // Audit the fact of voting only — never the choice or the scores
                activity('staff-award')->performedOn($campaign)->log('Ballot submitted');

                return $ballot;
            });
        } catch (UniqueConstraintViolationException $e) {
            // Unique (campaign, voter) hit by a simultaneous request; any other database error is rethrown as-is
            if ($this->hasVoted($campaign, $voter)) {
                throw ValidationException::withMessages(['ballot' => self::ALREADY_VOTED]);
            }
            throw $e;
        }
    }
}

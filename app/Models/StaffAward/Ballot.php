<?php

namespace App\Models\StaffAward;

use App\Models\Employee;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A submitted vote. Immutable once saved; deliberately not activity-logged so the
 * reason text and scores never land in the general audit trail.
 */
class Ballot extends Model
{
    use HasUuids;

    protected $table = 'staff_award_ballots';

    protected $fillable = [
        'campaign_id', 'voter_employee_id', 'nominee_id', 'total_score', 'reason', 'declaration_accepted',
        'voter_name_snapshot', 'voter_department_snapshot', 'receipt_no', 'submitted_at',
    ];

    protected $casts = [
        'total_score' => 'float',
        'declaration_accepted' => 'boolean',
        'submitted_at' => 'datetime',
    ];

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class, 'campaign_id');
    }

    public function voter(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'voter_employee_id');
    }

    public function nominee(): BelongsTo
    {
        return $this->belongsTo(Nominee::class, 'nominee_id');
    }

    public function scores(): HasMany
    {
        return $this->hasMany(BallotScore::class, 'ballot_id');
    }
}

<?php

namespace App\Models\StaffAward;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The voter's 1–5 rating for one criterion, with the marks it earns: (rating / 5) × weight. */
class BallotScore extends Model
{
    use HasUuids;

    protected $table = 'staff_award_ballot_scores';

    protected $fillable = ['ballot_id', 'criterion_id', 'rating', 'weighted_score'];

    protected $casts = ['rating' => 'integer', 'weighted_score' => 'float'];

    public function ballot(): BelongsTo
    {
        return $this->belongsTo(Ballot::class, 'ballot_id');
    }

    public function criterion(): BelongsTo
    {
        return $this->belongsTo(Criterion::class, 'criterion_id');
    }
}

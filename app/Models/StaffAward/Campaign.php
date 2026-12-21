<?php

namespace App\Models\StaffAward;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/** An Employee of the Year voting campaign (Mtumishi Bora wa Mwaka). */
class Campaign extends Model
{
    use HasUuids, LogsActivity;

    protected $table = 'staff_award_campaigns';

    public const STATUSES = ['draft', 'open', 'paused', 'closed', 'cancelled'];

    protected $fillable = ['title', 'instructions', 'starts_at', 'ends_at', 'status', 'allow_self_voting', 'results_visible_at', 'created_by'];

    protected $casts = [
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'results_visible_at' => 'datetime',
        'allow_self_voting' => 'boolean',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('staff-award')
            ->logFillable()
            ->logOnlyDirty()
            ->setDescriptionForEvent(fn (string $event) => "Employee of the Year campaign {$event}")
            ->dontSubmitEmptyLogs();
    }

    public function criteria(): HasMany
    {
        return $this->hasMany(Criterion::class, 'campaign_id')->orderBy('sequence');
    }

    public function nominees(): HasMany
    {
        return $this->hasMany(Nominee::class, 'campaign_id');
    }

    public function ballots(): HasMany
    {
        return $this->hasMany(Ballot::class, 'campaign_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Status is open and the server clock is within the voting window. */
    public function isAcceptingVotes(): bool
    {
        return $this->status === 'open' && now()->between($this->starts_at, $this->ends_at);
    }

    /** Criteria and nominees may only change before voting starts. */
    public function isEditable(): bool
    {
        return $this->status === 'draft' && ! $this->ballots()->exists();
    }

    public function resultsReleased(): bool
    {
        return $this->results_visible_at === null || now()->gte($this->results_visible_at);
    }

    public function maxTotal(): int
    {
        return (int) $this->criteria->sum('max_score');
    }
}

<?php

namespace App\Models\StaffAward;

use App\Models\Employee;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/** An employee nominated in a campaign. Name/department are snapshotted for historical reports. */
class Nominee extends Model
{
    use HasUuids, LogsActivity;

    protected $table = 'staff_award_nominees';

    protected $fillable = ['campaign_id', 'employee_id', 'display_name_snapshot', 'department_snapshot', 'status'];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('staff-award')
            ->logFillable()
            ->logOnlyDirty()
            ->setDescriptionForEvent(fn (string $event) => "Employee of the Year nominee {$event}")
            ->dontSubmitEmptyLogs();
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class, 'campaign_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function ballots(): HasMany
    {
        return $this->hasMany(Ballot::class, 'nominee_id');
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }
}

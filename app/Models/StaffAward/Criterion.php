<?php

namespace App\Models\StaffAward;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/** One assessment criterion of a campaign; max_score holds its weight (all weights total 100); wording is kept per campaign so old results keep their questions. */
class Criterion extends Model
{
    use HasUuids, LogsActivity;

    protected $table = 'staff_award_criteria';

    protected $fillable = ['campaign_id', 'sequence', 'criterion_text', 'max_score'];

    protected $casts = ['sequence' => 'integer', 'max_score' => 'integer'];

    /** Five-level scale used for every criterion. */
    public const RATINGS = [
        1 => ['Hafifu', 'Performance is significantly below expectations'],
        2 => ['Chini ya matarajio', 'Performance is below the expected standard'],
        3 => ['Mzuri', 'Meets the expected standard'],
        4 => ['Vizuri sana', 'Exceeds the expected standard'],
        5 => ['Bora zaidi', 'Outstanding performance'],
    ];

    /** Marks a rating earns on this criterion; max_score is the criterion's weight. Unrounded. */
    public function marksFor(int $rating): float
    {
        return $rating / 5 * $this->max_score;
    }

    /** The approved questionnaire (Vigezo vya Kumpima Mtumishi Bora), 100 points in total. */
    public const DEFAULTS = [
        ['Uwajibikaji na utendaji bora katika majukumu yake', 20],
        ['Nidhamu, uadilifu na ufuatiliaji wa taratibu za kazi', 15],
        ['Mahudhurio mazuri na matumizi sahihi ya muda wa kazi', 15],
        ['Ushirikiano, kuheshimu wengine na kufanya kazi kwa timu', 15],
        ['Ubora wa huduma na kuzingatia kuridhika kwa wateja/wagonjwa', 15],
        ['Ubunifu, kujituma na utayari wa kufanya zaidi ya majukumu ya kawaida', 10],
        ['Kujenga taswira nzuri ya hospitali na kuzingatia maadili ya taasisi', 10],
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('staff-award')
            ->logFillable()
            ->logOnlyDirty()
            ->setDescriptionForEvent(fn (string $event) => "Employee of the Year criterion {$event}")
            ->dontSubmitEmptyLogs();
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class, 'campaign_id');
    }
}

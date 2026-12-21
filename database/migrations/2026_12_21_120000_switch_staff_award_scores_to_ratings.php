<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Voters now pick a 1–5 rating per criterion instead of typing marks.
 * Marks are derived on the server: (rating / 5) × criterion weight (criteria.max_score).
 * Ballot totals become decimals, since weights not divisible by 5 give fractional marks.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('staff_award_ballot_scores', function (Blueprint $table) {
            $table->unsignedTinyInteger('rating')->nullable()->after('criterion_id');
            $table->decimal('weighted_score', 6, 2)->nullable()->after('rating');
        });

        // Existing ballots: nearest rating to the typed marks, then recompute marks from that rating
        DB::table('staff_award_ballot_scores as s')
            ->join('staff_award_criteria as c', 'c.id', '=', 's.criterion_id')
            ->select('s.id', 's.score', 'c.max_score')
            ->orderBy('s.id')
            ->each(function ($row) {
                $rating = max(1, min(5, (int) round($row->score / max(1, $row->max_score) * 5)));
                DB::table('staff_award_ballot_scores')->where('id', $row->id)->update([
                    'rating' => $rating,
                    'weighted_score' => round($rating / 5 * $row->max_score, 2),
                ]);
            });

        Schema::table('staff_award_ballot_scores', function (Blueprint $table) {
            $table->dropColumn('score');
        });
        Schema::table('staff_award_ballot_scores', function (Blueprint $table) {
            $table->unsignedTinyInteger('rating')->nullable(false)->change();
            $table->decimal('weighted_score', 6, 2)->nullable(false)->change();
        });

        Schema::table('staff_award_ballots', function (Blueprint $table) {
            $table->decimal('total_score', 6, 2)->change();
        });

        DB::table('staff_award_ballots')->orderBy('id')->each(function ($ballot) {
            DB::table('staff_award_ballots')->where('id', $ballot->id)->update([
                'total_score' => DB::table('staff_award_ballot_scores')->where('ballot_id', $ballot->id)->sum('weighted_score'),
            ]);
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE staff_award_ballot_scores ADD CONSTRAINT staff_award_rating_range CHECK (rating BETWEEN 1 AND 5)');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE staff_award_ballot_scores DROP CHECK staff_award_rating_range');
        }

        Schema::table('staff_award_ballot_scores', function (Blueprint $table) {
            $table->unsignedSmallInteger('score')->default(0)->after('criterion_id');
        });
        DB::table('staff_award_ballot_scores')->update(['score' => DB::raw('ROUND(weighted_score)')]);
        Schema::table('staff_award_ballot_scores', function (Blueprint $table) {
            $table->dropColumn(['rating', 'weighted_score']);
        });
        Schema::table('staff_award_ballots', function (Blueprint $table) {
            $table->unsignedSmallInteger('total_score')->change();
        });
    }
};

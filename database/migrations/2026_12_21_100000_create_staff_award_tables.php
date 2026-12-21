<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Employee of the Year voting (Mtumishi Bora wa Mwaka): a campaign has criteria and
 * nominees; each staff member casts one ballot per campaign scoring one nominee.
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        'manage-staff-award' => 'Create Employee of the Year campaigns, nominees and open/close voting',
        'view-staff-award-results' => 'View Employee of the Year ranking and scores',
    ];

    public function up(): void
    {
        Schema::create('staff_award_campaigns', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('title');
            $table->text('instructions')->nullable();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->enum('status', ['draft', 'open', 'paused', 'closed', 'cancelled'])->default('draft');
            $table->boolean('allow_self_voting')->default(false);
            $table->dateTime('results_visible_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'starts_at']);
        });

        Schema::create('staff_award_criteria', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('campaign_id')->constrained('staff_award_campaigns')->cascadeOnDelete();
            $table->unsignedSmallInteger('sequence');
            $table->string('criterion_text', 500);
            $table->unsignedSmallInteger('max_score');
            $table->timestamps();

            $table->unique(['campaign_id', 'sequence']);
        });

        Schema::create('staff_award_nominees', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('campaign_id')->constrained('staff_award_campaigns')->cascadeOnDelete();
            $table->foreignUuid('employee_id')->constrained('employees')->restrictOnDelete();
            $table->string('display_name_snapshot');
            $table->string('department_snapshot')->nullable();
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->timestamps();

            $table->unique(['campaign_id', 'employee_id']);
        });

        Schema::create('staff_award_ballots', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // Ballots are never cascaded away: a campaign with ballots cannot be deleted
            $table->foreignUuid('campaign_id')->constrained('staff_award_campaigns')->restrictOnDelete();
            $table->foreignUuid('voter_employee_id')->constrained('employees')->restrictOnDelete();
            $table->foreignUuid('nominee_id')->constrained('staff_award_nominees')->restrictOnDelete();
            $table->unsignedSmallInteger('total_score');
            $table->text('reason');
            $table->boolean('declaration_accepted');
            $table->string('voter_name_snapshot');
            $table->string('voter_department_snapshot')->nullable();
            $table->string('receipt_no', 20)->unique();
            $table->dateTime('submitted_at');
            $table->timestamps();

            // One person, one vote — the final guard against double submission
            $table->unique(['campaign_id', 'voter_employee_id']);
            $table->index(['campaign_id', 'nominee_id']);
            $table->index('submitted_at');
        });

        Schema::create('staff_award_ballot_scores', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('ballot_id')->constrained('staff_award_ballots')->cascadeOnDelete();
            $table->foreignUuid('criterion_id')->constrained('staff_award_criteria')->restrictOnDelete();
            $table->unsignedSmallInteger('score');
            $table->timestamps();

            $table->unique(['ballot_id', 'criterion_id']);
        });

        $this->seedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_award_ballot_scores');
        Schema::dropIfExists('staff_award_ballots');
        Schema::dropIfExists('staff_award_nominees');
        Schema::dropIfExists('staff_award_criteria');
        Schema::dropIfExists('staff_award_campaigns');

        if (Schema::hasTable('permissions')) {
            DB::table('permissions')->whereIn('name', array_keys(self::PERMISSIONS))->delete();
            app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    private function seedPermissions(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $categoryId = DB::table('permission_categories')->where('name', 'Employee of the Year')->value('id');
        if (! $categoryId) {
            $categoryId = (string) Str::uuid();
            DB::table('permission_categories')->insert([
                'id' => $categoryId, 'name' => 'Employee of the Year', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        foreach (self::PERMISSIONS as $name => $description) {
            if (! DB::table('permissions')->where('name', $name)->where('guard_name', 'web')->exists()) {
                DB::table('permissions')->insert([
                    'id' => (string) Str::uuid(),
                    'name' => $name,
                    'guard_name' => 'web',
                    'description' => $description,
                    'category_id' => $categoryId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('store_issues', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('issue_number')->unique();
            $table->foreignUuid('department_store_id')->constrained('department_stores')->cascadeOnDelete();
            // The issue stays on record even if the staff member or department is removed
            $table->foreignUuid('employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->foreignUuid('department_id')->nullable()->comment('Department of the receiver when issued')
                ->constrained('departments')->nullOnDelete();
            $table->date('issue_date');
            $table->string('remarks')->nullable();
            $table->foreignUuid('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('store_issue_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('store_issue_id')->constrained('store_issues')->cascadeOnDelete();
            $table->foreignUuid('item_id')->constrained('products')->cascadeOnDelete();
            $table->unsignedInteger('quantity');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('store_issue_items');
        Schema::dropIfExists('store_issues');
    }
};

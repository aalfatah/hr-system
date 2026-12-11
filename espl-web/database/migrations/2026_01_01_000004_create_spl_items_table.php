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
        Schema::create('spl_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('spl_request_id')
                ->constrained('spl_requests')
                ->cascadeOnDelete();
            $table->foreignId('employee_id')
                ->constrained('employees')
                ->restrictOnDelete();

            $table->boolean('is_no_break')->default(false);
            $table->boolean('has_manual_break_override')->default(false);

            $table->string('planned_start', 5);
            $table->string('planned_end', 5);
            $table->unsignedSmallInteger('planned_break_min')->default(0);
            $table->decimal('planned_hours', 5, 2)->default(0);

            $table->string('actual_start', 5)->nullable();
            $table->string('actual_end', 5)->nullable();
            $table->unsignedSmallInteger('actual_break_min')->nullable();
            $table->decimal('actual_hours', 5, 2)->nullable();

            $table->json('calculation_meta_json')->nullable();
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->unique(['spl_request_id', 'employee_id']);
            $table->index('employee_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('spl_items');
    }
};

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
        Schema::create('spl_requests', function (Blueprint $table) {
            $table->id();
            $table->string('spl_number', 50)->unique();
            $table->foreignId('department_id')
                ->constrained('departments')
                ->restrictOnDelete();
            $table->date('overtime_date')->index();
            $table->enum('day_type', ['REGULAR', 'HOLIDAY'])->default('REGULAR');
            $table->string('shift', 32)->nullable();
            $table->text('reason');
            $table->enum('status', [
                'DRAFT',
                'SUBMITTED',
                'APPROVED_MANAGER',
                'REJECTED',
                'VERIFIED_HR',
            ])->default('DRAFT')->index();

            $table->foreignId('created_by')
                ->constrained('users')
                ->restrictOnDelete();
            $table->timestamp('submitted_at')->nullable();

            $table->foreignId('manager_approved_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamp('manager_approved_at')->nullable();

            $table->foreignId('rejected_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamp('rejected_at')->nullable();
            $table->text('rejection_note')->nullable();

            $table->foreignId('hr_verified_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamp('hr_verified_at')->nullable();

            $table->string('digital_signature_token', 128)->nullable()->unique();
            $table->timestamps();

            $table->index(['department_id', 'status']);
            $table->index(['overtime_date', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('spl_requests');
    }
};

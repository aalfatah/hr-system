<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('spl_requests', function (Blueprint $table) {
            $table->string('current_approval_step', 32)->nullable()->after('status');

            $table->foreignId('order_by_1_user_id')->nullable()->after('submitted_at')->constrained('users')->nullOnDelete();
            $table->string('order_by_1_name', 150)->nullable()->after('order_by_1_user_id');
            $table->string('order_by_1_pos', 100)->nullable()->after('order_by_1_name');
            $table->timestamp('order_by_1_at')->nullable()->after('order_by_1_pos');

            $table->foreignId('order_by_2_user_id')->nullable()->after('order_by_1_at')->constrained('users')->nullOnDelete();
            $table->string('order_by_2_name', 150)->nullable()->after('order_by_2_user_id');
            $table->string('order_by_2_pos', 100)->nullable()->after('order_by_2_name');
            $table->timestamp('order_by_2_at')->nullable()->after('order_by_2_pos');

            $table->foreignId('approved_by_1_user_id')->nullable()->after('order_by_2_at')->constrained('users')->nullOnDelete();
            $table->string('approved_by_1_name', 150)->nullable()->after('approved_by_1_user_id');
            $table->string('approved_by_1_pos', 100)->nullable()->after('approved_by_1_name');
            $table->timestamp('approved_by_1_at')->nullable()->after('approved_by_1_pos');

            $table->foreignId('approved_by_2_user_id')->nullable()->after('approved_by_1_at')->constrained('users')->nullOnDelete();
            $table->string('approved_by_2_name', 150)->nullable()->after('approved_by_2_user_id');
            $table->string('approved_by_2_pos', 100)->nullable()->after('approved_by_2_name');
            $table->timestamp('approved_by_2_at')->nullable()->after('approved_by_2_pos');
        });
    }

    public function down(): void
    {
        Schema::table('spl_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('order_by_1_user_id');
            $table->dropConstrainedForeignId('order_by_2_user_id');
            $table->dropConstrainedForeignId('approved_by_1_user_id');
            $table->dropConstrainedForeignId('approved_by_2_user_id');
            $table->dropColumn([
                'current_approval_step',
                'order_by_1_name', 'order_by_1_pos', 'order_by_1_at',
                'order_by_2_name', 'order_by_2_pos', 'order_by_2_at',
                'approved_by_1_name', 'approved_by_1_pos', 'approved_by_1_at',
                'approved_by_2_name', 'approved_by_2_pos', 'approved_by_2_at',
            ]);
        });
    }
};

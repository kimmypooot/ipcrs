<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Two records the SPMS (CSC MC No. 06, s. 2012) asks supervisors to keep:
     *
     * - the Professional Development Plan (Annex K), required for an employee whose final rating is
     *   Unsatisfactory or Poor, discussed with them within a month of the end of the rating period;
     * - the Performance Monitoring and Coaching Journal (Annex H), each quarter's monitoring and
     *   coaching activities of a division or field office head.
     */
    public function up(): void
    {
        Schema::create('development_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pcr_form_id')->unique()->constrained('pcr_forms')->cascadeOnDelete();
            $table->text('aim')->nullable();
            $table->text('objective')->nullable();
            $table->date('target_date')->nullable();
            $table->date('review_date')->nullable();
            $table->date('achieved_date')->nullable();
            $table->text('task')->nullable();
            $table->text('outcome')->nullable();
            $table->text('comments')->nullable();
            $table->text('next_step')->nullable();
            // The written notice that a succeeding Unsatisfactory (or a Poor) rating may warrant separation.
            $table->date('notice_given_on')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('coaching_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('ratee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('quarter');
            $table->string('activity', 20);
            $table->string('mechanism', 20);
            $table->string('mechanism_other')->nullable();
            $table->date('held_on');
            $table->text('remarks')->nullable();
            $table->foreignId('noted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['user_id', 'year', 'quarter']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('coaching_entries');
        Schema::dropIfExists('development_plans');
    }
};

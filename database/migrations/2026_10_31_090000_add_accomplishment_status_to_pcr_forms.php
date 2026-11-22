<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * An IPCR is reviewed twice: its targets at the start of the period (`status`) and, once
     * those are approved, what was accomplished at the end (`accomplishment_status`). The
     * second state machine sits beside the first and never changes it: approving or returning
     * accomplishments leaves the approved plan as it is.
     */
    public function up(): void
    {
        Schema::table('pcr_forms', function (Blueprint $table) {
            $table->string('accomplishment_status', 20)->default('draft')->after('status');
            $table->timestamp('accomplishment_submitted_at')->nullable()->after('submitted_at');
        });
    }

    public function down(): void
    {
        Schema::table('pcr_forms', function (Blueprint $table) {
            $table->dropColumn(['accomplishment_status', 'accomplishment_submitted_at']);
        });
    }
};

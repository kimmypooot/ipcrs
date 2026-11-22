<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What the person is on the Performance Management Team, as written in the IMIS committee
     * ("Chairperson", "Secretariat, Alternate"). IMIS says so at each sign-in.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('pmt_position')->nullable()->after('pmt_member');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('pmt_position');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Staff are managed only in IMIS: a row here is a stub linked by
     * `imis_user_id`, created and refreshed at each sign-in from IMIS. There
     * are no passwords; nobody signs in to IPCRS any other way.
     *
     * `imis_user_id` is empty only for a person `ipcrs:import-legacy` found
     * in the old system who has not signed in yet; their first sign-in adopts
     * the row by username.
     */
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('imis_user_id')->nullable()->unique();
            $table->string('username')->unique();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('role');
            $table->string('position')->nullable();
            $table->string('office')->nullable()->index();
            $table->string('office_code', 32)->nullable();
            $table->string('photo_url')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
        Schema::dropIfExists('sessions');
    }
};

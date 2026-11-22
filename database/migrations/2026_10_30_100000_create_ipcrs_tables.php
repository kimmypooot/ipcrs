<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The performance commitment and review forms (OPCR, DPCR, FOPCR, IPCR).
     *
     * A form's layout is a template (a JSON schema of columns, edited by an
     * administrator) and its content is JSON keyed by function
     * (core / support / strategic), so a change of form layout is data, not
     * code. A template is frozen into `form_template_versions` the moment a
     * form leaves draft, so old forms always print the way they were filed.
     *
     * `legacy_id` columns let `ipcrs:import-legacy` run again without
     * duplicating anything.
     */
    public function up(): void
    {
        Schema::create('form_types', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name');
            $table->unsignedTinyInteger('level');
            $table->unsignedInteger('legacy_id')->nullable()->unique();
        });

        Schema::create('form_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('form_type_id')->constrained('form_types');
            $table->string('name');
            $table->json('schema');
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('legacy_id')->nullable()->unique();
            $table->timestamps();
        });

        Schema::create('form_template_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('form_template_id')->constrained('form_templates')->cascadeOnDelete();
            $table->foreignId('form_type_id')->constrained('form_types');
            $table->string('name');
            $table->json('schema');
            $table->timestamp('snapshot_at')->useCurrent();
            $table->unsignedInteger('legacy_id')->nullable()->unique();
        });

        // The weight of each function (core / support / strategic) in a final rating.
        Schema::create('form_functions', function (Blueprint $table) {
            $table->id();
            $table->string('key', 50)->unique();
            $table->string('name', 50);
            $table->json('locked_weights')->nullable();
            $table->boolean('is_required')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
        });

        // A person as they were when named on a form (name, position and office
        // are frozen), or an outsider who has no IMIS account.
        Schema::create('signatories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name');
            $table->string('position')->nullable();
            $table->string('office')->nullable();
            $table->timestamp('snapshot_at')->useCurrent();
            $table->unsignedInteger('legacy_user_record_id')->nullable()->unique();
            $table->unsignedInteger('legacy_guest_id')->nullable()->unique();
        });

        Schema::create('pcr_forms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('form_template_id')->constrained('form_templates');
            $table->foreignId('form_template_version_id')->nullable()->constrained('form_template_versions')->nullOnDelete();
            $table->foreignId('user_id')->constrained('users');
            $table->foreignId('supervisor_id')->nullable()->constrained('signatories')->nullOnDelete();
            $table->foreignId('agency_head_id')->nullable()->constrained('signatories')->nullOnDelete();
            $table->foreignId('office_head_id')->nullable()->constrained('signatories')->nullOnDelete();
            $table->foreignId('cascaded_from')->nullable()->constrained('pcr_forms')->cascadeOnDelete();
            $table->string('period_name', 50);
            $table->date('period_start')->nullable();
            $table->date('period_end')->nullable();
            $table->string('status', 20)->default('draft');
            $table->json('data')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->unsignedInteger('legacy_id')->nullable()->unique();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['user_id', 'status']);
            $table->index(['status', 'period_start']);
        });

        // A copy of the form each time it was submitted, approved or completed.
        Schema::create('form_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pcr_form_id')->constrained('pcr_forms')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event', 30);
            $table->string('status', 20);
            $table->json('data')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->unsignedInteger('legacy_id')->nullable()->unique();
        });

        Schema::create('pcr_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pcr_form_id')->constrained('pcr_forms')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('type', 50);
            $table->text('message');
            $table->timestamp('read_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->unsignedInteger('legacy_id')->nullable()->unique();

            $table->index(['user_id', 'read_at']);
        });

        // Summary of Standards: the objective / indicator / target wording
        // people pick from while writing a form.
        Schema::create('standards', function (Blueprint $table) {
            $table->id();
            $table->string('strategic_objective')->nullable();
            $table->text('indicator')->nullable();
            $table->text('target')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('legacy_id')->nullable()->unique();
        });

        if (DB::getDriverName() === 'mysql') {
            Schema::table('standards', function (Blueprint $table) {
                $table->fullText('strategic_objective');
                $table->fullText('indicator');
                $table->fullText('target');
            });
        }
    }

    public function down(): void
    {
        foreach (['standards', 'pcr_notifications', 'form_revisions', 'pcr_forms', 'signatories', 'form_functions', 'form_template_versions', 'form_templates', 'form_types'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};

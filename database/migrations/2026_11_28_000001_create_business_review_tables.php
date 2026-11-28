<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private function scoped(Blueprint $t): void
    {
        $t->id();
        $t->foreignId('tenant_id')->constrained();
        $t->foreignId('branch_id')->constrained('branches');
        $t->timestamps();
    }

    public function up(): void
    {
        if (Schema::getConnection()->getName() === 'hims') {
            throw new LogicException('Use the local reporting database for BRM migrations.');
        }
        Schema::create('brm_entity_mappings', function (Blueprint $t) {
            $this->scoped($t);
            $t->string('source_entity', 80);
            $t->string('reporting_entity', 80);
            $t->date('effective_from');
            $t->date('effective_to')->nullable();
            $t->foreignId('approved_by')->constrained('users');
            $t->unique(['tenant_id', 'branch_id', 'source_entity', 'effective_from'], 'brm_entity_version');
        });
        Schema::create('brm_speciality_mappings', function (Blueprint $t) {
            $this->scoped($t);
            $t->string('source_speciality', 100);
            $t->string('reporting_speciality', 100);
            $t->date('effective_from');
            $t->date('effective_to')->nullable();
            $t->foreignId('approved_by')->constrained('users');
            $t->unique(['tenant_id', 'branch_id', 'source_speciality', 'effective_from'], 'brm_speciality_version');
        });
        Schema::create('brm_batches', function (Blueprint $t) {
            $this->scoped($t);
            $t->date('day');
            $t->string('source', 80);
            $t->string('revision', 100);
            $t->json('provenance')->nullable();
            $t->json('metrics');
            $t->json('dimensions');
            $t->boolean('current')->default(true);
            $t->foreignId('verified_by')->constrained('users');
            $t->unique(['tenant_id', 'branch_id', 'day', 'source', 'revision'], 'brm_batch_revision');
            $t->index(['tenant_id', 'branch_id', 'current', 'day'], 'brm_batch_day');
        });
        Schema::create('brm_snapshots', function (Blueprint $t) {
            $t->id();
            $t->foreignId('batch_id')->constrained('brm_batches')->cascadeOnDelete();
            $t->string('metric', 64);
            foreach (['entity', 'department', 'speciality', 'patient_category', 'revenue_category'] as $key) {
                $t->string($key, 100)->default('');
            }
            $t->decimal('value', 19, 4);
            $t->string('source_record', 160);
            $t->unique(['batch_id', 'metric', 'source_record']);
        });
        Schema::create('brm_targets', function (Blueprint $t) {
            $this->scoped($t);
            $t->date('month');
            $t->string('financial_year', 9);
            $t->string('department', 80)->default('');
            $t->string('speciality', 100)->default('');
            $t->string('metric', 64);
            $t->decimal('value', 19, 4);
            $t->unsignedInteger('version');
            $t->string('proration', 24);
            $t->string('status', 20);
            $t->foreignId('created_by')->constrained('users');
            $t->foreignId('approved_by')->nullable()->constrained('users');
            $t->unique(['tenant_id', 'branch_id', 'month', 'department', 'speciality', 'metric', 'version'], 'brm_target_version');
        });
        Schema::create('brm_target_history', function (Blueprint $t) {
            $t->id();
            $t->foreignId('target_id')->constrained('brm_targets');
            $t->foreignId('actor_id')->constrained('users');
            $t->string('status', 20);
            $t->timestamps();
        });
        Schema::create('brm_reconciliations', function (Blueprint $t) {
            $this->scoped($t);
            $t->date('period_from');
            $t->date('period_to');
            $t->string('department', 80)->default('');
            $t->string('metric', 100);
            $t->string('definition');
            $t->string('reference');
            $t->decimal('reference_value', 19, 4)->nullable();
            $t->decimal('source_value', 19, 4)->nullable();
            $t->string('batch_reference')->nullable();
            $t->string('owner', 100);
            $t->string('status', 40);
            $t->string('approval_status', 30);
            $t->text('explanation')->nullable();
            $t->foreignId('reviewed_by')->nullable()->constrained('users');
            $t->unique(['tenant_id', 'branch_id', 'period_from', 'period_to', 'definition', 'metric'], 'brm_recon_control');
        });
        Schema::create('brm_meetings', function (Blueprint $t) {
            $this->scoped($t);
            $t->string('department', 80)->default('');
            $t->string('title');
            $t->date('meeting_date');
            $t->foreignId('created_by')->constrained('users');
        });
        Schema::create('brm_actions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('meeting_id')->constrained('brm_meetings');
            $t->string('title');
            $t->foreignId('owner_id')->constrained('users');
            $t->date('due_date');
            $t->string('status', 24);
            $t->timestamps();
        });
        Schema::create('brm_action_updates', function (Blueprint $t) {
            $t->id();
            $t->foreignId('action_id')->constrained('brm_actions');
            $t->foreignId('actor_id')->constrained('users');
            $t->text('comment')->nullable();
            $t->json('changes');
            $t->timestamps();
        });
        Schema::create('brm_attachments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('update_id')->constrained('brm_action_updates');
            $t->string('path');
            $t->string('name');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        if (Schema::getConnection()->getName() === 'hims') {
            throw new LogicException('Use the local reporting database for BRM migrations.');
        }
        foreach (['attachments', 'action_updates', 'actions', 'meetings', 'reconciliations', 'target_history', 'targets', 'snapshots', 'batches', 'speciality_mappings', 'entity_mappings'] as $name) {
            Schema::dropIfExists('brm_'.$name);
        }
    }
};

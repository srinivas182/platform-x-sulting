<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Email and WhatsApp are two separate permissions.
        Schema::table('people', function (Blueprint $table): void {
            $table->boolean('may_whatsapp')->default(false);
            $table->string('whatsapp_note', 400)->nullable();
        });
        Schema::table('enquiries', fn (Blueprint $table) => $table->boolean('may_whatsapp')->default(false));
        Schema::create('whatsapp_templates', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120);
            $table->string('language', 12);
            $table->string('category', 20);
            $table->string('status', 20);
            $table->text('body');
            $table->unsignedSmallInteger('blanks')->default(0);
            $table->timestamp('seen_at');
            $table->timestamps();
            $table->unique(['name', 'language']);
        });
        Schema::create('campaigns', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 12)->unique();
            $table->string('name', 120);
            $table->string('channel', 10)->default('email');
            $table->string('goal', 10)->default('check');
            $table->jsonb('audience')->default('{}');
            $table->string('subject', 120)->nullable();
            $table->string('subject_b', 120)->nullable();
            $table->text('body')->nullable();
            $table->string('button', 60)->nullable();
            $table->string('link', 200)->nullable();
            $table->foreignId('template_id')->nullable()->constrained('whatsapp_templates')->nullOnDelete();
            $table->string('status', 10)->default('draft')->index();
            $table->timestamp('send_at')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->unsignedInteger('tested_revision')->nullable();
            $table->unsignedInteger('counted')->nullable();
            $table->string('asked_by', 120)->nullable();
            $table->string('approved_by', 120)->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->string('note', 300)->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
        Schema::create('workflows', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120);
            $table->string('trigger', 20)->index();
            $table->string('trigger_value', 20)->nullable();
            $table->jsonb('conditions')->default('[]');
            $table->jsonb('steps')->default('[]');
            $table->jsonb('ends')->default('[]');
            $table->string('status', 10)->default('draft')->index();
            $table->unsignedInteger('revision')->default(1);
            $table->unsignedInteger('tested_revision')->nullable();
            $table->string('asked_by', 120)->nullable();
            $table->string('on_by', 120)->nullable();
            $table->timestamp('on_at')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
        });
        Schema::create('workflow_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workflow_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lead_id')->constrained();
            // One event starts one workflow once, however often we hear about it.
            $table->string('event', 60);
            $table->jsonb('steps');
            $table->jsonb('ends');
            $table->string('stage', 12);
            $table->unsignedSmallInteger('at')->default(0);
            $table->unsignedSmallInteger('depth')->default(0);
            $table->unsignedSmallInteger('tries')->default(0);
            $table->string('status', 10)->default('going')->index();
            $table->timestamp('wake_at')->nullable();
            $table->string('reason', 300)->nullable();
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();
            $table->unique(['workflow_id', 'event']);
            $table->index(['status', 'wake_at']);
        });
        Schema::create('workflow_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('run_id')->constrained('workflow_runs')->cascadeOnDelete();
            $table->unsignedSmallInteger('step');
            $table->string('result', 10);
            $table->string('text', 500);
            $table->timestamp('created_at')->useCurrent();
        });
        Schema::create('outbox', function (Blueprint $table): void {
            $table->id();
            $table->string('token', 40)->unique();
            $table->foreignId('person_id')->constrained('people');
            $table->foreignId('campaign_id')->nullable()->constrained();
            $table->foreignId('run_id')->nullable()->constrained('workflow_runs')->nullOnDelete();
            $table->unsignedSmallInteger('step')->nullable();
            $table->string('channel', 10);
            $table->string('kind', 10);
            $table->string('version', 1)->default('a');
            $table->jsonb('content')->default('{}');
            $table->string('status', 10)->default('queued')->index();
            $table->string('reason', 200)->nullable();
            $table->string('external_id', 190)->nullable()->index();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('clicked_at')->nullable();
            $table->timestamp('stopped_at')->nullable();
            $table->timestamps();
            $table->unique(['campaign_id', 'person_id']);
            $table->unique(['run_id', 'step']);
            $table->index(['person_id', 'kind', 'sent_at']);
        });
    }

    public function down(): void
    {
        foreach (['outbox', 'workflow_logs', 'workflow_runs', 'workflows', 'campaigns', 'whatsapp_templates'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('enquiries', fn (Blueprint $table) => $table->dropColumn('may_whatsapp'));
        Schema::table('people', fn (Blueprint $table) => $table->dropColumn(['may_whatsapp', 'whatsapp_note']));
    }
};

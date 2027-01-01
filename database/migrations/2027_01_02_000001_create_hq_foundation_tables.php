<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->text('two_factor_secret')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
            $table->timestamp('two_factor_confirmed_at')->nullable();
        });

        Schema::create('invitations', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->index();
            $table->jsonb('roles');
            $table->string('token_hash', 64)->unique();
            $table->foreignId('invited_by')->constrained('users');
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('withdrawn_at')->nullable();
            $table->timestamps();
        });

        // One row per change. The newest row whose start date has passed is in force,
        // so a later change can never alter what applied before.
        Schema::create('setting_values', function (Blueprint $table): void {
            $table->id();
            $table->string('key')->index();
            $table->jsonb('value');
            $table->timestamp('starts_at');
            $table->string('reason')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->timestamp('created_at')->useCurrent();
            $table->index(['key', 'starts_at']);
        });

        Schema::create('integration_connections', function (Blueprint $table): void {
            $table->id();
            $table->string('provider')->unique();
            $table->text('credentials');
            $table->string('status')->default('untested');
            $table->string('last_message')->nullable();
            $table->timestamp('last_tested_at')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users');
            $table->timestamps();
        });

        Schema::create('audit_entries', function (Blueprint $table): void {
            $table->id();
            $table->timestamp('occurred_at')->useCurrent()->index();
            $table->unsignedBigInteger('actor_id')->nullable()->index();
            $table->string('actor_name');
            $table->string('area')->index();
            $table->string('action');
            $table->string('summary');
            $table->string('subject_type')->nullable();
            $table->string('subject_id')->nullable();
            $table->jsonb('changes')->nullable();
            $table->boolean('is_money')->default(false);
            $table->string('ip', 45)->nullable();
            $table->index(['subject_type', 'subject_id']);
        });

        // The database itself refuses to change history, even for the application.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION audit_entries_locked() RETURNS trigger AS $$
            BEGIN RAISE EXCEPTION 'History cannot be changed or deleted'; END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER audit_entries_no_change BEFORE UPDATE OR DELETE ON audit_entries
                FOR EACH ROW EXECUTE FUNCTION audit_entries_locked();
            CREATE TRIGGER audit_entries_no_truncate BEFORE TRUNCATE ON audit_entries
                FOR EACH STATEMENT EXECUTE FUNCTION audit_entries_locked();
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_entries');
        DB::unprepared('DROP FUNCTION IF EXISTS audit_entries_locked()');
        Schema::dropIfExists('integration_connections');
        Schema::dropIfExists('setting_values');
        Schema::dropIfExists('invitations');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at']));
    }
};

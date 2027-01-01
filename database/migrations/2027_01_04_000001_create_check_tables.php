<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('checks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('service_id')->unique()->constrained();
            $table->string('slug')->unique();
            $table->string('name');
            $table->jsonb('definition');
            $table->unsignedInteger('revision')->default(1);
            $table->foreignId('updated_by')->nullable()->constrained('users');
            $table->timestamps();
        });
        // An approved version never changes, so an old result always means what it meant on the day.
        Schema::create('check_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('check_id')->constrained();
            $table->unsignedInteger('number');
            $table->jsonb('definition');
            $table->foreignId('approved_by')->constrained('users');
            $table->string('approver_name');
            $table->string('approver_role');
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['check_id', 'number']);
        });
        // Answers are kept without a name until the visitor asks for the report.
        Schema::create('check_results', function (Blueprint $table): void {
            $table->id();
            $table->string('token', 48)->unique();
            $table->foreignId('check_version_id')->constrained();
            $table->foreignId('sector_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('enquiry_id')->nullable()->constrained()->cascadeOnDelete();
            $table->jsonb('answers');
            $table->jsonb('result');
            $table->jsonb('source');
            $table->timestamp('created_at')->useCurrent()->index();
        });
        // How many people reached each question. Counts only, no people.
        Schema::create('check_steps', function (Blueprint $table): void {
            $table->foreignId('check_id')->constrained()->cascadeOnDelete();
            $table->string('question', 40);
            $table->unsignedInteger('reached')->default(0);
            $table->primary(['check_id', 'question']);
        });
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION keep_check_versions() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN RAISE EXCEPTION 'An approved version cannot be changed or deleted'; END $$;
            CREATE TRIGGER check_versions_locked BEFORE UPDATE OR DELETE ON check_versions FOR EACH ROW EXECUTE FUNCTION keep_check_versions();
        SQL);
    }

    public function down(): void
    {
        foreach (['check_steps', 'check_results', 'check_versions', 'checks'] as $table) {
            Schema::dropIfExists($table);
        }
        DB::unprepared('DROP FUNCTION IF EXISTS keep_check_versions()');
    }
};

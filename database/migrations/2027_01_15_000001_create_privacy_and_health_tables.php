<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('permission_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('person_id')->constrained('people');
            $table->string('channel', 10);
            $table->boolean('given');
            $table->string('note', 300)->nullable();
            $table->string('by_name', 120);
            $table->timestamp('created_at')->useCurrent();
            $table->index(['person_id', 'id']);
        });
        Schema::create('privacy_requests', function (Blueprint $table): void {
            $table->id();
            $table->string('reference', 12)->unique();
            $table->string('token', 48)->unique();
            $table->string('kind', 10);
            $table->foreignId('person_id')->nullable()->constrained('people')->nullOnDelete();
            $table->string('name', 120);
            $table->string('email', 190)->nullable()->index();
            $table->text('details')->nullable();
            $table->string('checked_how', 300)->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->date('due_on');
            $table->string('status', 10)->default('open')->index();
            $table->string('outcome', 500)->nullable();
            $table->string('done_by', 120)->nullable();
            $table->timestamp('done_at')->nullable();
            $table->timestamp('ready_until')->nullable();
            $table->timestamps();
        });
        // Only a scrambled form of the address, so an import can be stopped without keeping who it was.
        Schema::create('erased_contacts', function (Blueprint $table): void {
            $table->string('hash', 64)->primary();
            $table->timestamp('created_at')->useCurrent();
        });
        Schema::create('troubles', function (Blueprint $table): void {
            $table->id();
            $table->string('kind', 10);
            $table->string('what', 200);
            $table->date('day')->index();
            $table->unsignedInteger('times')->default(1);
            $table->timestamp('last_at');
            $table->unique(['kind', 'what', 'day']);
        });
        Schema::table('payees', fn (Blueprint $table) => $table->timestamp('changed_at')->nullable());
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION keep_permission_events() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN RAISE EXCEPTION 'The record of permission cannot be changed'; END $$;
            CREATE TRIGGER permission_events_locked BEFORE UPDATE OR DELETE ON permission_events FOR EACH ROW EXECUTE FUNCTION keep_permission_events();
            INSERT INTO permission_events (person_id, channel, given, note, by_name, created_at)
                SELECT id, 'email', may_market, left(permission_note, 300), 'Before this record started', updated_at FROM people WHERE may_market OR permission_note IS NOT NULL
                UNION ALL SELECT id, 'whatsapp', may_whatsapp, left(whatsapp_note, 300), 'Before this record started', updated_at FROM people WHERE may_whatsapp OR whatsapp_note IS NOT NULL;
        SQL);
    }

    public function down(): void
    {
        Schema::table('payees', fn (Blueprint $table) => $table->dropColumn('changed_at'));
        foreach (['troubles', 'erased_contacts', 'privacy_requests', 'permission_events'] as $t) {
            Schema::dropIfExists($t);
        }
        DB::unprepared('DROP FUNCTION IF EXISTS keep_permission_events()');
    }
};

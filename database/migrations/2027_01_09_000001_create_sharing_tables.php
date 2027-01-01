<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('share_cards', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120);
            $table->foreignId('service_id')->nullable()->constrained();
            $table->foreignId('sector_id')->nullable()->constrained();
            $table->string('campaign', 80)->nullable();
            $table->string('headline', 90);
            $table->string('line', 140);
            $table->string('look', 10)->default('navy');
            $table->jsonb('texts');
            $table->string('status', 10)->default('draft')->index();
            $table->timestamp('live_from')->nullable();
            $table->timestamp('live_until')->nullable();
            $table->string('asked_by', 120)->nullable();
            $table->string('approved_by', 120)->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->string('note', 300)->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });
        Schema::create('share_terms', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('version')->unique();
            $table->text('body');
            $table->string('checked_by', 160);
            $table->string('published_by', 120);
            $table->timestamp('published_at');
        });
        Schema::create('share_links', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 12)->unique();
            // A lead or customer, or a member of staff. Staff links never earn.
            $table->foreignId('person_id')->nullable()->unique()->constrained('people');
            $table->foreignId('user_id')->nullable()->unique()->constrained('users');
            $table->boolean('show_name')->default(true);
            $table->foreignId('terms_id')->nullable()->constrained('share_terms');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('paused_at')->nullable();
            $table->string('paused_reason', 300)->nullable();
            $table->timestamps();
        });
        // Totals only. Nothing about the visitor is kept.
        Schema::create('share_opens', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('link_id')->constrained('share_links')->cascadeOnDelete();
            $table->foreignId('card_id')->nullable()->constrained('share_cards')->cascadeOnDelete();
            $table->string('channel', 12)->default('link');
            $table->date('day');
            $table->unsignedInteger('opens')->default(0);
        });
        DB::statement('CREATE UNIQUE INDEX share_opens_once ON share_opens (link_id, COALESCE(card_id, 0), channel, day)');
        Schema::create('referrals', function (Blueprint $table): void {
            $table->id();
            $table->string('reference', 12)->unique();
            $table->foreignId('link_id')->constrained('share_links');
            $table->foreignId('card_id')->nullable()->constrained('share_cards')->nullOnDelete();
            $table->string('channel', 12)->default('link');
            $table->foreignId('check_result_id')->nullable()->unique()->constrained('check_results')->nullOnDelete();
            $table->foreignId('lead_id')->nullable()->unique()->constrained();
            $table->timestamp('first_visit_at');
            $table->timestamp('expires_at')->nullable();
            $table->string('review', 10)->default('clear')->index();
            $table->jsonb('flags')->default('[]');
            $table->string('review_note', 300)->nullable();
            $table->string('reviewed_by', 120)->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->jsonb('declaration')->nullable();
            $table->timestamps();
        });
        // Everyone we already know gets a link too.
        foreach (DB::table('people')->whereNull('merged_into_id')->pluck('id') as $id) {
            DB::table('share_links')->insert(['code' => Str::lower(Str::random(8)), 'person_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION keep_share_terms() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN RAISE EXCEPTION 'Published terms cannot be changed. Publish a new version'; END $$;
            CREATE TRIGGER share_terms_locked BEFORE UPDATE OR DELETE ON share_terms FOR EACH ROW EXECUTE FUNCTION keep_share_terms();
        SQL);
    }

    public function down(): void
    {
        foreach (['referrals', 'share_opens', 'share_links', 'share_terms', 'share_cards'] as $t) {
            Schema::dropIfExists($t);
        }
        DB::unprepared('DROP FUNCTION IF EXISTS keep_share_terms()');
    }
};

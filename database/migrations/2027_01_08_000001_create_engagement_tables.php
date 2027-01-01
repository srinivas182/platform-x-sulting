<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('proposals', fn (Blueprint $table) => $table->foreignId('drafter_id')->nullable()->constrained('users'));
        Schema::create('engagement_templates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('service_id')->nullable()->unique()->constrained();
            $table->string('name');
            $table->jsonb('items');
            $table->timestamps();
        });
        Schema::create('engagements', function (Blueprint $table): void {
            $table->id();
            $table->string('reference', 12)->unique();
            $table->foreignId('proposal_id')->nullable()->unique()->constrained();
            $table->foreignId('lead_id')->constrained();
            $table->foreignId('service_id')->nullable()->constrained();
            $table->string('title', 160);
            $table->string('stage')->default('setup')->index();
            $table->timestamp('stage_at');
            $table->foreignId('owner_id')->nullable()->constrained('users');
            $table->date('due_on')->nullable();
            $table->string('next_step', 200)->nullable();
            $table->date('next_on')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->string('no_value_reason', 300)->nullable();
            $table->string('story', 10)->nullable();
            $table->timestamp('story_at')->nullable();
            $table->string('story_by', 120)->nullable();
            $table->timestamps();
        });
        // Everyone who may open an engagement. An invited person is linked when they join.
        Schema::create('engagement_members', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('engagement_id')->constrained()->cascadeOnDelete();
            $table->string('side');
            $table->foreignId('user_id')->nullable()->constrained();
            $table->string('name', 120);
            $table->string('email', 190);
            $table->boolean('main')->default(false);
            $table->foreignId('partner_id')->nullable()->constrained();
            $table->string('job', 160)->nullable();
            $table->date('until')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamp('seen_at')->nullable();
            $table->timestamps();
            $table->unique(['engagement_id', 'email']);
            $table->index('user_id');
        });
        Schema::create('engagement_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('engagement_id')->constrained()->cascadeOnDelete();
            $table->string('kind');
            $table->string('stage');
            $table->string('title', 200);
            $table->text('body')->nullable();
            $table->foreignId('member_id')->nullable()->constrained('engagement_members')->nullOnDelete();
            $table->string('level', 10)->nullable();
            $table->date('due_on')->nullable();
            $table->boolean('shared')->default(false);
            $table->string('status')->default('open')->index();
            $table->string('answer', 500)->nullable();
            $table->string('done_by', 120)->nullable();
            $table->timestamp('done_at')->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });
        Schema::create('engagement_papers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('engagement_id')->constrained()->cascadeOnDelete();
            $table->boolean('finding')->default(false);
            $table->string('title', 160);
            $table->text('body')->nullable();
            $table->jsonb('file')->nullable();
            $table->string('status')->default('draft')->index();
            $table->boolean('for_partners')->default(false);
            $table->string('side')->default('team');
            $table->foreignId('author_id')->constrained('users');
            $table->string('author_name', 120);
            $table->foreignId('reviewer_id')->nullable()->constrained('users');
            $table->string('reviewer_name', 120)->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note', 500)->nullable();
            $table->timestamp('shared_at')->nullable();
            $table->timestamps();
        });
        Schema::create('engagement_values', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('engagement_id')->constrained()->cascadeOnDelete();
            $table->string('title', 200);
            $table->string('kind');
            $table->string('often')->default('once');
            $table->string('start', 300);
            $table->string('method', 500);
            $table->string('owner_name', 120);
            $table->bigInteger('found_cents');
            $table->bigInteger('approved_cents')->nullable();
            $table->string('approved_by', 120)->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->bigInteger('result_cents')->nullable();
            $table->string('result_note', 500)->nullable();
            $table->date('result_on')->nullable();
            $table->jsonb('proof')->nullable();
            $table->string('query', 500)->nullable();
            $table->string('status')->default('found')->index();
            $table->string('reason', 300)->nullable();
            $table->foreignId('confirmed_user_id')->nullable()->constrained('users');
            $table->string('confirmed_by', 120)->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();
        });
        Schema::create('engagement_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('engagement_id')->constrained()->cascadeOnDelete();
            // Empty means the client conversation. Otherwise it is a private conversation with one partner.
            $table->foreignId('member_id')->nullable()->constrained('engagement_members')->cascadeOnDelete();
            $table->boolean('from_team');
            $table->foreignId('user_id')->constrained();
            $table->string('name', 120);
            $table->text('body');
            $table->timestamp('created_at')->useCurrent();
        });
        Schema::create('engagement_feedback', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('engagement_id')->constrained()->cascadeOnDelete();
            $table->string('point');
            $table->unsignedTinyInteger('score')->nullable();
            $table->string('words', 1000)->nullable();
            $table->string('by_name', 120)->nullable();
            $table->timestamp('asked_at');
            $table->timestamp('answered_at')->nullable();
            $table->unique(['engagement_id', 'point']);
        });
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION keep_realised_value() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF OLD.status = 'realised' THEN RAISE EXCEPTION 'Value the client confirmed cannot be changed or deleted'; END IF;
                IF TG_OP = 'DELETE' THEN RETURN OLD; END IF;
                IF NEW.status = 'realised' AND (NEW.confirmed_user_id IS NULL OR NEW.confirmed_at IS NULL OR NEW.result_cents IS NULL) THEN
                    RAISE EXCEPTION 'Only a client can confirm value';
                END IF;
                RETURN NEW;
            END $$;
            CREATE TRIGGER engagement_values_realised BEFORE UPDATE OR DELETE ON engagement_values FOR EACH ROW EXECUTE FUNCTION keep_realised_value();
        SQL);
    }

    public function down(): void
    {
        foreach (['engagement_feedback', 'engagement_messages', 'engagement_values', 'engagement_papers', 'engagement_items', 'engagement_members', 'engagements', 'engagement_templates'] as $t) {
            Schema::dropIfExists($t);
        }
        DB::unprepared('DROP FUNCTION IF EXISTS keep_realised_value()');
        Schema::table('proposals', fn (Blueprint $table) => $table->dropConstrainedForeignId('drafter_id'));
    }
};

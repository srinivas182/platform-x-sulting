<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 160);
            $table->string('name_key', 160)->index();
            $table->string('domain', 120)->nullable()->index();
            $table->string('town', 120)->nullable();
            $table->string('size', 10)->nullable();
            $table->foreignId('sector_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('is_public_sector')->default(false);
            $table->foreignId('merged_into_id')->nullable()->constrained('companies');
            $table->timestamps();
        });
        Schema::create('people', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 120);
            $table->string('email', 190)->nullable();
            $table->jsonb('other_emails')->default('[]');
            $table->string('phone', 40)->nullable();
            $table->string('phone_key', 20)->nullable()->index();
            $table->string('job', 120)->nullable();
            $table->boolean('may_market')->default(false);
            $table->string('permission_note', 300)->nullable();
            $table->foreignId('merged_into_id')->nullable()->constrained('people');
            $table->timestamps();
        });
        // One live record for each email address.
        DB::statement('CREATE UNIQUE INDEX people_email_once ON people (email) WHERE merged_into_id IS NULL');
        Schema::create('leads', function (Blueprint $table): void {
            $table->id();
            $table->string('reference', 12)->unique();
            $table->foreignId('person_id')->constrained('people');
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('service_id')->nullable()->constrained()->nullOnDelete();
            $table->string('stage')->default('new')->index();
            $table->timestamp('stage_at');
            $table->bigInteger('value_cents')->nullable();
            $table->foreignId('owner_id')->nullable()->constrained('users');
            $table->unsignedSmallInteger('score')->default(0)->index();
            $table->jsonb('score_why')->default('[]');
            $table->jsonb('source')->default('{}');
            $table->string('lost_reason', 200)->nullable();
            $table->timestamp('first_reply_at')->nullable();
            $table->timestamp('alerted_at')->nullable();
            $table->timestamp('escalated_at')->nullable();
            $table->timestamps();
        });
        Schema::create('activities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lead_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('person_id')->nullable()->constrained('people');
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind');
            $table->text('body');
            $table->jsonb('file')->nullable();
            $table->date('due_on')->nullable();
            $table->timestamp('done_at')->nullable();
            $table->foreignId('user_id')->nullable()->constrained();
            $table->string('by_name', 120);
            $table->timestamp('happened_at')->index();
            $table->timestamps();
            $table->index(['kind', 'done_at', 'due_on']);
        });
        // Everything a merge moved, so it can be undone.
        Schema::create('crm_merges', function (Blueprint $table): void {
            $table->id();
            $table->string('type');
            $table->unsignedBigInteger('keeper_id');
            $table->unsignedBigInteger('gone_id');
            $table->jsonb('moved');
            $table->jsonb('before');
            $table->string('by_name', 120);
            $table->timestamp('undone_at')->nullable();
            $table->timestamps();
        });
        Schema::create('crm_not_same', function (Blueprint $table): void {
            $table->string('type');
            $table->unsignedBigInteger('a_id');
            $table->unsignedBigInteger('b_id');
            $table->primary(['type', 'a_id', 'b_id']);
        });
        Schema::table('enquiries', function (Blueprint $table): void {
            $table->foreignId('lead_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('person_id')->nullable()->constrained('people')->nullOnDelete();
            $table->dropColumn(['status', 'first_reply_at']);
        });
        Schema::table('check_results', fn (Blueprint $table) => $table->unsignedSmallInteger('opens')->default(0));
    }

    public function down(): void
    {
        Schema::table('check_results', fn (Blueprint $table) => $table->dropColumn('opens'));
        Schema::table('enquiries', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('lead_id');
            $table->dropConstrainedForeignId('person_id');
            $table->string('status')->default('new')->index();
            $table->timestamp('first_reply_at')->nullable();
        });
        foreach (['crm_not_same', 'crm_merges', 'activities', 'leads', 'people', 'companies'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};

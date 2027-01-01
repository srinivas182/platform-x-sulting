<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partners', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('field');
            $table->string('summary', 400);
            $table->string('website')->nullable();
            $table->date('agreement_signed_on')->nullable();
            $table->boolean('may_name')->default(false);
            $table->timestamps();
        });
        Schema::create('services', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 4)->unique();
            $table->string('slug')->unique();
            $table->unsignedSmallInteger('position');
            $table->string('problem');
            $table->string('name');
            $table->string('question');
            $table->string('summary', 400);
            $table->string('first_step');
            $table->string('check_name');
            $table->string('delivery');
            $table->boolean('earns_commission');
            $table->jsonb('content');
            $table->string('lead_name')->nullable();
            $table->foreignId('partner_id')->nullable()->constrained()->nullOnDelete();
            $table->string('duration')->nullable();
            $table->bigInteger('price_cents')->nullable();
            $table->timestamp('price_approved_at')->nullable();
            $table->timestamp('scoring_approved_at')->nullable();
            $table->timestamp('live_at')->nullable();
            $table->timestamps();
        });
        Schema::create('sectors', function (Blueprint $table): void {
            $table->id();
            $table->string('slug')->unique();
            $table->unsignedSmallInteger('position');
            $table->string('name');
            $table->string('summary', 400);
            $table->jsonb('content');
            $table->boolean('is_public')->default(true);
            $table->timestamps();
        });
        Schema::create('pages', function (Blueprint $table): void {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->string('title');
            $table->string('description', 300)->default('');
            $table->jsonb('blocks');
            $table->unsignedInteger('revision')->default(1);
            $table->timestamp('review_asked_at')->nullable();
            $table->foreignId('review_asked_by')->nullable()->constrained('users');
            $table->foreignId('updated_by')->nullable()->constrained('users');
            $table->timestamps();
        });
        // What visitors see is the newest version whose time has come. Scheduling needs no background job.
        Schema::create('page_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('page_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('description', 300);
            $table->jsonb('blocks');
            $table->timestamp('live_from');
            $table->foreignId('published_by')->constrained('users');
            $table->timestamp('created_at')->useCurrent();
            $table->index(['page_id', 'live_from']);
        });
        Schema::create('articles', function (Blueprint $table): void {
            $table->id();
            $table->string('slug')->unique();
            $table->string('kind');
            $table->string('title');
            $table->string('summary', 400);
            $table->text('body');
            $table->string('author_name')->nullable();
            $table->string('author_role')->nullable();
            $table->jsonb('sources')->default('[]');
            $table->foreignId('sector_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('service_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('client_approved')->default(false);
            $table->string('reviewer_name')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->timestamps();
        });
        Schema::create('enquiries', function (Blueprint $table): void {
            $table->id();
            $table->string('reference', 12)->unique();
            $table->string('name');
            $table->string('email')->index();
            $table->string('phone')->nullable();
            $table->string('company')->nullable();
            $table->text('message');
            $table->foreignId('service_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('sector_id')->nullable()->constrained()->nullOnDelete();
            $table->jsonb('source');
            $table->boolean('may_market')->default(false);
            $table->string('consent_text', 300);
            $table->string('status')->default('new')->index();
            $table->timestamp('first_reply_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['enquiries', 'articles', 'page_versions', 'pages', 'sectors', 'services', 'partners'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};

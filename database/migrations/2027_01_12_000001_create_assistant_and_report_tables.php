<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Totals for a day. There is nothing here about a visitor.
        Schema::create('page_views', function (Blueprint $table): void {
            $table->id();
            $table->date('day');
            $table->string('path', 120);
            $table->string('channel', 40)->default('');
            $table->unsignedInteger('views')->default(0);
            $table->unsignedInteger('visits')->default(0);
            $table->unique(['day', 'path', 'channel']);
        });
        Schema::create('ready_answers', function (Blueprint $table): void {
            $table->id();
            $table->string('question', 200);
            $table->text('answer');
            $table->string('link', 200)->nullable();
            $table->string('approved_by', 120)->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->string('written_by', 120);
            $table->timestamps();
        });
        Schema::create('chats', function (Blueprint $table): void {
            $table->id();
            $table->string('kind', 5);
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('lead_id')->nullable()->constrained()->nullOnDelete();
            $table->string('page', 120)->nullable();
            $table->string('status', 10)->default('open');
            $table->timestamps();
            $table->index(['kind', 'updated_at']);
        });
        Schema::create('chat_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('chat_id')->constrained()->cascadeOnDelete();
            $table->string('who', 5);
            $table->text('body');
            $table->jsonb('extra')->default('{}');
            $table->string('by', 8)->nullable();
            $table->boolean('sure')->default(true);
            $table->boolean('helped')->nullable();
            $table->string('checked_by', 120)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['who', 'sure']);
        });
        Schema::create('work_costs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('engagement_id')->constrained();
            $table->string('text', 200);
            $table->bigInteger('cents');
            $table->date('spent_on');
            $table->string('by_name', 120);
            $table->timestamps();
        });
        Schema::create('report_mails', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('view', 12);
            $table->string('every', 6);
            $table->date('next_on')->index();
            $table->timestamps();
            $table->unique(['user_id', 'view']);
        });
    }

    public function down(): void
    {
        foreach (['report_mails', 'work_costs', 'chat_messages', 'chats', 'ready_answers', 'page_views'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};

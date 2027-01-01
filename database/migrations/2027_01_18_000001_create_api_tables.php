<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_keys', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 80);
            // The start is shown so people can tell keys apart. The key itself is never stored.
            $table->string('start', 12);
            $table->string('hash', 64)->unique();
            $table->json('rights');
            $table->date('expires_on');
            $table->string('made_by', 120);
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();
        });
        // The same request sent twice gives the same answer, and makes one lead.
        Schema::create('api_repeats', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('api_key_id')->constrained()->cascadeOnDelete();
            $table->string('repeat_key', 100);
            $table->string('hash', 64);
            $table->string('reference', 20)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
            $table->unique(['api_key_id', 'repeat_key']);
        });
        Schema::create('api_hooks', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 80);
            $table->string('url', 500);
            $table->text('secret');
            $table->json('events');
            $table->timestamp('paused_at')->nullable();
            $table->string('paused_why', 200)->nullable();
            $table->timestamps();
        });
        Schema::create('api_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('hook_id')->constrained('api_hooks')->cascadeOnDelete();
            $table->string('uid', 40)->unique();
            $table->string('event', 40);
            $table->text('body');
            $table->string('status', 10)->default('waiting');
            $table->unsignedTinyInteger('tries')->default(0);
            $table->string('answer', 120)->nullable();
            $table->timestamp('next_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->index(['hook_id', 'id']);
            $table->index(['status', 'next_at']);
        });
        foreach (['leads', 'people', 'companies', 'invoices'] as $t) {
            Schema::table($t, fn (Blueprint $table) => $table->index(['updated_at', 'id']));
        }
    }

    public function down(): void
    {
        foreach (['leads', 'people', 'companies', 'invoices'] as $t) {
            Schema::table($t, fn (Blueprint $table) => $table->dropIndex(['updated_at', 'id']));
        }
        foreach (['api_deliveries', 'api_hooks', 'api_repeats', 'api_keys'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};

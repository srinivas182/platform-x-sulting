<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS btree_gist');
        Schema::create('booking_hosts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained();
            $table->boolean('active')->default(false);
            $table->jsonb('hours');
            $table->jsonb('service_ids')->default('[]');
            $table->jsonb('sector_ids')->default('[]');
            $table->jsonb('languages')->default('["English"]');
            $table->unsignedSmallInteger('notice_hours')->default(24);
            $table->unsignedSmallInteger('gap_minutes')->default(15);
            $table->unsignedSmallInteger('most_a_day')->default(5);
            $table->jsonb('away')->default('[]');
            $table->text('meet_url')->nullable();
            $table->text('calendar_url')->nullable();
            $table->jsonb('calendar_busy')->default('[]');
            $table->timestamp('calendar_read_at')->nullable();
            $table->string('calendar_problem')->nullable();
            $table->timestamps();
        });
        Schema::create('bookings', function (Blueprint $table): void {
            $table->id();
            $table->string('reference', 12)->unique();
            $table->string('token', 48)->unique();
            $table->foreignId('host_id')->constrained('booking_hosts');
            $table->foreignId('enquiry_id')->constrained()->cascadeOnDelete();
            $table->string('mode');
            $table->string('language');
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->string('status')->default('booked')->index();
            $table->unsignedSmallInteger('moves')->default(0);
            $table->string('cancel_reason', 300)->nullable();
            $table->string('next_step', 300)->nullable();
            $table->date('next_on')->nullable();
            $table->timestamp('reminded_day_at')->nullable();
            $table->timestamp('reminded_hour_at')->nullable();
            $table->timestamps();
            $table->index(['host_id', 'starts_at']);
        });
        // The database refuses two meetings for one person at the same time, however fast two visitors click.
        DB::statement("ALTER TABLE bookings ADD CONSTRAINT bookings_no_clash EXCLUDE USING gist (host_id WITH =, tsrange(starts_at, ends_at) WITH &&) WHERE (status = 'booked')");
    }

    public function down(): void
    {
        Schema::dropIfExists('bookings');
        Schema::dropIfExists('booking_hosts');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            $table->string('billing_address', 400)->nullable();
            $table->string('vat_number', 20)->nullable();
        });
        Schema::create('proposal_templates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('service_id')->nullable()->unique()->constrained();
            $table->string('name');
            $table->jsonb('content');
            $table->text('terms');
            $table->string('terms_checked_by', 160)->nullable();
            $table->timestamp('terms_checked_at')->nullable();
            $table->timestamps();
        });
        Schema::create('proposals', function (Blueprint $table): void {
            $table->id();
            $table->string('reference', 12)->unique();
            $table->string('token', 48)->unique();
            $table->foreignId('lead_id')->constrained();
            $table->foreignId('template_id')->nullable()->constrained('proposal_templates')->nullOnDelete();
            $table->string('title', 160);
            $table->string('status')->default('draft')->index();
            $table->unsignedInteger('revision')->default(1);
            $table->jsonb('content');
            $table->text('terms');
            $table->decimal('discount', 5, 2)->default(0);
            $table->decimal('vat_rate', 5, 2)->default(0);
            foreach (['subtotal_cents', 'discount_cents', 'vat_cents', 'total_cents'] as $c) {
                $table->bigInteger($c)->default(0);
            }
            $table->unsignedSmallInteger('valid_days')->default(14);
            $table->date('valid_until')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->string('review_note', 500)->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->string('approved_hash', 64)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('opened_at')->nullable();
            $table->unsignedInteger('opens')->default(0);
            $table->timestamp('accepted_at')->nullable();
            $table->jsonb('signature')->nullable();
            $table->string('signed_hash', 64)->nullable();
            $table->string('signed_path')->nullable();
            $table->string('declined_reason', 500)->nullable();
            $table->timestamps();
        });
        Schema::create('proposal_comments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('proposal_id')->constrained()->cascadeOnDelete();
            $table->boolean('from_client');
            $table->string('name', 120);
            $table->text('body');
            $table->timestamp('created_at')->useCurrent();
        });
        Schema::create('billing_numbers', function (Blueprint $table): void {
            $table->string('kind')->primary();
            $table->unsignedInteger('last')->default(0);
        });
        Schema::create('invoices', function (Blueprint $table): void {
            $table->id();
            $table->string('number', 20)->nullable()->unique();
            $table->string('token', 48)->unique();
            $table->foreignId('lead_id')->constrained();
            $table->foreignId('proposal_id')->nullable()->constrained();
            $table->string('kind');
            $table->string('label', 200);
            $table->jsonb('lines');
            $table->decimal('vat_rate', 5, 2)->default(0);
            foreach (['net_cents', 'vat_cents', 'total_cents'] as $c) {
                $table->bigInteger($c);
            }
            $table->bigInteger('balance_cents');
            $table->string('state')->default('draft')->index();
            $table->date('send_on')->nullable();
            $table->date('issued_on')->nullable();
            $table->date('due_on')->nullable()->index();
            $table->jsonb('seller')->nullable();
            $table->jsonb('bill_to')->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();
        });
        Schema::create('payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('invoice_id')->constrained();
            $table->string('kind')->default('payment');
            $table->string('method');
            $table->bigInteger('amount_cents');
            $table->string('reference', 80)->unique();
            $table->string('status')->default('started')->index();
            $table->string('note', 300)->nullable();
            $table->jsonb('proof')->nullable();
            $table->date('received_on')->nullable();
            $table->string('by_name', 120)->nullable();
            $table->timestamp('cleared_at')->nullable();
            $table->timestamps();
        });
        Schema::create('credit_notes', function (Blueprint $table): void {
            $table->id();
            $table->string('number', 20)->unique();
            $table->foreignId('invoice_id')->constrained();
            $table->string('kind');
            $table->bigInteger('amount_cents');
            $table->bigInteger('vat_cents');
            $table->string('reason', 300);
            $table->string('by_name', 120);
            $table->timestamp('created_at')->useCurrent();
        });
        // What the accounting system still has to receive.
        Schema::create('accounting_entries', function (Blueprint $table): void {
            $table->id();
            $table->string('type');
            $table->unsignedBigInteger('record_id');
            $table->date('on');
            $table->string('reference', 80);
            $table->string('client', 200);
            $table->bigInteger('net_cents');
            $table->bigInteger('vat_cents');
            $table->bigInteger('total_cents');
            $table->string('status')->default('waiting')->index();
            $table->string('problem', 300)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->unique(['type', 'record_id']);
        });
        // PostgreSQL itself protects signed documents and money that has moved.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION keep_signed_proposals() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF OLD.accepted_at IS NOT NULL AND (TG_OP = 'DELETE' OR (NEW.content, NEW.terms, NEW.title, NEW.discount, NEW.total_cents, NEW.vat_cents, NEW.accepted_at, NEW.signature, NEW.signed_hash, NEW.status) IS DISTINCT FROM (OLD.content, OLD.terms, OLD.title, OLD.discount, OLD.total_cents, OLD.vat_cents, OLD.accepted_at, OLD.signature, OLD.signed_hash, OLD.status)) THEN
                    RAISE EXCEPTION 'A signed proposal cannot be changed';
                END IF;
                IF TG_OP = 'DELETE' THEN RETURN OLD; END IF; RETURN NEW;
            END $$;
            CREATE TRIGGER proposals_signed BEFORE UPDATE OR DELETE ON proposals FOR EACH ROW EXECUTE FUNCTION keep_signed_proposals();
            CREATE OR REPLACE FUNCTION keep_issued_invoices() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF OLD.number IS NOT NULL AND (TG_OP = 'DELETE' OR (NEW.number, NEW.lines, NEW.net_cents, NEW.vat_cents, NEW.total_cents, NEW.vat_rate, NEW.issued_on, NEW.seller, NEW.bill_to) IS DISTINCT FROM (OLD.number, OLD.lines, OLD.net_cents, OLD.vat_cents, OLD.total_cents, OLD.vat_rate, OLD.issued_on, OLD.seller, OLD.bill_to)) THEN
                    RAISE EXCEPTION 'An issued invoice cannot be changed. Use a credit note';
                END IF;
                IF TG_OP = 'DELETE' THEN RETURN OLD; END IF; RETURN NEW;
            END $$;
            CREATE TRIGGER invoices_issued BEFORE UPDATE OR DELETE ON invoices FOR EACH ROW EXECUTE FUNCTION keep_issued_invoices();
            CREATE OR REPLACE FUNCTION keep_cleared_payments() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF OLD.cleared_at IS NOT NULL THEN RAISE EXCEPTION 'Cleared money cannot be changed or deleted'; END IF;
                IF TG_OP = 'DELETE' THEN RETURN OLD; END IF; RETURN NEW;
            END $$;
            CREATE TRIGGER payments_cleared BEFORE UPDATE OR DELETE ON payments FOR EACH ROW EXECUTE FUNCTION keep_cleared_payments();
            CREATE OR REPLACE FUNCTION keep_credit_notes() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN RAISE EXCEPTION 'A credit note cannot be changed or deleted'; END $$;
            CREATE TRIGGER credit_notes_locked BEFORE UPDATE OR DELETE ON credit_notes FOR EACH ROW EXECUTE FUNCTION keep_credit_notes();
        SQL);
    }

    public function down(): void
    {
        foreach (['accounting_entries', 'credit_notes', 'payments', 'invoices', 'billing_numbers', 'proposal_comments', 'proposals', 'proposal_templates'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('companies', fn (Blueprint $table) => $table->dropColumn(['billing_address', 'vat_number']));
        foreach (['signed_proposals', 'issued_invoices', 'cleared_payments', 'credit_notes'] as $f) {
            DB::unprepared("DROP FUNCTION IF EXISTS keep_{$f}()");
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The part of an invoice that only passes a cost on. It never earns commission.
        Schema::table('invoices', fn (Blueprint $table) => $table->bigInteger('passed_cents')->default(0));
        Schema::create('agents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('person_id')->unique()->constrained('people');
            $table->foreignId('user_id')->nullable()->unique()->constrained('users');
            $table->string('status', 12)->default('applied')->index();
            $table->string('area', 120)->nullable();
            $table->text('about')->nullable();
            $table->string('checked_by', 120)->nullable();
            $table->string('check_note', 500)->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->date('contract_on')->nullable();
            $table->jsonb('contract')->nullable();
            $table->jsonb('training')->default('{}');
            $table->string('approved_by', 120)->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->string('reason', 300)->nullable();
            $table->bigInteger('target_cents')->nullable();
            $table->timestamps();
        });
        Schema::table('leads', function (Blueprint $table): void {
            $table->foreignId('agent_id')->nullable()->constrained('agents');
            $table->string('agent_how', 6)->nullable();
        });
        Schema::create('agent_claims', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('agent_id')->constrained();
            $table->jsonb('details');
            $table->foreignId('person_id')->nullable()->constrained('people');
            $table->foreignId('company_id')->nullable()->constrained();
            $table->foreignId('lead_id')->nullable()->constrained();
            $table->string('status', 10)->default('open')->index();
            $table->string('note', 300)->nullable();
            $table->string('decided_by', 120)->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });
        Schema::create('payees', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('person_id')->unique()->constrained('people');
            $table->string('kind', 8);
            foreach (['legal_name', 'tax_number', 'vat_number', 'bank', 'branch', 'account', 'account_type'] as $c) {
                $table->text($c)->nullable();
            }
            $table->string('last4', 4);
            $table->string('account_key', 64)->index();
            $table->string('status', 8)->default('new')->index();
            $table->decimal('withhold', 5, 2)->nullable();
            $table->string('checked_by', 120)->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->string('note', 300)->nullable();
            $table->timestamps();
        });
        Schema::create('payouts', function (Blueprint $table): void {
            $table->id();
            $table->string('number', 12)->unique();
            $table->string('status', 10)->default('ready')->index();
            $table->foreignId('prepared_by')->constrained('users');
            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('file_at')->nullable();
            $table->string('reason', 300)->nullable();
            $table->timestamps();
        });
        Schema::create('payout_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payout_id')->constrained();
            $table->foreignId('person_id')->constrained('people');
            $table->string('statement', 12)->unique();
            $table->bigInteger('gross_cents');
            $table->decimal('withhold', 5, 2);
            $table->bigInteger('tax_cents');
            $table->bigInteger('net_cents');
            $table->text('bank');
            $table->string('last4', 4);
            $table->string('status', 8)->default('waiting');
            $table->date('paid_on')->nullable();
            $table->string('problem', 300)->nullable();
            $table->timestamps();
            $table->unique(['payout_id', 'person_id']);
        });
        Schema::create('commissions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('person_id')->constrained('people');
            $table->string('role', 10);
            $table->string('kind', 8)->default('earn');
            $table->foreignId('referral_id')->nullable()->constrained();
            $table->foreignId('agent_id')->nullable()->constrained();
            $table->foreignId('lead_id')->constrained();
            $table->foreignId('invoice_id')->constrained();
            $table->foreignId('payment_id')->constrained();
            $table->string('deal', 20);
            $table->bigInteger('paid_cents');
            $table->bigInteger('base_cents');
            $table->decimal('rate', 5, 2);
            $table->bigInteger('raw_cents');
            $table->bigInteger('cap_cents')->nullable();
            $table->bigInteger('amount_cents');
            $table->date('available_on');
            $table->string('status', 10)->default('waiting')->index();
            $table->string('held', 300)->nullable();
            $table->string('approved_by', 120)->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('payout_item_id')->nullable()->constrained('payout_items');
            $table->timestamps();
            // The same payment can never be counted twice for the same person.
            $table->unique(['payment_id', 'person_id', 'role']);
            $table->index(['person_id', 'status']);
            $table->index('deal');
        });
        Schema::create('commission_runs', function (Blueprint $table): void {
            $table->foreignId('payment_id')->primary()->constrained();
            $table->timestamp('done_at');
        });
        Schema::create('commission_notes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('commission_id')->constrained()->cascadeOnDelete();
            $table->boolean('from_team');
            $table->string('name', 120);
            $table->string('body', 2000);
            $table->timestamp('created_at')->useCurrent();
        });
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION keep_issued_invoices() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF OLD.number IS NOT NULL AND (TG_OP = 'DELETE' OR (NEW.number, NEW.lines, NEW.net_cents, NEW.vat_cents, NEW.total_cents, NEW.passed_cents, NEW.vat_rate, NEW.issued_on, NEW.seller, NEW.bill_to) IS DISTINCT FROM (OLD.number, OLD.lines, OLD.net_cents, OLD.vat_cents, OLD.total_cents, OLD.passed_cents, OLD.vat_rate, OLD.issued_on, OLD.seller, OLD.bill_to)) THEN
                    RAISE EXCEPTION 'An issued invoice cannot be changed. Use a credit note';
                END IF;
                IF TG_OP = 'DELETE' THEN RETURN OLD; END IF; RETURN NEW;
            END $$;
            CREATE OR REPLACE FUNCTION keep_commissions() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN RAISE EXCEPTION 'Commission cannot be deleted'; END IF;
                IF (NEW.person_id, NEW.role, NEW.kind, NEW.payment_id, NEW.invoice_id, NEW.deal, NEW.paid_cents, NEW.base_cents, NEW.rate, NEW.raw_cents, NEW.cap_cents, NEW.amount_cents) IS DISTINCT FROM (OLD.person_id, OLD.role, OLD.kind, OLD.payment_id, OLD.invoice_id, OLD.deal, OLD.paid_cents, OLD.base_cents, OLD.rate, OLD.raw_cents, OLD.cap_cents, OLD.amount_cents) THEN
                    RAISE EXCEPTION 'A commission amount cannot be changed. A refund adds a new line';
                END IF;
                IF OLD.status = 'paid' AND NEW.status <> 'paid' THEN RAISE EXCEPTION 'Paid commission cannot be changed'; END IF;
                RETURN NEW;
            END $$;
            CREATE TRIGGER commissions_locked BEFORE UPDATE OR DELETE ON commissions FOR EACH ROW EXECUTE FUNCTION keep_commissions();
            CREATE OR REPLACE FUNCTION keep_payouts() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF NEW.approved_by IS NOT NULL AND NEW.approved_by = NEW.prepared_by THEN
                    RAISE EXCEPTION 'The person who prepared a payout cannot approve it';
                END IF;
                IF TG_OP = 'UPDATE' AND NEW.prepared_by <> OLD.prepared_by THEN RAISE EXCEPTION 'The preparer cannot be changed'; END IF;
                RETURN NEW;
            END $$;
            CREATE TRIGGER payouts_two_people BEFORE INSERT OR UPDATE ON payouts FOR EACH ROW EXECUTE FUNCTION keep_payouts();
        SQL);
    }

    public function down(): void
    {
        foreach (['commission_notes', 'commission_runs', 'commissions', 'payout_items', 'payouts', 'payees', 'agent_claims'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('leads', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('agent_id');
            $table->dropColumn('agent_how');
        });
        Schema::dropIfExists('agents');
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION keep_issued_invoices() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF OLD.number IS NOT NULL AND (TG_OP = 'DELETE' OR (NEW.number, NEW.lines, NEW.net_cents, NEW.vat_cents, NEW.total_cents, NEW.vat_rate, NEW.issued_on, NEW.seller, NEW.bill_to) IS DISTINCT FROM (OLD.number, OLD.lines, OLD.net_cents, OLD.vat_cents, OLD.total_cents, OLD.vat_rate, OLD.issued_on, OLD.seller, OLD.bill_to)) THEN
                    RAISE EXCEPTION 'An issued invoice cannot be changed. Use a credit note';
                END IF;
                IF TG_OP = 'DELETE' THEN RETURN OLD; END IF; RETURN NEW;
            END $$;
            DROP FUNCTION IF EXISTS keep_commissions();
            DROP FUNCTION IF EXISTS keep_payouts();
        SQL);
        Schema::table('invoices', fn (Blueprint $table) => $table->dropColumn('passed_cents'));
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('generation_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('type', 16);
            // Signed: credits are positive, debits negative. users.balance_nano is the running sum.
            $table->bigInteger('amount_nano');
            // Purchases only: the Buy credits form's token, so a double click buys once.
            $table->uuid('idempotency_key')->nullable()->unique();
            $table->timestampTz('created_at');

            // One hold, one release and one charge per generation at most. If every other guard
            // against a duplicate webhook failed, this still turns a second charge into an error.
            $table->unique(['generation_id', 'type']);
            $table->index(['user_id', 'id']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE ledger_entries
                ADD CONSTRAINT ledger_entries_type_check CHECK (type IN ('purchase', 'hold', 'release', 'charge')),
                ADD CONSTRAINT ledger_entries_sign_check CHECK (
                    (type IN ('purchase', 'release') AND amount_nano > 0)
                    OR (type IN ('hold', 'charge') AND amount_nano <= 0)
                ),
                ADD CONSTRAINT ledger_entries_purchase_shape CHECK (
                    (type = 'purchase') = (generation_id IS NULL)
                    AND (type = 'purchase') = (idempotency_key IS NOT NULL)
                )
        SQL);

        // Append-only at the database level (OR REPLACE because migrate:fresh drops tables but not functions), so no code path (or console session) can rewrite money history.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION ledger_entries_append_only() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'ledger_entries is append-only: % is not allowed', TG_OP;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER ledger_entries_append_only
                BEFORE UPDATE OR DELETE ON ledger_entries
                FOR EACH ROW EXECUTE FUNCTION ledger_entries_append_only();
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('ledger_entries');
        DB::unprepared('DROP FUNCTION IF EXISTS ledger_entries_append_only()');
    }
};

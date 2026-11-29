<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Only signed deliveries are stored. Forged requests are logged, not saved, so nobody can fill the
        // database by posting to a public URL.
        Schema::create('webhook_events', function (Blueprint $table) {
            $table->id();
            // From the signed body, never the unsigned header: the one dedupe key we can trust.
            $table->string('event_id')->unique();
            $table->string('type');
            $table->string('provider_generation_id')->nullable()->index();
            $table->unsignedSmallInteger('delivery_attempt')->nullable();
            // The raw signed bytes, exactly as received. If the owner deletes their account, the prompt and image
            // fields inside are blanked (WebhookPayloadRedactor).
            $table->text('payload');
            $table->timestampTz('received_at');
            $table->timestampTz('processed_at')->nullable();
            $table->string('outcome', 32)->nullable();

            $table->index(['processed_at', 'received_at']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE webhook_events
                ADD CONSTRAINT webhook_events_outcome_when_processed CHECK ((processed_at IS NULL) = (outcome IS NULL))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_events');
    }
};

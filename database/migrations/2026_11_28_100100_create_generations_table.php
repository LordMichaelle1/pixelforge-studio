<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('generations', function (Blueprint $table) {
            $table->id();
            // Ours, made by the browser: the form's double-submit token, the provider Idempotency-Key and metadata.generation_id.
            $table->uuid()->unique();
            // Money history outlives the account: deleting an account anonymises the user row instead (AnonymiseUser).
            $table->foreignId('user_id')->constrained()->restrictOnDelete();

            $table->text('prompt');
            $table->string('size', 16);
            $table->string('quality', 16);
            $table->jsonb('reference_images');

            $table->string('status', 16);
            $table->string('provider_id')->nullable()->unique();
            // The rates Pixelforge returns on the generation. Settlement uses these, never the cached price list.
            $table->jsonb('rates')->nullable();
            $table->unsignedInteger('markup_bps');

            $table->bigInteger('estimated_charge_min_nano');
            $table->bigInteger('estimated_charge_max_nano');
            $table->bigInteger('hold_nano');

            $table->unsignedInteger('input_text_tokens')->nullable();
            $table->unsignedInteger('input_image_tokens')->nullable();
            $table->unsignedInteger('output_tokens')->nullable();
            $table->unsignedInteger('reasoning_tokens')->nullable();
            $table->bigInteger('provider_cost_nano')->nullable();
            $table->bigInteger('charge_nano')->nullable();
            // UTC day of the provider's completed_at, the day GET /v1/usage bills it on.
            $table->date('billed_on')->nullable();

            $table->text('image_url')->nullable();
            $table->timestampTz('image_url_expires_at')->nullable();
            $table->string('failure_code')->nullable();
            $table->text('failure_message')->nullable();
            $table->unsignedSmallInteger('submit_attempts')->default(0);

            $table->timestampTz('provider_created_at')->nullable();
            $table->timestampTz('provider_started_at')->nullable();
            $table->timestampTz('provider_completed_at')->nullable();
            $table->timestampTz('last_synced_at')->nullable();
            $table->timestampsTz();

            $table->index(['user_id', 'id']);
            $table->index(['billed_on', 'user_id']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE generations
                ADD CONSTRAINT generations_status_check CHECK (status IN ('pending', 'queued', 'processing', 'succeeded', 'failed')),
                ADD CONSTRAINT generations_size_check CHECK (size IN ('1024x1024', '1536x1024', '1024x1536')),
                ADD CONSTRAINT generations_quality_check CHECK (quality IN ('low', 'medium', 'high')),
                ADD CONSTRAINT generations_estimate_check CHECK (
                    estimated_charge_min_nano >= 0
                    AND estimated_charge_min_nano <= estimated_charge_max_nano
                    AND hold_nano >= 0
                ),
                ADD CONSTRAINT generations_charged_iff_succeeded CHECK ((status = 'succeeded') = (charge_nano IS NOT NULL)),
                ADD CONSTRAINT generations_cost_with_charge CHECK ((charge_nano IS NULL) = (provider_cost_nano IS NULL)),
                ADD CONSTRAINT generations_billed_with_charge CHECK ((charge_nano IS NULL) = (billed_on IS NULL)),
                ADD CONSTRAINT generations_cost_check CHECK (provider_cost_nano >= 0 AND charge_nano >= provider_cost_nano)
        SQL);

        // The polling sweeper only ever looks at unfinished generations.
        DB::statement(<<<'SQL'
            CREATE INDEX generations_unfinished_sync_index ON generations (last_synced_at)
                WHERE status IN ('pending', 'queued', 'processing')
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('generations');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Reprise du fichier généré par Artisan (Actions 41491784776).
     * Les identifiants historiques ne sont pas des liens vivants.
     * Aucun backfill ni activation des relances dans cette migration.
     */
    public function up(): void
    {
        Schema::create('esbtp_annonce_email_attempts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('annonce_id');
            $table->unsignedBigInteger('delivery_id');
            $table->unsignedBigInteger('live_annonce_id')->nullable();
            $table->unsignedBigInteger('live_delivery_id')->nullable();
            $table->unsignedBigInteger('attempt_number');
            $table->string('external_reference', 191)->unique();
            $table->string('previous_reference', 191)->nullable();
            // Empreinte HMAC du destinataire, jamais une deuxième copie de son adresse.
            // Nullable pour la future purge explicite des données personnelles.
            $table->string('recipient_fingerprint', 64)->nullable();
            // Key IDs are opaque, case-sensitive version identifiers.
            $table->string('recipient_key_id', 32)->collation('utf8mb4_bin')->nullable();
            // Cross-campaign lookup only for verified suppression evidence.
            $table->string('suppression_fingerprint', 64)->nullable();
            $table->index(['recipient_key_id', 'suppression_fingerprint'], 'annonce_attempt_suppression_idx');
            $table->string('status', 32);
            $table->string('proof_code', 64)->nullable();
            $table->timestamp('proof_checked_at')->nullable();
            $table->string('provider_message_id', 191)->nullable();
            $table->string('error_code', 64)->nullable();
            $table->unsignedBigInteger('requested_by')->nullable();
            $table->uuid('request_token')->nullable();
            // Queue generations fence stale jobs; not a provider attempt number.
            $table->unsignedTinyInteger('queue_generation')->default(0);
            $table->timestamp('dispatch_started_at')->nullable();
            // Poll scheduling is independent of business update/audit timestamps.
            $table->timestamp('reconcile_due_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('provider_delayed_at')->nullable();
            $table->timestamps();

            $table->unique(['delivery_id', 'attempt_number'], 'annonce_attempt_delivery_number_uq');
            $table->unique(['delivery_id', 'request_token'], 'annonce_attempt_delivery_request_uq');
            $table->index(['annonce_id', 'status', 'created_at'], 'annonce_attempt_campaign_status_idx');
            $table->index(['annonce_id', 'attempt_number', 'created_at', 'id'], 'annonce_attempt_quota_idx');
            $table->index(['reconcile_due_at', 'id'], 'annonce_attempt_reconcile_due_idx');
            $table->foreign('live_delivery_id', 'annonce_attempt_delivery_fk')
                ->references('id')->on('esbtp_annonce_email_deliveries')->nullOnDelete();
            $table->foreign('live_annonce_id', 'annonce_attempt_annonce_fk')
                ->references('id')->on('esbtp_annonces')->nullOnDelete();
        });

        Schema::create('esbtp_annonce_email_attempt_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('attempt_id');
            $table->string('event', 48);
            $table->string('detail_code', 64)->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('provider_event_id', 191)->nullable();
            $table->timestamp('occurred_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['attempt_id', 'provider_event_id'], 'annonce_attempt_event_provider_uq');
            $table->foreign('attempt_id', 'annonce_attempt_events_attempt_fk')
                ->references('id')->on('esbtp_annonce_email_attempts')->restrictOnDelete();
            $table->index(['attempt_id', 'created_at'], 'annonce_attempt_event_timeline_idx');
            $table->index(['attempt_id', 'id'], 'annonce_attempt_event_cursor_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('esbtp_annonce_email_attempt_events');
        Schema::dropIfExists('esbtp_annonce_email_attempts');
    }
};

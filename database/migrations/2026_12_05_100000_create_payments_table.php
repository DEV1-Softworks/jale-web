<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row per charge asked from Pey for a quote: the deposit or the
     * balance, by push notification, QR or payment link.
     *
     * (quote_id, kind, attempt) is the local idempotency key: the row is
     * written before anything is sent, and a repeated request finds it.
     */
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('quote_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->unsignedSmallInteger('attempt');
            $table->string('method', 20);
            $table->bigInteger('amount_centavos');
            $table->string('status', 20);

            // What Pey answered. A push gives a transaction and a CoDi folio,
            // a QR its own id, a link its id and address.
            $table->string('pey_transaction_id', 40)->nullable()->unique();
            $table->string('pey_codi_id', 40)->nullable();
            $table->string('pey_qr_id', 80)->nullable()->unique();
            $table->string('pey_payment_link_id', 40)->nullable()->unique();
            $table->text('qr_string')->nullable();
            $table->text('link_url')->nullable();

            // The request left and no answer came back: the charge may exist.
            $table->boolean('outcome_unknown')->default(false);
            $table->string('failure', 30)->nullable();

            // Set once, by the only process allowed to send this charge.
            $table->timestamp('send_started_at')->nullable();
            // Set when Pey answered with the charge.
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->unique(['quote_id', 'kind', 'attempt']);
            $table->index(['status', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};

<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Every amount is integer centavos. The three totals are computed by the
     * server from the items, never taken from the form.
     */
    public function up(): void
    {
        Schema::create('quotes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->ulid('token')->unique();
            $table->string('title', 120);
            $table->string('client_name', 80);
            $table->string('client_phone', 10);
            $table->text('notes')->nullable();
            $table->date('valid_until');
            $table->unsignedTinyInteger('deposit_percent')->default(50);
            $table->bigInteger('total_centavos');
            $table->bigInteger('deposit_centavos');
            $table->bigInteger('balance_centavos');
            $table->string('status', 20)->default('draft');
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index(['status', 'valid_until']);
        });

        Schema::create('quote_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('quote_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('description', 160);
            $table->string('kind', 10);
            $table->unsignedInteger('quantity');
            $table->bigInteger('unit_price_centavos');
            $table->timestamps();

            $table->unique(['quote_id', 'position']);
        });

        // Append-only: rows are added, never changed or removed.
        Schema::create('quote_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('quote_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['quote_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quote_events');
        Schema::dropIfExists('quote_items');
        Schema::dropIfExists('quotes');
    }
};

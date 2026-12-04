<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What confirming a charge with Pey adds to it.
     */
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            // What Pey reports was paid, without tip or fee. It differs from
            // amount_centavos only on a charge marked amount_mismatch.
            $table->bigInteger('paid_centavos')->nullable()->after('amount_centavos');

            // Claimed once by the job that emails the worker.
            $table->timestamp('notified_at')->nullable()->after('paid_at');

            // When the worker opened the quote after the charge was settled.
            $table->timestamp('seen_at')->nullable()->after('notified_at');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->dropColumn(['paid_centavos', 'notified_at', 'seen_at']);
        });
    }
};

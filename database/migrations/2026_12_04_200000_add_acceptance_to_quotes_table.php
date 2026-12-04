<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What the client does on /q/{token}: opens the quote, then accepts it
     * with the name and phone they type. `client_name` and `client_phone`
     * stay as the worker wrote them.
     */
    public function up(): void
    {
        Schema::table('quotes', function (Blueprint $table): void {
            $table->timestamp('viewed_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->string('accepted_name', 80)->nullable();
            $table->string('accepted_phone', 10)->nullable();
            $table->timestamp('privacy_accepted_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('quotes', function (Blueprint $table): void {
            $table->dropColumn(['viewed_at', 'accepted_at', 'accepted_name', 'accepted_phone', 'privacy_accepted_at']);
        });
    }
};

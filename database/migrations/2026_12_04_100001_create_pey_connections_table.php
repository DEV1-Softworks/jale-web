<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A worker's own Pey account. `api_key`, `webhook_secret` and `clabe`
     * hold ciphertext (the model's `encrypted` cast), so they are text
     * columns; the two `last4` columns are what the app is allowed to show.
     */
    public function up(): void
    {
        Schema::create('pey_connections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->text('api_key');
            $table->string('key_last4', 4);
            $table->text('webhook_secret');
            $table->text('clabe');
            $table->string('clabe_last4', 4);
            $table->string('status', 20);
            $table->timestamp('verified_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pey_connections');
    }
};

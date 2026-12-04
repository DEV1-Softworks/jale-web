<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A worker fills these in once, after registering. All are empty until
     * then, and `slug` is what the public profile at /t/{slug} is found by.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('phone', 10)->nullable();
            $table->string('trade', 20)->nullable();
            $table->string('zone', 80)->nullable();
            $table->string('slug', 40)->nullable()->unique();
            $table->string('bio', 280)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['slug']);
            $table->dropColumn(['phone', 'trade', 'zone', 'slug', 'bio']);
        });
    }
};

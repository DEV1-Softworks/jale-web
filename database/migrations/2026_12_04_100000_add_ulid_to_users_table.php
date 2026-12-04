<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * The worker's public identifier: the Pey tenant id and the last segment
     * of their webhook URL. The numeric id never leaves the database.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->ulid('ulid')->nullable()->unique();
        });

        foreach (DB::table('users')->whereNull('ulid')->pluck('id') as $id) {
            DB::table('users')->where('id', $id)->update(['ulid' => strtolower((string) Str::ulid())]);
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->ulid('ulid')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['ulid']);
            $table->dropColumn('ulid');
        });
    }
};

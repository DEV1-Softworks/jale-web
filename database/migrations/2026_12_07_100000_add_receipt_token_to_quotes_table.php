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
     * The receipt of a quote has its own link, /r/{receipt_token}. It is
     * not the quote's token: a receipt can be passed on, and whoever gets
     * it must not be able to accept or pay the quote.
     */
    public function up(): void
    {
        Schema::table('quotes', function (Blueprint $table): void {
            $table->ulid('receipt_token')->nullable()->unique()->after('token');
        });

        DB::table('quotes')->whereNull('receipt_token')->pluck('id')->each(static function (mixed $id): void {
            DB::table('quotes')->where('id', $id)->update(['receipt_token' => Str::lower((string) Str::ulid())]);
        });

        Schema::table('quotes', function (Blueprint $table): void {
            $table->ulid('receipt_token')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('quotes', function (Blueprint $table): void {
            $table->dropUnique(['receipt_token']);
            $table->dropColumn('receipt_token');
        });
    }
};

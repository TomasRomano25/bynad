<?php

use App\Models\Account;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Accounts kept only a running balance, so there was no way to tell how much
 * money an account started with. Rebuilding a balance from its movements was
 * therefore impossible for any account that opened with a balance.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->decimal('opening_balance', 15, 2)->default(0)->after('balance_usd');
        });

        // Backfill so that opening + movements equals the balance each account
        // already shows: recalculating must not change any existing figure.
        Account::with('user')->each(function (Account $account) {
            $account->opening_balance = round((float) $account->balance - $account->movementsTotal(), 2);
            $account->saveQuietly();
        });
    }

    public function down(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->dropColumn('opening_balance');
        });
    }
};

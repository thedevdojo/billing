<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Subscription model (fillable + casts) and the account panels have
 * referenced these columns since the Wave extraction, but the package's
 * create migration never shipped them. Guarded per-column so installs
 * that already added them (Wave apps) migrate cleanly.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            foreach ([
                'last_payment_at' => fn () => $table->timestamp('last_payment_at')->nullable(),
                'next_payment_at' => fn () => $table->timestamp('next_payment_at')->nullable(),
                'cancelled_at' => fn () => $table->timestamp('cancelled_at')->nullable(),
                'cancel_url' => fn () => $table->text('cancel_url')->nullable(),
                'update_url' => fn () => $table->text('update_url')->nullable(),
            ] as $column => $add) {
                if (! Schema::hasColumn('subscriptions', $column)) {
                    $add();
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            foreach (['last_payment_at', 'next_payment_at', 'cancelled_at', 'cancel_url', 'update_url'] as $column) {
                if (Schema::hasColumn('subscriptions', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};

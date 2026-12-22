<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->timestamp('paid_at')->nullable()->after('placed_at');
            $table->timestamp('stock_confirmed_at')->nullable()->after('paid_at');
            $table->timestamp('cancelled_at')->nullable()->after('stock_confirmed_at');
            $table->timestamp('refunded_at')->nullable()->after('cancelled_at');

            $table->index(['status', 'paid_at']);
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['status', 'paid_at']);
            $table->dropColumn(['paid_at', 'stock_confirmed_at', 'cancelled_at', 'refunded_at']);
        });
    }
};

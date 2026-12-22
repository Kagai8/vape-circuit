<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('courier_name', 120)->nullable()->after('refunded_at');
            $table->string('tracking_reference', 120)->nullable()->after('courier_name');
            $table->timestamp('dispatched_at')->nullable()->after('tracking_reference');
            $table->timestamp('delivered_at')->nullable()->after('dispatched_at');
            $table->string('delivered_to', 120)->nullable()->after('delivered_at');

            $table->index(['status', 'placed_at']);
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['status', 'placed_at']);
            $table->dropColumn([
                'courier_name',
                'tracking_reference',
                'dispatched_at',
                'delivered_at',
                'delivered_to',
            ]);
        });
    }
};

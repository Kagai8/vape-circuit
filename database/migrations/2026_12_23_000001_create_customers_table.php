<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->string('name', 120);
            $table->string('email', 190)->unique();
            $table->string('phone', 40)->nullable();
            $table->timestamps();

            $table->index('phone');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('customer_id')->nullable()->after('user_id')->constrained()->nullOnDelete();
            $table->string('payment_method', 24)->nullable()->after('delivery_method');
            $table->index('payment_method');
        });

        $now = now();
        $emails = DB::table('orders')
            ->selectRaw('lower(customer_email) as email')
            ->groupByRaw('lower(customer_email)')
            ->pluck('email');

        foreach ($emails as $email) {
            if (! is_string($email) || trim($email) === '') {
                continue;
            }

            $latest = DB::table('orders')
                ->whereRaw('lower(customer_email) = ?', [$email])
                ->orderByDesc('id')
                ->first();

            if ($latest === null) {
                continue;
            }

            $customerId = DB::table('customers')->insertGetId([
                'user_id' => $latest->user_id,
                'name' => $latest->customer_name,
                'email' => $email,
                'phone' => $latest->customer_phone,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('orders')
                ->whereRaw('lower(customer_email) = ?', [$email])
                ->update(['customer_id' => $customerId]);
        }
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['payment_method']);
            $table->dropConstrainedForeignId('customer_id');
            $table->dropColumn('payment_method');
        });

        Schema::dropIfExists('customers');
    }
};

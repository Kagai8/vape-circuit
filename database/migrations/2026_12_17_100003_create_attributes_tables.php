<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attributes', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('type', 20)->default('text');
            $table->string('unit', 20)->nullable();
            $table->boolean('is_filterable')->default(true);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('product_attribute_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('attribute_id')->constrained()->cascadeOnDelete();
            $table->string('value', 255)->nullable();
            $table->decimal('numeric_value', 14, 4)->nullable();
            $table->boolean('boolean_value')->nullable();
            $table->timestamps();

            $table->unique(['product_id', 'attribute_id']);
            $table->index(['attribute_id', 'value']);
            $table->index(['attribute_id', 'numeric_value']);
        });

        $now = now();

        DB::table('attributes')->insert([
            [
                'name' => 'Brand',
                'slug' => 'brand',
                'type' => 'text',
                'unit' => null,
                'is_filterable' => true,
                'position' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Flavour',
                'slug' => 'flavour',
                'type' => 'text',
                'unit' => null,
                'is_filterable' => true,
                'position' => 2,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('product_attribute_values');
        Schema::dropIfExists('attributes');
    }
};

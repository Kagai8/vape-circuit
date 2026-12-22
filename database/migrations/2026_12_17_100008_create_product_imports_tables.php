<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('filename');
            $table->string('disk_path');
            $table->string('mode', 20)->default('create_only');
            $table->string('status', 30)->default('previewed');
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('product_count')->default(0);
            $table->unsignedInteger('created_count')->default(0);
            $table->unsignedInteger('updated_count')->default(0);
            $table->unsignedInteger('failed_count')->default(0);
            $table->unsignedInteger('errors_count')->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['created_at']);
        });

        Schema::create('product_import_errors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_import_id')->constrained('product_imports')->cascadeOnDelete();
            $table->unsignedInteger('row_number')->nullable();
            $table->string('column_name', 100)->nullable();
            $table->text('message');
            $table->string('severity', 20)->default('error');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_import_errors');
        Schema::dropIfExists('product_imports');
    }
};

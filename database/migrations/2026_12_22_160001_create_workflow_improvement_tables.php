<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_variants', function (Blueprint $table): void {
            $table->unsignedInteger('low_stock_threshold')->default(5);
        });

        Schema::create('sms_opt_outs', function (Blueprint $table): void {
            $table->id();
            $table->string('phone', 32)->unique();
            $table->string('reason', 160)->nullable();
            $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('sms_templates', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100);
            $table->text('body');
            $table->timestamps();
        });

        Schema::table('sms_campaigns', function (Blueprint $table): void {
            $table->foreignId('template_id')->nullable()->constrained('sms_templates')->nullOnDelete();
            $table->string('segment', 40)->default('all');
            $table->timestamp('scheduled_at')->nullable();
            $table->index(['status', 'scheduled_at']);
        });

        Schema::create('admin_activity_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 80)->index();
            $table->string('summary', 255);
            $table->string('subject_type', 120)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->json('properties')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();

            $table->index(['created_at']);
            $table->index(['subject_type', 'subject_id']);
        });

        Schema::create('order_communications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('channel', 16)->default('email');
            $table->string('kind', 40);
            $table->string('recipient', 190);
            $table->string('subject', 190)->nullable();
            $table->text('body')->nullable();
            $table->string('status', 20)->default('queued');
            $table->text('error')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['order_id', 'created_at']);
        });

        Schema::create('customer_notes', function (Blueprint $table): void {
            $table->id();
            $table->string('customer_email', 190)->index();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_notes');
        Schema::dropIfExists('order_communications');
        Schema::dropIfExists('admin_activity_logs');

        Schema::table('sms_campaigns', function (Blueprint $table): void {
            $table->dropIndex(['status', 'scheduled_at']);
            $table->dropConstrainedForeignId('template_id');
            $table->dropColumn(['segment', 'scheduled_at']);
        });

        Schema::dropIfExists('sms_templates');
        Schema::dropIfExists('sms_opt_outs');

        Schema::table('product_variants', function (Blueprint $table): void {
            $table->dropColumn('low_stock_threshold');
        });
    }
};

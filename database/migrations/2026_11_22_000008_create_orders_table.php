<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_number', 16)->unique();
            $table->string('status', 32)->index();
            $table->string('email', 190);
            $table->string('first_name', 80);
            $table->string('last_name', 80);
            $table->string('phone', 40)->nullable();
            $table->string('address_line1', 190);
            $table->string('address_line2', 190)->nullable();
            $table->string('city', 120);
            $table->string('postcode', 32);
            $table->string('country', 80);
            $table->unsignedInteger('subtotal_minor');
            $table->unsignedInteger('discount_minor')->default(0);
            $table->unsignedInteger('shipping_minor')->default(0);
            $table->unsignedInteger('tax_minor')->default(0);
            $table->unsignedInteger('total_minor');
            $table->char('currency', 3)->default('USD');
            $table->foreignId('discount_code_id')->nullable()->constrained()->nullOnDelete();
            $table->string('discount_code', 40)->nullable();
            $table->text('customer_note')->nullable();
            $table->text('admin_note')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('shipped_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->unsignedInteger('refunded_minor')->nullable();
            $table->string('tracking_carrier', 60)->nullable();
            $table->string('tracking_number', 80)->nullable();
            $table->char('ip_hash', 64)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamps();

            $table->index(['email', 'created_at']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};

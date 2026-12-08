<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->timestamp('delivered_at')->nullable();
        });

        DB::table('orders')->where('status', 'awaiting_payment')->update(['status' => 'awaiting_confirmation']);
        DB::table('orders')->where('status', 'paid')->update(['status' => 'ready_to_delivery']);
    }

    public function down(): void
    {
        if (DB::table('orders')->whereNotNull('delivered_at')->exists()
            || DB::table('order_status_events')->whereIn('to_status', ['ready_to_delivery', 'delivered'])->exists()) {
            throw new RuntimeException('Rolling back would discard cash-on-delivery order history.');
        }

        DB::table('orders')->where('status', 'awaiting_confirmation')->update(['status' => 'awaiting_payment']);
        DB::table('orders')->where('status', 'ready_to_delivery')->update(['status' => 'paid']);
        DB::table('orders')->where('status', 'delivered')->update(['status' => 'shipped']);

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('delivered_at');
        });
    }
};

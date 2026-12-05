<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * When the customer's confirmation was last sent.
     *
     * Two jobs. It stops the automatic send firing twice for one order, and
     * it answers the single most common support question a guest-checkout
     * shop gets — "I never got a confirmation" — with a date rather than a
     * shrug. The resend action writes it again.
     */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->timestamp('confirmation_sent_at')->nullable()->after('user_agent');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('confirmation_sent_at');
        });
    }
};

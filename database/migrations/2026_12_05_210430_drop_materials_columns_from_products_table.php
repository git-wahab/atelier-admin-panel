<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * @var array<int, string>
     */
    private const COLUMNS = [
        'fleece',
        'dot_hex',
        'threads',
    ];

    /**
     * The Materials section — fleece, thread swatch and threads — is no longer
     * part of a product.
     *
     * Only columns still present are dropped: the `email-notifications`
     * branch drops the same ones in an earlier-dated migration, and whichever
     * lands first must not make the other fail.
     */
    public function up(): void
    {
        $present = array_values(array_filter(
            self::COLUMNS,
            fn (string $column) => Schema::hasColumn('products', $column),
        ));

        if ($present === []) {
            return;
        }

        Schema::table('products', function (Blueprint $table) use ($present) {
            $table->dropColumn($present);
        });
    }

    /**
     * The columns come back nullable: the values they held are gone, and
     * existing rows have nothing to put in them.
     */
    public function down(): void
    {
        if (Schema::hasColumn('products', 'fleece')) {
            return;
        }

        Schema::table('products', function (Blueprint $table) {
            $table->string('fleece', 60)->nullable()->after('number');
            $table->char('dot_hex', 7)->nullable()->after('fleece');
            $table->string('threads', 160)->nullable()->after('dot_hex');
        });
    }
};

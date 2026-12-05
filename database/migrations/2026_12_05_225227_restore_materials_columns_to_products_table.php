<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The Materials section — fleece, thread swatch and threads — is back on
     * the product form, so its columns come back after
     * `drop_materials_columns_from_products_table` removed them.
     *
     * They return nullable: any database that ran the drop lost the values,
     * and its existing rows have nothing to put in them until someone edits
     * the product. The admin form still requires all three on save. A column
     * that is already present is left alone.
     */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            if (! Schema::hasColumn('products', 'fleece')) {
                $table->string('fleece', 60)->nullable()->after('number');
            }

            if (! Schema::hasColumn('products', 'dot_hex')) {
                $table->char('dot_hex', 7)->nullable()->after('fleece');
            }

            if (! Schema::hasColumn('products', 'threads')) {
                $table->string('threads', 160)->nullable()->after('dot_hex');
            }
        });
    }

    public function down(): void
    {
        $present = array_values(array_filter(
            ['fleece', 'dot_hex', 'threads'],
            fn (string $column) => Schema::hasColumn('products', $column),
        ));

        if ($present === []) {
            return;
        }

        Schema::table('products', function (Blueprint $table) use ($present) {
            $table->dropColumn($present);
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Figures were the numbered plates of the product page's artwork section. The
 * section's heading and story copy are gone, so its images go too, along with
 * the columns only a figure ever wrote.
 *
 * The rows are deleted, not the files: several figures point at the same file
 * as a gallery image, and a file nothing points at is harmless.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('product_images')->where('role', 'figure')->delete();

        Schema::table('product_images', function (Blueprint $table) {
            $table->dropColumn(['caption', 'note', 'ratio', 'focal_position', 'is_plain']);
        });

        Schema::table('product_images', function (Blueprint $table) {
            $table->enum('role', ['hoodie', 'pair', 'gallery'])->change();
        });
    }

    /**
     * The columns come back empty. The figure rows deleted on the way up do
     * not come back.
     */
    public function down(): void
    {
        Schema::table('product_images', function (Blueprint $table) {
            $table->enum('role', ['hoodie', 'pair', 'gallery', 'figure'])->change();
        });

        Schema::table('product_images', function (Blueprint $table) {
            $table->string('caption', 120)->nullable()->after('alt');
            $table->string('note', 255)->nullable()->after('caption');
            $table->enum('ratio', ['3/4', '1/1', '4/5'])->nullable()->after('note');
            $table->string('focal_position', 16)->nullable()->after('ratio');
            $table->boolean('is_plain')->default(false)->after('focal_position');
        });
    }
};

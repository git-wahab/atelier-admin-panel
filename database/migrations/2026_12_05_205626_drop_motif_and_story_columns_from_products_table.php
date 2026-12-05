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
        'motif',
        'motif_note',
        'art_heading_lead',
        'art_heading_tail',
        'story',
        'close_heading_lead',
        'close_heading_tail',
    ];

    /**
     * The motif, the artwork section and the closing heading are no longer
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
     * The columns come back nullable: the copy they held is gone, and existing
     * rows have nothing to put in them.
     */
    public function down(): void
    {
        if (Schema::hasColumn('products', 'motif')) {
            return;
        }

        Schema::table('products', function (Blueprint $table) {
            $table->string('motif', 120)->nullable()->after('description');
            $table->string('motif_note', 255)->nullable()->after('motif');
            $table->string('art_heading_lead', 120)->nullable()->after('motif_note');
            $table->string('art_heading_tail', 120)->nullable()->after('art_heading_lead');
            $table->text('story')->nullable()->after('art_heading_tail');
            $table->string('close_heading_lead', 120)->nullable()->after('story');
            $table->string('close_heading_tail', 120)->nullable()->after('close_heading_lead');
        });
    }
};

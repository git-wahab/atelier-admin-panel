<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 120)->unique();
            $table->string('name', 160);
            $table->string('name_lead', 120);
            $table->string('name_tail', 60)->nullable();
            $table->string('number', 8)->unique();
            $table->string('fleece', 60);
            $table->char('dot_hex', 7);
            $table->string('threads', 160);
            $table->unsignedInteger('price_minor');
            $table->string('short', 400);
            $table->text('description');
            $table->string('motif', 120);
            $table->string('motif_note', 255);
            $table->string('art_heading_lead', 120);
            $table->string('art_heading_tail', 120);
            $table->text('story');
            $table->string('close_heading_lead', 120);
            $table->string('close_heading_tail', 120);
            $table->smallInteger('position')->default(0);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_featured')->default(false);
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['is_active', 'position']);
            $table->index(['is_active', 'is_featured', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};

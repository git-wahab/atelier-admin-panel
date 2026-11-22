<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->enum('role', ['hoodie', 'pair', 'gallery', 'figure']);
            $table->string('path', 255);
            $table->string('alt', 255);
            $table->string('caption', 120)->nullable();
            $table->string('note', 255)->nullable();
            $table->enum('ratio', ['3/4', '1/1', '4/5'])->nullable();
            $table->string('focal_position', 16)->nullable();
            $table->boolean('is_plain')->default(false);
            $table->unsignedSmallInteger('width')->nullable();
            $table->unsignedSmallInteger('height')->nullable();
            $table->smallInteger('position')->default(0);
            $table->timestamps();

            $table->index(['product_id', 'role', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_images');
    }
};

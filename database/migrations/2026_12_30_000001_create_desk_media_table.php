<?php

use Phaseolies\Support\Facades\Schema;
use Phaseolies\Database\Migration\Migration;
use Phaseolies\Database\Migration\Blueprint;

return new class extends Migration
{
    /**
     * Run the migrations
     *
     * @return void
     */
    public function up(): void
    {
        Schema::create('desk_media', function (Blueprint $table) {
            $table->id();
            $table->string('disk', 20);
            $table->string('path', 255);
            $table->string('thumb', 255)->nullable();
            $table->string('name', 200);
            $table->string('alt', 255)->default('');
            $table->string('folder', 100)->default('');
            $table->string('extension', 10);
            $table->bigInteger('size');
            $table->integer('width')->nullable();
            $table->integer('height')->nullable();
            $table->string('user_id', 64)->nullable();
            $table->nullableTimestamps();
            $table->unique(['disk', 'path']);
            $table->index('folder');
            $table->index('name');
            $table->index('size');
            $table->index('user_id');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down(): void
    {
        Schema::dropIfExists('desk_media');
    }
};

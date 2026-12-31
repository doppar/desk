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
        Schema::create('desk_meanings', function (Blueprint $table) {
            $table->id();
            $table->string('entity', 191);
            $table->string('topic', 40);
            $table->string('record_key', 191);
            $table->string('stamp', 64)->default('');
            $table->unique(['entity', 'topic', 'record_key']);
            $table->index(['entity', 'topic', 'stamp']);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down(): void
    {
        Schema::dropIfExists('desk_meanings');
    }
};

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
        Schema::create('desk_views', function (Blueprint $table) {
            $table->id();
            $table->string('user_id', 64);
            $table->string('resource', 100);
            $table->string('name', 60);
            $table->text('filter');
            $table->string('sort', 100)->default('');
            $table->dateTime('created_at');
            $table->index(['user_id', 'resource']);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down(): void
    {
        Schema::dropIfExists('desk_views');
    }
};

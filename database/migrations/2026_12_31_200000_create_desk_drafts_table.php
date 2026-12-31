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
        Schema::create('desk_drafts', function (Blueprint $table) {
            $table->id();
            $table->string('user_id', 64);
            $table->string('form', 180);
            $table->string('step', 20)->default('');
            $table->longText('content');
            $table->dateTime('updated_at')->index();
            $table->unique(['user_id', 'form']);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down(): void
    {
        Schema::dropIfExists('desk_drafts');
    }
};

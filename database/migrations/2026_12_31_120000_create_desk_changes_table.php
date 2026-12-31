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
        Schema::create('desk_changes', function (Blueprint $table) {
            $table->id();
            $table->string('resource', 100);
            $table->string('record_key', 191);
            $table->string('title', 255)->default('');
            $table->string('event', 20);
            $table->string('action', 100)->default('');
            $table->longText('changes')->nullable();
            $table->string('user_id', 64)->nullable();
            $table->string('user_name', 255)->default('');
            $table->timestamp('created_at')->nullable();
            $table->index(['resource', 'record_key', 'id']);
            $table->index(['resource', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down(): void
    {
        Schema::dropIfExists('desk_changes');
    }
};

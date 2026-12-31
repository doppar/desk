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
        Schema::create('desk_team_user', function (Blueprint $table) {
            $table->id();
            $table->string('team_id', 64);
            $table->string('user_id', 64);
            $table->nullableTimestamps();
            $table->unique(['team_id', 'user_id']);
            $table->index('user_id');
        });

        Schema::create('desk_team_role', function (Blueprint $table) {
            $table->id();
            $table->string('team_id', 64);
            $table->string('user_id', 64);
            $table->unsignedBigInteger('role_id');
            $table->nullableTimestamps();
            $table->unique(['team_id', 'user_id', 'role_id']);
            $table->index('user_id');
            $table->index('role_id');
        });

        Schema::create('desk_team_invitations', function (Blueprint $table) {
            $table->id();
            $table->string('team_id', 64);
            $table->string('email', 191);
            $table->text('roles')->nullable();
            $table->string('token', 64);
            $table->string('invited_by', 255)->default('');
            $table->dateTime('expires_at');
            $table->nullableTimestamps();
            $table->unique(['team_id', 'email']);
        });

        Schema::table('desk_media', function (Blueprint $table) {
            $table->string('team_id', 64)->nullable();
            $table->index('team_id');
        });

        Schema::table('desk_changes', function (Blueprint $table) {
            $table->string('team_id', 64)->nullable();
            $table->index(['team_id', 'id']);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down(): void
    {
        foreach (['desk_changes' => ['team_id', 'id'], 'desk_media' => ['team_id']] as $name => $columns) {
            Schema::table($name, function (Blueprint $table) use ($columns) {
                $table->dropIndex($columns);
                $table->dropColumn('team_id');
            });
        }

        Schema::dropIfExists('desk_team_invitations');
        Schema::dropIfExists('desk_team_role');
        Schema::dropIfExists('desk_team_user');
    }
};

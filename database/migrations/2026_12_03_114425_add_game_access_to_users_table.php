<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The access of the users to the game: their Xbox gamertag, which the allowlist of the server takes, the
     * permission they play with, and since when they are blocked in the game (not in the panel).
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('gamertag')->nullable()->unique()->after('email');
            $table->string('game_permission')->default('member')->after('gamertag');
            $table->timestamp('game_blocked_at')->nullable()->after('game_permission');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['gamertag']);
            $table->dropColumn(['gamertag', 'game_permission', 'game_blocked_at']);
        });
    }
};

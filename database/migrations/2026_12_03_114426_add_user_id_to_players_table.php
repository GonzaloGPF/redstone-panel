<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The user of the panel a player of the log is: the one whose gamertag they connected with, or the one an admin
     * linked them to.
     */
    public function up(): void
    {
        Schema::table('players', function (Blueprint $table) {
            $table->foreignUlid('user_id')->nullable()->after('id')->constrained('users')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('players', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What an operation needs besides its target: the new settings of server.properties, for instance.
     */
    public function up(): void
    {
        Schema::table('server_operations', function (Blueprint $table) {
            $table->json('payload')->nullable()->after('target');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('server_operations', function (Blueprint $table) {
            $table->dropColumn('payload');
        });
    }
};

<?php

use App\Enums\UpgradeStatuses;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('server_upgrades', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('from_version')->nullable();
            $table->string('to_version');
            $table->string('download_url');
            $table->string('status')->default(UpgradeStatuses::PENDING->value)->index();
            $table->json('log')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('server_upgrades');
    }
};

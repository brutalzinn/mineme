<?php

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
        Schema::create('commits', function (Blueprint $table) {
            // NOTE: not auto-incrementing — id is a short hash string (12 hex chars).
            // SIMPLIFICATION NOTE: on MySQL this char(12) should carry an explicit
            // ascii_bin collation; SQLite dev DB doesn't need that distinction.
            $table->char('id', 12)->primary();

            $table->foreignId('modpack_id')->constrained('modpacks')->cascadeOnDelete();

            $table->char('parent_id', 12)->nullable();
            $table->foreign('parent_id')->references('id')->on('commits')->nullOnDelete();

            $table->string('message', 255);

            // Commits are immutable: created_at only, no updated_at.
            $table->timestamp('created_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('commits');
    }
};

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
        Schema::create('commit_jobs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('modpack_id')->constrained('modpacks')->cascadeOnDelete();
            $table->enum('status', ['pending', 'processing', 'done', 'failed'])->default('pending');
            $table->text('error_message')->nullable();

            // NOTE: no FK constraint here, mirroring modpacks.head_commit_id -
            // the commit referenced here is created by the job itself, after
            // this row already exists, so there's no ordering issue, but we
            // keep it consistent with the rest of the schema (hash-like
            // columns reference commits.id without a DB-level FK).
            $table->char('resulting_commit_id', 12)->nullable();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('commit_jobs');
    }
};

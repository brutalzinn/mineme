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
        Schema::create('commit_files', function (Blueprint $table) {
            $table->id();

            $table->char('commit_id', 12);
            $table->foreign('commit_id')->references('id')->on('commits')->cascadeOnDelete();

            $table->string('file_path', 500);

            $table->char('file_hash', 40);
            $table->foreign('file_hash')->references('hash')->on('file_blobs');

            $table->enum('change_type', ['added', 'modified', 'unchanged'])->nullable();

            $table->timestamps();

            // Each commit stores a FULL SNAPSHOT of the tree: one row per
            // file path per commit, so a path can only appear once per commit.
            $table->unique(['commit_id', 'file_path']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('commit_files');
    }
};

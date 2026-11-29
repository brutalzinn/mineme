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
        Schema::create('file_blobs', function (Blueprint $table) {
            // NOTE: not auto-incrementing — hash is the SHA1 hex digest (40 chars)
            // of the file's contents, content-addressable storage key.
            // SIMPLIFICATION NOTE: on MySQL this char(40) should carry an explicit
            // ascii_bin collation; SQLite dev DB doesn't need that distinction.
            $table->char('hash', 40)->primary();

            $table->unsignedBigInteger('size_bytes');
            $table->string('mime_type', 100)->nullable();
            $table->string('storage_path', 255);

            $table->timestamp('created_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('file_blobs');
    }
};

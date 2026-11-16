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
        Schema::create('modpacks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->string('cover_image')->nullable();
            $table->enum('loader_type', ['forge', 'fabric']);
            $table->string('mc_version', 20);

            // NOTE: head_commit_id intentionally has NO foreign key constraint.
            // commits.modpack_id -> modpacks.id would create a circular FK
            // dependency with modpacks.head_commit_id -> commits.id, so
            // referential integrity for this column is enforced in application
            // code only (ModpackDiffService / seeders), not at the DB level.
            //
            // SIMPLIFICATION NOTE: this is SQLite for local dev. If/when this
            // migrates to MySQL, char(12) columns that hold hex hash strings
            // (like this one, and commits.id / commits.parent_id) should add
            // an explicit `ascii_bin` collation for correct byte-for-byte,
            // case-sensitive comparisons and a smaller index footprint.
            $table->char('head_commit_id', 12)->nullable();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('modpacks');
    }
};

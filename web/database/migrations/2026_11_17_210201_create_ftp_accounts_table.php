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
        Schema::create('ftp_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('modpack_id')->unique()->constrained('modpacks')->cascadeOnDelete();
            $table->string('username')->unique();
            // Encrypted with APP_KEY at the model level: the plaintext is only
            // kept so the owner can see their own credentials again and so the
            // SFTPGo user can be re-pushed. SFTPGo stores its own hash.
            $table->text('password');
            $table->boolean('enabled')->default(true);
            $table->timestamp('last_ingested_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ftp_accounts');
    }
};

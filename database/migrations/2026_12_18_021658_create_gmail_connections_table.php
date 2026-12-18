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
        Schema::create('gmail_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('gmail_email')->unique();
            $table->text('access_token')->nullable();
            $table->text('refresh_token');
            $table->timestamp('access_token_expires_at')->nullable();
            $table->string('history_id')->nullable();
            $table->timestamp('watch_expires_at')->nullable();
            $table->string('sync_status')->default('syncing');
            $table->text('sync_error')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();

            $table->index('watch_expires_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('gmail_connections');
    }
};

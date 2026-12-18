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
        Schema::create('gmail_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gmail_connection_id')->constrained()->cascadeOnDelete();
            $table->string('gmail_message_id');
            $table->string('thread_id')->nullable();
            $table->text('from_name')->nullable();
            $table->text('from_address')->nullable();
            $table->text('subject');
            $table->longText('html_body');
            $table->timestamp('received_at');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->unique(['gmail_connection_id', 'gmail_message_id']);
            $table->index(['gmail_connection_id', 'received_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('gmail_messages');
    }
};

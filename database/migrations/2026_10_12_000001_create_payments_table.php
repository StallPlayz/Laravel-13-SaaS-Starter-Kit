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
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type'); // subscription, invoice
            $table->string('order_id')->unique();
            $table->decimal('amount', 12, 2);
            $table->string('status')->default('pending'); // pending, settlement, capture, deny, expire, cancel
            $table->string('payment_type')->nullable(); // bank_transfer, gopay, qris, cstore, credit_card
            $table->string('snap_token')->nullable();
            $table->string('snap_redirect_url')->nullable();
            $table->json('raw_response')->nullable();
            $table->timestamp('settled_at')->nullable();
            $table->timestamps();
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->string('snap_token')->nullable()->after('payment_link');
        });

        Schema::table('workspaces', function (Blueprint $table) {
            $table->timestamp('tier_expires_at')->nullable()->after('tier');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('workspaces', function (Blueprint $table) {
            $table->dropColumn('tier_expires_at');
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn('snap_token');
        });

        Schema::dropIfExists('payments');
    }
};

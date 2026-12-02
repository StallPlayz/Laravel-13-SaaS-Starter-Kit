<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('account_tier_expires_at')->nullable()->after('account_tier');
        });

        $legacyProOwners = DB::table('workspaces')
            ->select('owner_id')
            ->selectRaw('MAX(tier_expires_at) as latest_expiry')
            ->where('tier', 'pro')
            ->where('tier_expires_at', '>', now())
            ->groupBy('owner_id')
            ->get();

        foreach ($legacyProOwners as $legacyProOwner) {
            $accountTier = DB::table('users')
                ->where('id', $legacyProOwner->owner_id)
                ->value('account_tier');

            if ($accountTier === 'enterprise') {
                continue;
            }

            $expiresAt = $legacyProOwner->latest_expiry;

            DB::table('users')
                ->where('id', $legacyProOwner->owner_id)
                ->update([
                    'account_tier' => 'pro',
                    'account_tier_expires_at' => $expiresAt,
                    'max_workspaces' => 5,
                ]);

            DB::table('workspaces')
                ->where('owner_id', $legacyProOwner->owner_id)
                ->update([
                    'tier' => 'pro',
                    'tier_expires_at' => $expiresAt,
                ]);
        }

        DB::table('users')
            ->where('account_tier', 'pro')
            ->whereNotNull('account_tier_expires_at')
            ->where('account_tier_expires_at', '>', now())
            ->update(['max_workspaces' => 5]);

        DB::table('users')
            ->where('account_tier', 'pro')
            ->where(function ($query) {
                $query->whereNull('account_tier_expires_at')
                    ->orWhere('account_tier_expires_at', '<=', now());
            })
            ->update([
                'account_tier' => 'free',
                'account_tier_expires_at' => null,
                'max_workspaces' => 1,
            ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('account_tier_expires_at');
        });

        // The legacy workspace plans were consolidated into account plans and cannot be reversed safely.
    }
};

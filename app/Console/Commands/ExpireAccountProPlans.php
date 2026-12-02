<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('plans:expire-pro')]
#[Description('Downgrade expired Pro accounts to Free while preserving their workspaces and data')]
class ExpireAccountProPlans extends Command
{
    public function handle(): int
    {
        $expiredCount = 0;

        User::query()
            ->where('account_tier', 'pro')
            ->whereNotNull('account_tier_expires_at')
            ->where('account_tier_expires_at', '<=', now())
            ->chunkById(100, function ($users) use (&$expiredCount): void {
                foreach ($users as $user) {
                    DB::transaction(function () use ($user, &$expiredCount): void {
                        $expiredUser = User::query()->lockForUpdate()->find($user->id);

                        if (
                            ! $expiredUser
                            || $expiredUser->account_tier !== 'pro'
                            || ! $expiredUser->account_tier_expires_at
                            || $expiredUser->account_tier_expires_at->isFuture()
                        ) {
                            return;
                        }

                        $expiredUser->account_tier = 'free';
                        $expiredUser->max_workspaces = 1;
                        $expiredUser->account_tier_expires_at = null;
                        $expiredUser->save();

                        Workspace::query()
                            ->where('owner_id', $expiredUser->id)
                            ->update([
                                'tier' => 'free',
                                'tier_expires_at' => null,
                            ]);

                        $expiredCount++;
                    });
                }
            });

        $this->info("Downgraded {$expiredCount} expired Pro account(s).");

        return self::SUCCESS;
    }
}

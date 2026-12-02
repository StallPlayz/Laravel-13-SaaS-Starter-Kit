<?php

use App\Models\User;
use App\Models\Workspace;

it('downgrades expired Pro accounts without deleting their workspaces', function () {
    $expiredUser = User::factory()->create([
        'account_tier' => 'pro',
        'account_tier_expires_at' => now()->subMinute(),
        'max_workspaces' => 5,
    ]);
    $workspace = Workspace::factory()
        ->for($expiredUser, 'owner')
        ->create([
            'tier' => 'pro',
            'tier_expires_at' => now()->subMinute(),
        ]);

    $this->artisan('plans:expire-pro')
        ->assertExitCode(0);

    $expiredUser->refresh();
    $workspace->refresh();

    expect($expiredUser->account_tier)->toBe('free')
        ->and($expiredUser->max_workspaces)->toBe(1)
        ->and($expiredUser->account_tier_expires_at)->toBeNull()
        ->and($workspace->tier)->toBe('free')
        ->and($workspace->tier_expires_at)->toBeNull();

    $this->assertModelExists($workspace);
});

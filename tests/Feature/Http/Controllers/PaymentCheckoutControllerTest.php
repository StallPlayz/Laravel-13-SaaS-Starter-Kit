<?php

use App\Models\User;
use App\Models\Workspace;

it('does not expose the retired workspace-level subscription checkout', function () {
    $user = User::factory()->create();
    $workspace = Workspace::factory()
        ->for($user, 'owner')
        ->create(['tier' => 'free']);

    $this->actingAs($user)
        ->postJson("/workspaces/{$workspace->slug}/subscription/checkout")
        ->assertNotFound();
});

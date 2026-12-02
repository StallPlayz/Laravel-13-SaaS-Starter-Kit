<?php

use App\Models\User;
use App\Models\Workspace;

it('switches workspaces and redirects over the forwarded HTTPS scheme', function () {
    $user = User::factory()->create();
    $workspace = Workspace::factory()
        ->for($user, 'owner')
        ->create();
    $user->workspaces()->attach($workspace, ['role' => 'owner']);

    $response = $this->actingAs($user)
        ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
        ->withHeader('X-Forwarded-Host', 'proxy.test')
        ->withHeader('X-Forwarded-Proto', 'https')
        ->post('/workspaces/switch', [
            'workspace_id' => $workspace->id,
        ]);

    $response->assertRedirect("https://proxy.test/workspaces/{$workspace->slug}/dashboard");
    $response->assertSessionHas('active_workspace_id', $workspace->id);
});

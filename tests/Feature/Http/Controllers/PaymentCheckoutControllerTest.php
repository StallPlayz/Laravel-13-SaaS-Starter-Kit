<?php

use App\Models\User;
use App\Models\Workspace;

it('creates a subscription checkout for the plan price', function () {
    config([
        'services.midtrans.client_key' => 'test-client-key',
        'services.midtrans.server_key' => 'test-server-key',
    ]);

    $user = User::factory()->create();
    $workspace = Workspace::factory()
        ->for($user, 'owner')
        ->create(['tier' => 'free']);

    $snap = Mockery::mock('alias:Midtrans\Snap');
    $snap->shouldReceive('getSnapToken')
        ->once()
        ->with(Mockery::on(fn (array $params): bool => (
            $params['transaction_details']['gross_amount'] === 490_000
            && $params['item_details'][0]['price'] === 490_000
        )))
        ->andReturn('test-snap-token');

    $response = $this->actingAs($user)
        ->postJson(route('workspaces.subscription.checkout', $workspace));

    $response->assertOk()
        ->assertJson([
            'snap_token' => 'test-snap-token',
            'client_key' => 'test-client-key',
        ]);

    $this->assertDatabaseHas('payments', [
        'workspace_id' => $workspace->id,
        'type' => 'subscription',
        'amount' => '490000.00',
        'status' => 'pending',
    ]);
});

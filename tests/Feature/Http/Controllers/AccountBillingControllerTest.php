<?php

use App\Models\Payment;
use App\Models\User;
use App\Models\Workspace;
use Inertia\Testing\AssertableInertia as Assert;

it('shows the signed-in account plan and owned workspace allowance', function () {
    $user = User::factory()->create();
    Workspace::factory()->for($user, 'owner')->create();

    $this->actingAs($user)
        ->get(route('billing.show'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/Billing')
            ->where('plan.tier', 'free')
            ->where('plan.owned_workspaces', 1)
            ->where('plan.workspace_limit', 1)
            ->where('plan.monthly_price', 490_000)
        );
});

it('creates a pending account-level Pro payment for the monthly price', function () {
    config([
        'services.midtrans.client_key' => 'test-client-key',
        'services.midtrans.server_key' => 'test-server-key',
    ]);

    $user = User::factory()->create();
    Workspace::factory()->for($user, 'owner')->create();

    $snap = Mockery::mock('alias:Midtrans\Snap');
    $snap->shouldReceive('getSnapToken')
        ->once()
        ->with(Mockery::on(fn (array $params): bool => (
            $params['transaction_details']['gross_amount'] === 490_000
            && $params['item_details'][0]['price'] === 490_000
            && $params['item_details'][0]['id'] === 'ACCOUNT-PRO-MONTHLY'
        )))
        ->andReturn('test-snap-token');

    $response = $this->actingAs($user)
        ->postJson(route('billing.checkout'));

    $response->assertOk()
        ->assertJson([
            'snap_token' => 'test-snap-token',
            'client_key' => 'test-client-key',
        ]);

    $payment = Payment::query()->sole();

    expect($payment->user_id)->toBe($user->id)
        ->and($payment->workspace_id)->toBeNull()
        ->and($payment->type)->toBe('account_subscription')
        ->and($payment->amount)->toBe('490000.00')
        ->and($payment->status)->toBe('pending');

    expect($user->refresh()->activeAccountTier())->toBe('free');
});

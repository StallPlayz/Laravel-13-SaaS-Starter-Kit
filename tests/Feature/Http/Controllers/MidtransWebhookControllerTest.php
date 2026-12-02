<?php

use App\Models\Payment;
use App\Models\User;
use App\Models\Workspace;

it('activates the account Pro plan after a settled payment and ignores duplicate notifications', function () {
    config(['services.midtrans.server_key' => 'test-server-key']);
    $this->travelTo('2026-01-15 12:00:00');

    $user = User::factory()->create();
    $workspace = Workspace::factory()
        ->for($user, 'owner')
        ->create(['tier' => 'free']);
    $orderId = 'ACC-SUB-test';

    Payment::create([
        'user_id' => $user->id,
        'type' => 'account_subscription',
        'order_id' => $orderId,
        'amount' => 1,
        'status' => 'pending',
    ]);

    $payload = [
        'order_id' => $orderId,
        'transaction_id' => 'midtrans-transaction-test',
        'status_code' => '200',
        'gross_amount' => '1.00',
        'transaction_status' => 'settlement',
        'fraud_status' => 'accept',
        'payment_type' => 'qris',
        'status_message' => 'Success, transaction is found',
    ];
    $payload['signature_key'] = hash(
        'sha512',
        $payload['order_id'].$payload['status_code'].$payload['gross_amount'].'test-server-key',
    );

    $response = $this->postJson(route('midtrans.notification'), $payload);

    $response->assertOk()
        ->assertExactJson(['message' => 'OK']);

    $this->assertDatabaseHas('payments', [
        'order_id' => $orderId,
        'status' => 'settlement',
        'payment_type' => 'qris',
    ]);
    $this->assertDatabaseHas('users', [
        'id' => $user->id,
        'account_tier' => 'pro',
        'max_workspaces' => 5,
        'account_tier_expires_at' => '2026-02-15 12:00:00',
    ]);
    $this->assertDatabaseHas('workspaces', [
        'id' => $workspace->id,
        'tier' => 'pro',
    ]);

    $this->travel(2)->days();

    $this->postJson(route('midtrans.notification'), $payload)
        ->assertOk();

    expect($user->refresh()->account_tier_expires_at->toDateTimeString())
        ->toBe('2026-02-15 12:00:00');
});

it('extends the current Pro period when a manual renewal settles early', function () {
    config(['services.midtrans.server_key' => 'test-server-key']);
    $this->travelTo('2026-01-15 12:00:00');

    $user = User::factory()->create([
        'account_tier' => 'pro',
        'account_tier_expires_at' => '2026-02-15 12:00:00',
        'max_workspaces' => 5,
    ]);
    $workspace = Workspace::factory()
        ->for($user, 'owner')
        ->create(['tier' => 'pro']);
    $orderId = 'ACC-SUB-renewal-test';

    Payment::create([
        'user_id' => $user->id,
        'type' => 'account_subscription',
        'order_id' => $orderId,
        'amount' => 490_000,
        'status' => 'pending',
    ]);

    $payload = [
        'order_id' => $orderId,
        'status_code' => '200',
        'gross_amount' => '490000.00',
        'transaction_status' => 'settlement',
        'fraud_status' => 'accept',
        'payment_type' => 'qris',
    ];
    $payload['signature_key'] = hash(
        'sha512',
        $payload['order_id'].$payload['status_code'].$payload['gross_amount'].'test-server-key',
    );

    $this->postJson(route('midtrans.notification'), $payload)
        ->assertOk();

    expect($user->refresh()->account_tier_expires_at->toDateTimeString())
        ->toBe('2026-03-15 12:00:00');

    $this->assertDatabaseHas('workspaces', [
        'id' => $workspace->id,
        'tier' => 'pro',
        'tier_expires_at' => '2026-03-15 12:00:00',
    ]);
});

<?php

use App\Models\Payment;
use App\Models\User;
use App\Models\Workspace;

it('applies a settled QRIS notification to the payment and workspace', function () {
    config(['services.midtrans.server_key' => 'test-server-key']);

    $user = User::factory()->create();
    $workspace = Workspace::factory()
        ->for($user, 'owner')
        ->create(['tier' => 'free']);
    $orderId = 'SUB-'.$workspace->id.'-test';

    Payment::create([
        'workspace_id' => $workspace->id,
        'user_id' => $user->id,
        'type' => 'subscription',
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
    $this->assertDatabaseHas('workspaces', [
        'id' => $workspace->id,
        'tier' => 'pro',
    ]);
});

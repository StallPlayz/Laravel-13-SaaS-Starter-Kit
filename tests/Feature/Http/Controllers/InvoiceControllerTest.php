<?php

use App\Models\Invoice;
use App\Models\User;
use App\Models\Workspace;
use Inertia\Testing\AssertableInertia as Assert;

it('creates an invoice with calculated totals and line items', function () {
    $owner = User::factory()->create();
    $workspace = Workspace::factory()->for($owner, 'owner')->create(['is_suspended' => false]);
    $workspace->users()->attach($owner, ['role' => 'owner']);

    $response = $this->actingAs($owner)->post(route('invoices.store', $workspace), [
        'client_name' => 'Acme Studio',
        'client_email' => 'billing@example.test',
        'issue_date' => '2026-12-01',
        'due_date' => '2026-12-31',
        'notes' => 'December services',
        'items' => [
            ['description' => 'Design', 'quantity' => 2, 'unit_price' => 125],
            ['description' => 'Development', 'quantity' => 3, 'unit_price' => 250],
        ],
    ]);

    $invoice = Invoice::query()->with('items')->sole();

    $response->assertRedirect(route('invoices.show', [$workspace, $invoice->id]))
        ->assertSessionHas('success', 'Invoice created successfully.');
    expect($invoice->invoice_number)->toBe('INV-0001')
        ->and($invoice->subtotal)->toBe('1000.00')
        ->and($invoice->tax)->toBe('0.00')
        ->and($invoice->total)->toBe('1000.00')
        ->and($invoice->status)->toBe('draft')
        ->and($invoice->items)->toHaveCount(2)
        ->and($invoice->items[0]->total)->toBe('250.00')
        ->and($invoice->items[1]->total)->toBe('750.00');
});

it('rejects invoice line items with a zero quantity', function () {
    $owner = User::factory()->create();
    $workspace = Workspace::factory()->for($owner, 'owner')->create(['is_suspended' => false]);
    $workspace->users()->attach($owner, ['role' => 'owner']);

    $this->actingAs($owner)
        ->from(route('invoices.create', $workspace))
        ->post(route('invoices.store', $workspace), [
            'client_name' => 'Acme Studio',
            'issue_date' => '2026-12-01',
            'items' => [
                ['description' => 'Design', 'quantity' => 0, 'unit_price' => 125],
            ],
        ])
        ->assertSessionHasErrors([
            'items.0.quantity' => 'The items.0.quantity field must be at least 1.',
        ]);

    expect(Invoice::query()->exists())->toBeFalse();
});

it('forbids a workspace member from creating an invoice', function () {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $workspace = Workspace::factory()->for($owner, 'owner')->create(['is_suspended' => false]);
    $workspace->users()->attach($owner, ['role' => 'owner']);
    $workspace->users()->attach($member, ['role' => 'member']);

    $this->actingAs($member)
        ->post(route('invoices.store', $workspace), [])
        ->assertForbidden();

    expect(Invoice::query()->exists())->toBeFalse();
});

it('shows an invoice only to its client or a workspace manager', function () {
    $owner = User::factory()->create();
    $client = User::factory()->create();
    $otherClient = User::factory()->create();
    $workspace = Workspace::factory()->for($owner, 'owner')->create(['is_suspended' => false]);
    $workspace->users()->attach($owner, ['role' => 'owner']);
    $workspace->users()->attach($client, ['role' => 'client']);
    $workspace->users()->attach($otherClient, ['role' => 'client']);
    $invoice = $workspace->invoices()->create([
        'client_id' => $client->id,
        'client_name' => $client->name,
        'invoice_number' => 'INV-1001',
        'issue_date' => '2026-12-01',
        'subtotal' => 100,
        'tax' => 0,
        'total' => 100,
        'status' => 'sent',
    ]);

    $this->actingAs($client)
        ->get(route('invoices.show', [$workspace, $invoice]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('invoices/Show')
            ->where('invoice.id', $invoice->id)
        );

    $this->actingAs($otherClient)
        ->get(route('invoices.show', [$workspace, $invoice]))
        ->assertForbidden();
});

it('updates an invoice status only for a workspace manager', function () {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $workspace = Workspace::factory()->for($owner, 'owner')->create(['is_suspended' => false]);
    $workspace->users()->attach($owner, ['role' => 'owner']);
    $workspace->users()->attach($member, ['role' => 'member']);
    $invoice = $workspace->invoices()->create([
        'client_name' => 'Acme Studio',
        'invoice_number' => 'INV-1002',
        'issue_date' => '2026-12-01',
        'subtotal' => 100,
        'tax' => 0,
        'total' => 100,
        'status' => 'draft',
    ]);

    $this->actingAs($member)
        ->patch(route('invoices.updateStatus', [$workspace, $invoice]), ['status' => 'sent'])
        ->assertForbidden();

    $this->actingAs($owner)
        ->patch(route('invoices.updateStatus', [$workspace, $invoice]), ['status' => 'sent'])
        ->assertRedirect();

    expect($invoice->refresh()->status)->toBe('sent');
});

it('hides an invoice belonging to another workspace', function () {
    $owner = User::factory()->create();
    $otherOwner = User::factory()->create();
    $workspace = Workspace::factory()->for($owner, 'owner')->create(['is_suspended' => false]);
    $workspace->users()->attach($owner, ['role' => 'owner']);
    $otherWorkspace = Workspace::factory()->for($otherOwner, 'owner')->create(['is_suspended' => false]);
    $otherWorkspace->users()->attach($otherOwner, ['role' => 'owner']);
    $invoice = $otherWorkspace->invoices()->create([
        'client_name' => 'Acme Studio',
        'invoice_number' => 'INV-1003',
        'issue_date' => '2026-12-01',
        'subtotal' => 100,
        'tax' => 0,
        'total' => 100,
        'status' => 'draft',
    ]);

    $this->actingAs($owner)
        ->get(route('invoices.show', [$workspace, $invoice]))
        ->assertNotFound();
});

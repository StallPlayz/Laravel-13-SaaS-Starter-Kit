<?php

use App\Models\User;
use App\Models\Workspace;

it('lets a workspace owner generate a six-digit support pin valid for one day', function () {
    $this->travelTo('2026-12-03 09:00:00');
    $owner = User::factory()->create();
    $workspace = Workspace::factory()->for($owner, 'owner')->create(['is_suspended' => false]);
    $workspace->users()->attach($owner, ['role' => 'owner']);

    $this->actingAs($owner)
        ->withSession(['active_workspace_id' => $workspace->id])
        ->post(route('user.support-pin.store'))
        ->assertRedirect()
        ->assertSessionHas('success', 'Support PIN generated successfully.');

    $owner->refresh();
    expect($owner->support_pin)->toMatch('/^\d{6}$/')
        ->and($owner->support_pin_expires_at->toDateTimeString())
        ->toBe('2026-12-04 09:00:00');
});

it('forbids a workspace member from generating a support pin', function () {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $workspace = Workspace::factory()->for($owner, 'owner')->create(['is_suspended' => false]);
    $workspace->users()->attach($owner, ['role' => 'owner']);
    $workspace->users()->attach($member, ['role' => 'member']);

    $this->actingAs($member)
        ->withSession(['active_workspace_id' => $workspace->id])
        ->from(route('dashboard'))
        ->post(route('user.support-pin.store'))
        ->assertRedirect(route('dashboard'))
        ->assertSessionHas('error', 'Only Workspace Owners can authorize Support PINs.');

    expect($member->fresh()->support_pin)->toBeNull();
});

it('requires an active workspace before generating a support pin', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->from(route('dashboard'))
        ->post(route('user.support-pin.store'))
        ->assertRedirect(route('dashboard'))
        ->assertSessionHas('error', 'You must have an active workspace to request support.');

    expect($user->fresh()->support_pin)->toBeNull();
});

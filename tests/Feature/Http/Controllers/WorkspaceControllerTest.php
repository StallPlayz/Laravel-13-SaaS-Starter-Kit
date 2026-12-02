<?php

use App\Models\User;
use App\Models\Workspace;
use Inertia\Testing\AssertableInertia as Assert;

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

it('limits a Free account to one owned workspace', function () {
    $user = User::factory()->create();
    Workspace::factory()->for($user, 'owner')->create();

    $this->actingAs($user)
        ->from(route('workspaces.create'))
        ->post(route('workspaces.store'), [
            'name' => 'Second Agency',
            'slug' => 'second-agency',
        ])
        ->assertSessionHasErrors([
            'name' => 'You have reached the maximum number of workspaces for your account plan.',
        ]);

    expect(Workspace::query()->where('owner_id', $user->id)->count())->toBe(1);
});

it('allows a Pro account to own five workspaces and makes new ones Pro', function () {
    $user = User::factory()->create([
        'account_tier' => 'pro',
        'account_tier_expires_at' => now()->addMonth(),
        'max_workspaces' => 5,
    ]);

    Workspace::factory()
        ->count(4)
        ->for($user, 'owner')
        ->create(['tier' => 'pro']);

    $response = $this->actingAs($user)
        ->post(route('workspaces.store'), [
            'name' => 'Fifth Agency',
            'slug' => 'fifth-agency',
        ]);

    $response->assertRedirect(route('workspaces.dashboard', 'fifth-agency'));

    $workspace = Workspace::query()->where('slug', 'fifth-agency')->firstOrFail();

    expect($workspace->tier)->toBe('pro')
        ->and($workspace->tier_expires_at->toDateString())
        ->toBe($user->account_tier_expires_at->toDateString());

    $this->from(route('workspaces.create'))
        ->post(route('workspaces.store'), [
            'name' => 'Sixth Agency',
            'slug' => 'sixth-agency',
        ])
        ->assertSessionHasErrors('name');

    expect(Workspace::query()->where('owner_id', $user->id)->count())->toBe(5);
});

it('shows the owner account Pro tier to an invited workspace member', function () {
    $owner = User::factory()->create([
        'account_tier' => 'pro',
        'account_tier_expires_at' => now()->addMonth(),
        'max_workspaces' => 5,
    ]);
    $member = User::factory()->create();
    $workspace = Workspace::factory()
        ->for($owner, 'owner')
        ->create(['tier' => 'free']);
    $member->workspaces()->attach($workspace, ['role' => 'member']);

    $this->actingAs($member)
        ->withSession(['active_workspace_id' => $workspace->id])
        ->get(route('workspaces.dashboard', $workspace))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('workspace.tier', 'pro')
            ->where('role', 'member')
        );
});

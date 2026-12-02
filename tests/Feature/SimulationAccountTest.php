<?php

use App\Models\User;
use App\Models\Workspace;
use Inertia\Testing\AssertableInertia as Assert;

test('super admins can create pre-verified simulation accounts', function () {
    $admin = User::factory()->create(['platform_role' => 'super_admin']);

    $response = $this->actingAs($admin)->post(route('admin.simulation-accounts.store'), [
        'name' => 'Demo Account',
        'email' => 'SYNCdesk.demo@gmail.com',
        'password' => 'testing-password',
        'password_confirmation' => 'testing-password',
    ]);

    $response->assertRedirect(route('admin.simulation-accounts.index'));

    $this->assertDatabaseHas('users', [
        'name' => 'Demo Account',
        'email' => 'syncdesk.demo@gmail.com',
        'platform_role' => 'user',
        'is_simulation' => true,
    ]);

    $simulationAccount = User::query()->where('email', 'syncdesk.demo@gmail.com')->firstOrFail();

    expect($simulationAccount->email_verified_at)->not->toBeNull()
        ->and($simulationAccount->two_factor_secret)->toBeNull()
        ->and($simulationAccount->two_factor_recovery_codes)->toBeNull();
});

test('simulation accounts require the reserved email format', function () {
    $admin = User::factory()->create(['platform_role' => 'super_admin']);

    $this->actingAs($admin)
        ->from(route('admin.simulation-accounts.index'))
        ->post(route('admin.simulation-accounts.store'), [
            'name' => 'Demo Account',
            'email' => 'demo@gmail.com',
            'password' => 'testing-password',
            'password_confirmation' => 'testing-password',
        ])
        ->assertSessionHasErrors('email')
        ->assertRedirect(route('admin.simulation-accounts.index'));

    $this->assertDatabaseMissing('users', ['email' => 'demo@gmail.com']);
});

test('simulation account passwords must be confirmed', function () {
    $admin = User::factory()->create(['platform_role' => 'super_admin']);

    $this->actingAs($admin)
        ->from(route('admin.simulation-accounts.index'))
        ->post(route('admin.simulation-accounts.store'), [
            'name' => 'Demo Account',
            'email' => 'syncdesk.demo@gmail.com',
            'password' => 'testing-password',
            'password_confirmation' => 'different-password',
        ])
        ->assertSessionHasErrors('password')
        ->assertRedirect(route('admin.simulation-accounts.index'));

    $this->assertDatabaseMissing('users', ['email' => 'syncdesk.demo@gmail.com']);
});

test('regular users cannot manage simulation accounts', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('admin.simulation-accounts.index'))
        ->assertRedirect(route('dashboard'));
});

test('simulation accounts do not appear in the global user directory', function () {
    $admin = User::factory()->create(['platform_role' => 'super_admin']);
    $user = User::factory()->create();
    $simulationAccount = User::factory()->create();
    $simulationAccount->forceFill(['is_simulation' => true])->save();

    $this->actingAs($admin)
        ->get(route('admin.users.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Users')
            ->has('users.data', 2)
            ->where('users.data', fn ($users) => $users
                ->pluck('email')
                ->sort()
                ->values()
                ->all() === collect([$user->email, $admin->email])->sort()->values()->all()),
        );
});

test('admins can switch into simulation accounts and back without verification', function () {
    $admin = User::factory()->create(['platform_role' => 'super_admin']);
    $simulationAccount = User::factory()->create();
    $simulationAccount->forceFill(['is_simulation' => true])->save();

    $this->actingAs($admin)
        ->post(route('admin.simulation-accounts.impersonate', $simulationAccount))
        ->assertRedirect(route('dashboard'))
        ->assertSessionHas('impersonator_id', $admin->id)
        ->assertSessionHas('simulation_mode', true);

    $this->assertAuthenticatedAs($simulationAccount);

    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('auth.isSimulationMode', true));

    $simulationAccount->forceFill(['email_verified_at' => null])->save();

    $this->post(route('admin.impersonation.leave'))
        ->assertRedirect(route('admin.simulation-accounts.index'))
        ->assertSessionMissing('simulation_mode')
        ->assertSessionMissing('impersonator_id');

    $this->assertAuthenticatedAs($admin);
});

test('admins cannot switch into or delete regular user accounts through simulation routes', function () {
    $admin = User::factory()->create(['platform_role' => 'super_admin']);
    $user = User::factory()->create();

    $this->actingAs($admin)
        ->post(route('admin.simulation-accounts.impersonate', $user))
        ->assertNotFound();

    $this->delete(route('admin.simulation-accounts.destroy', $user))
        ->assertNotFound();

    $this->assertModelExists($user);
});

test('the regular impersonation route refuses simulation accounts', function () {
    $admin = User::factory()->create(['platform_role' => 'super_admin']);
    $simulationAccount = User::factory()->create();
    $simulationAccount->forceFill(['is_simulation' => true])->save();

    $this->actingAs($admin)
        ->post(route('admin.users.impersonate', $simulationAccount), ['pin' => '123456'])
        ->assertNotFound();
});

test('admins can delete simulation accounts and their workspaces', function () {
    $admin = User::factory()->create(['platform_role' => 'super_admin']);
    $simulationAccount = User::factory()->create();
    $simulationAccount->forceFill(['is_simulation' => true])->save();
    $workspace = Workspace::factory()->create(['owner_id' => $simulationAccount->id]);

    $this->actingAs($admin)
        ->delete(route('admin.simulation-accounts.destroy', $simulationAccount))
        ->assertRedirect();

    $this->assertModelMissing($simulationAccount);
    $this->assertDatabaseMissing('workspaces', ['id' => $workspace->id]);
});

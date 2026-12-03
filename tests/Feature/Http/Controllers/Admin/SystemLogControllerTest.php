<?php

use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $storagePath = storage_path('framework/testing/system-logs-'.Str::uuid());
    app()->useStoragePath($storagePath);
    File::ensureDirectoryExists(storage_path('logs'));
});

afterEach(function () {
    File::deleteDirectory(app()->storagePath());
});

it('parses the selected daily log and filters entries by severity', function () {
    $this->travelTo('2026-12-03 09:00:00');
    $admin = User::factory()->create(['platform_role' => 'super_admin']);
    File::put(storage_path('logs/laravel-2026-12-03.log'), implode("\n", [
        '[2026-12-03 08:00:00] local.INFO: Application started',
        '[2026-12-03 08:30:00] local.ERROR: Database unavailable',
    ]));

    $this->actingAs($admin)
        ->get(route('admin.logs.index', ['date' => '2026-12-03']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/SystemLog')
            ->where('logs.data.0.level', 'ERROR')
            ->where('logs.data.1.level', 'INFO')
            ->where('today', '2026-12-03')
        );

    $this->actingAs($admin)
        ->get(route('admin.logs.index', ['search' => 'severity:error']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('logs.data', 1)
            ->where('logs.data.0.message', 'Database unavailable')
        );
});

it('downloads a CSV containing parsed log entries', function () {
    $this->travelTo('2026-12-03 09:00:00');
    $admin = User::factory()->create(['platform_role' => 'super_admin']);
    File::put(
        storage_path('logs/laravel-2026-12-03.log'),
        '[2026-12-03 08:30:00] local.ERROR: Database unavailable'
    );

    $response = $this->actingAs($admin)
        ->get(route('admin.logs.download', '2026-12-03'));

    $response
        ->assertOk()
        ->assertHeader('content-type', 'text/csv; charset=utf-8');

    expect($response->streamedContent())
        ->toContain('Timestamp,Environment,Severity,Message')
        ->toContain('"2026-12-03 08:30:00",local,ERROR,"Database unavailable"');
});

it('rejects invalid and missing log download dates', function () {
    $admin = User::factory()->create(['platform_role' => 'super_admin']);

    $this->actingAs($admin)
        ->get(route('admin.logs.download', 'not-a-date'))
        ->assertBadRequest();

    $this->actingAs($admin)
        ->get(route('admin.logs.download', '2026-12-03'))
        ->assertNotFound();
});

it('forbids non-admin users from viewing system logs', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('admin.logs.index'))
        ->assertRedirect(route('dashboard'))
        ->assertSessionHas('error', 'Unauthorized access.');
});

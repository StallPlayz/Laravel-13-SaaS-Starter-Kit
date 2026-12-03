<?php

use App\Models\Project;
use App\Models\ServiceRequest;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;

it('lets a workspace client submit a service request', function () {
    $owner = User::factory()->create();
    $client = User::factory()->create();
    $workspace = Workspace::factory()->for($owner, 'owner')->create(['is_suspended' => false]);
    $workspace->users()->attach($owner, ['role' => 'owner']);
    $workspace->users()->attach($client, ['role' => 'client']);

    $this->actingAs($client)
        ->from(route('service-requests.index', $workspace))
        ->post(route('service-requests.store', $workspace), [
            'title' => 'Add a reporting dashboard',
            'description' => 'We need a dashboard for monthly results.',
            'type' => 'project',
        ])
        ->assertRedirect(route('service-requests.index', $workspace))
        ->assertSessionHas('success', 'Service request submitted successfully.');

    $request = ServiceRequest::query()->sole();
    expect($request->workspace_id)->toBe($workspace->id)
        ->and($request->client_id)->toBe($client->id)
        ->and($request->status)->toBe('pending')
        ->and($request->type)->toBe('project');
});

it('rejects a service request without a description', function () {
    $owner = User::factory()->create();
    $client = User::factory()->create();
    $workspace = Workspace::factory()->for($owner, 'owner')->create(['is_suspended' => false]);
    $workspace->users()->attach($owner, ['role' => 'owner']);
    $workspace->users()->attach($client, ['role' => 'client']);

    $this->actingAs($client)
        ->from(route('service-requests.index', $workspace))
        ->post(route('service-requests.store', $workspace), [
            'title' => 'Request a report',
            'type' => 'general',
        ])
        ->assertSessionHasErrors([
            'description' => 'The description field is required.',
        ]);

    expect(ServiceRequest::query()->exists())->toBeFalse();
});

it('allows a workspace manager to convert a service request into a task', function () {
    $owner = User::factory()->create();
    $client = User::factory()->create();
    $workspace = Workspace::factory()->for($owner, 'owner')->create(['is_suspended' => false]);
    $workspace->users()->attach($owner, ['role' => 'owner']);
    $workspace->users()->attach($client, ['role' => 'client']);
    $project = Project::query()->create([
        'workspace_id' => $workspace->id,
        'name' => 'Reporting',
        'slug' => 'reporting',
        'status' => 'active',
    ]);
    $serviceRequest = $workspace->serviceRequests()->create([
        'client_id' => $client->id,
        'title' => 'Create report task',
        'description' => 'Build the report.',
        'status' => 'reviewed',
        'type' => 'task',
    ]);

    $this->actingAs($owner)
        ->from(route('service-requests.index', $workspace))
        ->post(route('service-requests.convert', [$workspace, $serviceRequest]), [
            'title' => 'Build report',
            'description' => 'Include monthly totals.',
            'type' => 'task',
            'project_id' => $project->id,
            'feedback' => 'Approved for planning.',
        ])
        ->assertRedirect(route('service-requests.index', $workspace))
        ->assertSessionHas('success', 'Service request converted successfully.');

    $task = Task::query()->sole();
    expect($task->project_id)->toBe($project->id)
        ->and($task->title)->toBe('Build report')
        ->and($task->status)->toBe('todo')
        ->and($serviceRequest->refresh()->status)->toBe('converted')
        ->and($serviceRequest->feedback)->toBe('Approved for planning.');
});

it('forbids a workspace client from changing service request status', function () {
    $owner = User::factory()->create();
    $client = User::factory()->create();
    $workspace = Workspace::factory()->for($owner, 'owner')->create(['is_suspended' => false]);
    $workspace->users()->attach($owner, ['role' => 'owner']);
    $workspace->users()->attach($client, ['role' => 'client']);
    $serviceRequest = $workspace->serviceRequests()->create([
        'client_id' => $client->id,
        'title' => 'Need a feature',
        'description' => 'Please add this feature.',
        'status' => 'pending',
        'type' => 'general',
    ]);

    $this->actingAs($client)
        ->patch(route('service-requests.updateStatus', [$workspace, $serviceRequest]), [
            'status' => 'reviewed',
        ])
        ->assertForbidden();

    expect($serviceRequest->refresh()->status)->toBe('pending');
});

it('hides a service request from a different workspace', function () {
    $owner = User::factory()->create();
    $otherOwner = User::factory()->create();
    $client = User::factory()->create();
    $workspace = Workspace::factory()->for($owner, 'owner')->create(['is_suspended' => false]);
    $workspace->users()->attach($owner, ['role' => 'owner']);
    $otherWorkspace = Workspace::factory()->for($otherOwner, 'owner')->create(['is_suspended' => false]);
    $otherWorkspace->users()->attach($otherOwner, ['role' => 'owner']);
    $serviceRequest = $otherWorkspace->serviceRequests()->create([
        'client_id' => $client->id,
        'title' => 'Private request',
        'description' => 'A request from another workspace.',
        'status' => 'pending',
        'type' => 'general',
    ]);

    $this->actingAs($owner)
        ->patch(route('service-requests.updateStatus', [$workspace, $serviceRequest]), [
            'status' => 'rejected',
        ])
        ->assertNotFound();
});

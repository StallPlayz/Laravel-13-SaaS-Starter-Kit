<?php

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use App\Notifications\TaskAssigned;
use Illuminate\Support\Facades\Notification;

it('creates a project for a workspace manager and assigns its members', function () {
    $owner = User::factory()->create();
    $workspace = Workspace::factory()->for($owner, 'owner')->create(['is_suspended' => false]);
    $workspace->users()->attach($owner, ['role' => 'owner']);
    $client = User::factory()->create();
    $workspace->users()->attach($client, ['role' => 'client']);

    $response = $this->actingAs($owner)->post(route('projects.store', $workspace), [
        'name' => 'Website refresh',
        'slug' => 'website-refresh',
        'description' => 'Redesign the customer website.',
        'user_ids' => [$client->id],
    ]);

    $project = Project::query()->where('slug', 'website-refresh')->sole();

    $response->assertRedirect(route('projects.show', [$workspace, $project]));
    $this->assertDatabaseHas('projects', [
        'id' => $project->id,
        'workspace_id' => $workspace->id,
        'status' => 'active',
    ]);
    $this->assertDatabaseHas('project_user', [
        'project_id' => $project->id,
        'user_id' => $client->id,
    ]);
});

it('forbids a workspace member from creating a project', function () {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $workspace = Workspace::factory()->for($owner, 'owner')->create(['is_suspended' => false]);
    $workspace->users()->attach($owner, ['role' => 'owner']);
    $workspace->users()->attach($member, ['role' => 'member']);

    $this->actingAs($member)
        ->post(route('projects.store', $workspace), [
            'name' => 'Unauthorized project',
            'slug' => 'unauthorized-project',
        ])
        ->assertForbidden();

    expect(Project::query()->where('workspace_id', $workspace->id)->exists())->toBeFalse();
});

it('creates a task and notifies its assignee and collaborators', function () {
    $owner = User::factory()->create();
    $assignee = User::factory()->create();
    $collaborator = User::factory()->create();
    $workspace = Workspace::factory()->for($owner, 'owner')->create(['is_suspended' => false]);
    $workspace->users()->attach($owner, ['role' => 'owner']);
    $workspace->users()->attach($assignee, ['role' => 'member']);
    $workspace->users()->attach($collaborator, ['role' => 'member']);
    $project = Project::query()->create([
        'workspace_id' => $workspace->id,
        'name' => 'Website refresh',
        'slug' => 'website-refresh',
        'status' => 'active',
    ]);
    Notification::fake();

    $response = $this->actingAs($owner)
        ->from(route('projects.tasks', [$workspace, $project]))
        ->post(route('projects.tasks.store', [$workspace, $project]), [
            'title' => 'Build the landing page',
            'status' => 'todo',
            'priority' => 'high',
            'assignee_id' => $assignee->id,
            'collaborator_ids' => [$collaborator->id],
        ]);

    $task = Task::query()->sole();

    $response->assertRedirect(route('projects.tasks', [$workspace, $project]));
    $this->assertDatabaseHas('tasks', [
        'id' => $task->id,
        'project_id' => $project->id,
        'title' => 'Build the landing page',
        'assignee_id' => $assignee->id,
    ]);
    $this->assertDatabaseHas('task_collaborators', [
        'task_id' => $task->id,
        'user_id' => $collaborator->id,
    ]);
    Notification::assertSentTo(
        $assignee,
        TaskAssigned::class,
        fn (TaskAssigned $notification, array $channels): bool => in_array('broadcast', $channels, true),
    );
    Notification::assertSentTo(
        $collaborator,
        TaskAssigned::class,
        fn (TaskAssigned $notification, array $channels): bool => in_array('broadcast', $channels, true),
    );
});

it('assigns a member-created task to the member even when another assignee is submitted', function () {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $otherMember = User::factory()->create();
    $workspace = Workspace::factory()->for($owner, 'owner')->create(['is_suspended' => false]);
    $workspace->users()->attach($owner, ['role' => 'owner']);
    $workspace->users()->attach($member, ['role' => 'member']);
    $workspace->users()->attach($otherMember, ['role' => 'member']);
    $project = Project::query()->create([
        'workspace_id' => $workspace->id,
        'name' => 'Website refresh',
        'slug' => 'website-refresh',
        'status' => 'active',
    ]);

    $this->actingAs($member)
        ->from(route('projects.tasks', [$workspace, $project]))
        ->post(route('projects.tasks.store', [$workspace, $project]), [
            'title' => 'Write copy',
            'status' => 'todo',
            'priority' => 'medium',
            'assignee_id' => $otherMember->id,
        ])
        ->assertRedirect(route('projects.tasks', [$workspace, $project]));

    $task = Task::query()->sole();
    expect($task->assignee_id)->toBe($member->id);
});

it('hides a project from a member of another workspace', function () {
    $owner = User::factory()->create();
    $otherOwner = User::factory()->create();
    $workspace = Workspace::factory()->for($owner, 'owner')->create(['is_suspended' => false]);
    $workspace->users()->attach($owner, ['role' => 'owner']);
    $otherWorkspace = Workspace::factory()->for($otherOwner, 'owner')->create(['is_suspended' => false]);
    $otherWorkspace->users()->attach($otherOwner, ['role' => 'owner']);
    $project = Project::query()->create([
        'workspace_id' => $otherWorkspace->id,
        'name' => 'Private project',
        'slug' => 'private-project',
        'status' => 'active',
    ]);

    $this->actingAs($owner)
        ->get(route('projects.show', [$workspace, $project]))
        ->assertNotFound();
});

it('allows a project client to approve a task', function () {
    $owner = User::factory()->create();
    $client = User::factory()->create();
    $workspace = Workspace::factory()->for($owner, 'owner')->create(['is_suspended' => false]);
    $workspace->users()->attach($owner, ['role' => 'owner']);
    $workspace->users()->attach($client, ['role' => 'client']);
    $project = Project::query()->create([
        'workspace_id' => $workspace->id,
        'name' => 'Website refresh',
        'slug' => 'website-refresh',
        'status' => 'active',
    ]);
    $project->users()->attach($client);
    $task = $project->tasks()->create([
        'title' => 'Review design',
        'status' => 'review',
        'priority' => 'medium',
        'requires_approval' => true,
        'approval_status' => 'pending',
    ]);

    $this->actingAs($client)
        ->from(route('projects.tasks', [$workspace, $project]))
        ->patch(route('projects.tasks.approve', [$workspace, $project, $task]), [
            'approval_status' => 'approved',
            'approval_feedback' => 'Looks good.',
        ])
        ->assertRedirect(route('projects.tasks', [$workspace, $project]));

    expect($task->refresh()->approval_status)->toBe('approved')
        ->and($task->status)->toBe('done')
        ->and($task->approval_feedback)->toBe('Looks good.');
});

it('forbids a workspace member from approving a project task', function () {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $workspace = Workspace::factory()->for($owner, 'owner')->create(['is_suspended' => false]);
    $workspace->users()->attach($owner, ['role' => 'owner']);
    $workspace->users()->attach($member, ['role' => 'member']);
    $project = Project::query()->create([
        'workspace_id' => $workspace->id,
        'name' => 'Website refresh',
        'slug' => 'website-refresh',
        'status' => 'active',
    ]);
    $project->users()->attach($member);
    $task = $project->tasks()->create([
        'title' => 'Review design',
        'status' => 'review',
        'priority' => 'medium',
        'requires_approval' => true,
        'approval_status' => 'pending',
    ]);

    $this->actingAs($member)
        ->patch(route('projects.tasks.approve', [$workspace, $project, $task]), [
            'approval_status' => 'approved',
        ])
        ->assertForbidden();

    expect($task->refresh()->approval_status)->toBe('pending')
        ->and($task->status)->toBe('review');
});

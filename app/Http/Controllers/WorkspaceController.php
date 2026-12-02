<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class WorkspaceController extends Controller
{
    public function switch(Request $request): RedirectResponse
    {
        $request->validate([
            'workspace_id' => ['required', 'exists:workspaces,id'],
        ]);

        /** @var Workspace $workspace */
        $workspace = Workspace::findOrFail($request->workspace_id);

        if (! Gate::allows('view-workspace', $workspace)) {
            abort(403);
        }

        $request->session()->put('active_workspace_id', $workspace->id);

        return redirect()->route('workspaces.dashboard', ['workspace' => $workspace->slug]);
    }

    public function create(): Response
    {
        return Inertia::render('workspaces/Create');
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'alpha_dash', 'max:255', 'unique:workspaces,slug'],
        ]);

        $userId = $request->user()->id;

        return DB::transaction(function () use ($request, $userId): RedirectResponse {
            $user = User::query()->lockForUpdate()->findOrFail($userId);
            $ownedWorkspacesCount = Workspace::query()
                ->where('owner_id', $user->id)
                ->count();

            if ($ownedWorkspacesCount >= $user->workspaceLimit()) {
                return back()->withErrors(['name' => 'You have reached the maximum number of workspaces for your account plan.']);
            }

            $tier = $user->activeAccountTier();
            $workspace = Workspace::create([
                'owner_id' => $user->id,
                'name' => $request->name,
                'slug' => $request->slug,
                'tier' => $tier === 'pro' ? 'pro' : 'free',
                'tier_expires_at' => $tier === 'pro' ? $user->account_tier_expires_at : null,
            ]);

            $user->workspaces()->attach($workspace->id, ['role' => 'owner']);

            $request->session()->put('active_workspace_id', $workspace->id);

            return redirect()->route('workspaces.dashboard', ['workspace' => $workspace->slug]);
        });
    }

    public function settings(Workspace $workspace): Response
    {
        if (! Gate::allows('manage-workspace', $workspace)) {
            abort(403);
        }

        return Inertia::render('workspaces/settings/General', [
            'workspace' => $workspace,
        ]);
    }

    public function appearance(Workspace $workspace): Response
    {
        if (! Gate::allows('manage-workspace', $workspace)) {
            abort(403);
        }

        return Inertia::render('workspaces/settings/Appearance', [
            'workspace' => $workspace,
        ]);
    }

    public function update(Request $request, Workspace $workspace): RedirectResponse
    {
        if (! Gate::allows('manage-workspace', $workspace)) {
            abort(403);
        }

        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'alpha_dash', 'max:255', 'unique:workspaces,slug,'.$workspace->id],
            'settings.description' => ['nullable', 'string', 'max:1000'],
            'settings.theme_color' => ['nullable', 'string', 'regex:/^#([a-fA-F0-9]{6}|[a-fA-F0-9]{3})$/'],
            'settings.website_url' => ['nullable', 'url', 'max:255'],
        ]);

        $workspace->update([
            'name' => $request->name,
            'slug' => $request->slug,
            'settings' => [
                'description' => $request->input('settings.description'),
                'theme_color' => $request->input('settings.theme_color'),
                'website_url' => $request->input('settings.website_url'),
            ],
        ]);

        return back()->with('success', 'Workspace updated successfully.');
    }
}

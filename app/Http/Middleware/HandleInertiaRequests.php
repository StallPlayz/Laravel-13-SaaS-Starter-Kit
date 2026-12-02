<?php

namespace App\Http\Middleware;

use App\Models\Workspace;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        $user = $request->user();
        $activeWorkspace = null;
        $currentRole = null;
        $availableWorkspaces = collect([]);
        $isGhostMode = $request->session()->has('ghost_workspace_id');
        $isImpersonating = $request->session()->has('impersonator_id');
        $isSimulationMode = (bool) $request->session()->get('simulation_mode', false) && $user?->is_simulation === true;

        if ($user) {
            if ($isGhostMode) {
                $activeWorkspaceId = $request->session()->get('ghost_workspace_id');
                $activeWorkspace = Workspace::query()->whereKey($activeWorkspaceId)->first();
                $activeWorkspace?->loadMissing('owner');
                $activeWorkspace?->setAttribute(
                    'tier',
                    $activeWorkspace->owner?->activeAccountTier() === 'pro' ? 'pro' : 'free',
                );
                $currentRole = 'owner';
                $availableWorkspaces = $activeWorkspace ? collect([$activeWorkspace]) : collect([]);
            } else {
                $activeWorkspaceId = $request->session()->get('active_workspace_id');

                $availableWorkspaces = $user->workspaces()->with('owner')->get();

                $availableWorkspaces->each(function (Workspace $workspace): void {
                    $workspace->setAttribute(
                        'tier',
                        $workspace->owner?->activeAccountTier() === 'pro' ? 'pro' : 'free',
                    );
                });

                if ($activeWorkspaceId) {
                    $activeWorkspace = $availableWorkspaces->firstWhere('id', $activeWorkspaceId);

                    if ($activeWorkspace) {
                        $currentRole = $user->workspaceRole($activeWorkspace);
                    }
                }
            }
        }

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user,
                'activeWorkspace' => $activeWorkspace,
                'currentRole' => $currentRole,
                'availableWorkspaces' => $availableWorkspaces,
                'isGhostMode' => $isGhostMode,
                'isImpersonating' => $isImpersonating,
                'isSimulationMode' => $isSimulationMode,
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
        ];
    }
}

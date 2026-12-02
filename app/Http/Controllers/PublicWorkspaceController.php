<?php

namespace App\Http\Controllers;

use App\Models\Workspace;
use Inertia\Inertia;
use Inertia\Response;

class PublicWorkspaceController extends Controller
{
    public function show(Workspace $workspace): Response
    {
        $workspace->loadMissing('owner');

        $workspace->setAttribute(
            'tier',
            $workspace->owner?->activeAccountTier() === 'pro' ? 'pro' : 'free',
        );

        return Inertia::render('workspaces/Public', [
            'workspace' => $workspace->only(['name', 'slug', 'tier', 'settings']),
        ]);
    }
}

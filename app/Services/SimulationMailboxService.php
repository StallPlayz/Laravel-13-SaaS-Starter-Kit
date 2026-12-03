<?php

namespace App\Services;

use App\Mail\WorkspaceInvite;
use App\Models\User;
use Illuminate\Support\Str;

class SimulationMailboxService
{
    public function captureIfSimulationRecipient(
        WorkspaceInvite $mailable,
        string $recipient,
        ?string $actionUrl = null,
    ): bool {
        $user = User::query()
            ->where('is_simulation', true)
            ->whereRaw('LOWER(email) = ?', [Str::lower($recipient)])
            ->first();

        if (! $user) {
            return false;
        }

        $envelope = $mailable->envelope();

        $user->simulationMailboxMessages()->create([
            'from_name' => config('mail.from.name'),
            'from_address' => config('mail.from.address'),
            'subject' => $envelope->subject ?? '(no subject)',
            'html_body' => $mailable->render(),
            'action_url' => $actionUrl,
        ]);

        return true;
    }
}

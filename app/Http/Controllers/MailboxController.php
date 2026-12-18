<?php

namespace App\Http\Controllers;

use App\Models\GmailMessage;
use App\Models\SimulationMailboxMessage;
use App\Services\GoogleOAuthService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MailboxController extends Controller
{
    public function index(Request $request, GoogleOAuthService $googleOAuth): Response
    {
        $user = $request->user();
        $connection = $user->is_simulation ? null : $user->gmailConnection;
        $messages = match (true) {
            $user->is_simulation => $user->simulationMailboxMessages()
                ->latest('created_at')
                ->latest('id')
                ->get(['id', 'from_name', 'from_address', 'subject', 'created_at', 'read_at']),
            $connection !== null => $connection->messages()
                ->latest('received_at')
                ->latest('id')
                ->limit(100)
                ->get()
                ->map(fn (GmailMessage $message): array => [
                    'id' => $message->id,
                    'from_name' => $message->from_name,
                    'from_address' => $message->from_address,
                    'subject' => $message->subject,
                    'created_at' => $message->received_at->toIso8601String(),
                    'read_at' => $message->read_at?->toIso8601String(),
                ]),
            default => collect(),
        };

        return Inertia::render('Mailbox/Inbox', [
            'messages' => $messages,
            'accountMode' => $user->is_simulation ? 'simulation' : 'real',
            'gmailConfigured' => $googleOAuth->isConfigured(),
            'gmailConnection' => $connection === null ? null : [
                'email' => $connection->gmail_email,
                'status' => $connection->sync_status,
                'error' => $connection->sync_error,
                'last_synced_at' => $connection->last_synced_at?->toIso8601String(),
            ],
        ]);
    }

    public function show(Request $request, int $messageId): Response
    {
        $user = $request->user();
        $message = $user->is_simulation
            ? $user->simulationMailboxMessages()->findOrFail($messageId)
            : $user->gmailConnection?->messages()->findOrFail($messageId);

        abort_if($message === null, 404);

        if ($message->read_at === null) {
            $message->update(['read_at' => now()]);
        }

        $messageData = $message instanceof SimulationMailboxMessage
            ? $message->only([
                'id',
                'from_name',
                'from_address',
                'subject',
                'html_body',
                'action_url',
                'created_at',
                'read_at',
            ])
            : [
                'id' => $message->id,
                'from_name' => $message->from_name,
                'from_address' => $message->from_address,
                'subject' => $message->subject,
                'html_body' => $message->html_body,
                'action_url' => 'https://mail.google.com/mail/u/0/#all/'.rawurlencode($message->gmail_message_id),
                'created_at' => $message->received_at,
                'read_at' => $message->read_at,
            ];

        return Inertia::render('Mailbox/Message', [
            'message' => $messageData,
        ]);
    }
}

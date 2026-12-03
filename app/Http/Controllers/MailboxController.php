<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MailboxController extends Controller
{
    public function index(Request $request): Response
    {
        $messages = $request->user()
            ->simulationMailboxMessages()
            ->latest('created_at')
            ->latest('id')
            ->get(['id', 'from_name', 'from_address', 'subject', 'created_at', 'read_at']);

        return Inertia::render('Mailbox/Inbox', [
            'messages' => $messages,
        ]);
    }

    public function show(Request $request, int $messageId): Response
    {
        $message = $request->user()
            ->simulationMailboxMessages()
            ->findOrFail($messageId);

        if ($message->read_at === null) {
            $message->update(['read_at' => now()]);
        }

        return Inertia::render('Mailbox/Message', [
            'message' => $message->only([
                'id',
                'from_name',
                'from_address',
                'subject',
                'html_body',
                'action_url',
                'created_at',
                'read_at',
            ]),
        ]);
    }
}

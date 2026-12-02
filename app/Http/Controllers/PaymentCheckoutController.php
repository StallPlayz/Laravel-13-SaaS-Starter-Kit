<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Workspace;
use App\Services\MidtransService;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Midtrans\Snap;

class PaymentCheckoutController extends Controller
{
    /**
     * Create Snap Token for Subscription upgrade (Free -> Pro)
     */
    public function createSubscriptionSnapToken(Request $request, Workspace $workspace, MidtransService $midtrans): JsonResponse
    {
        if (! Gate::allows('manage-workspace', $workspace)) {
            abort(403);
        }

        $user = $request->user();
        $amount = 490_000;
        $orderId = 'SUB-'.$workspace->id.'-'.time().'-'.Str::random(4);

        $params = [
            'transaction_details' => [
                'order_id' => $orderId,
                'gross_amount' => (int) $amount,
            ],
            'customer_details' => [
                'first_name' => $user->name,
                'email' => $user->email,
            ],
            'item_details' => [
                [
                    'id' => 'TIER-PRO-MONTHLY',
                    'price' => (int) $amount,
                    'quantity' => 1,
                    'name' => "{$workspace->name} - Pro Plan (1 Month)",
                ],
            ],
        ];

        try {
            $snapToken = Snap::getSnapToken($params);

            Payment::create([
                'workspace_id' => $workspace->id,
                'user_id' => $user->id,
                'type' => 'subscription',
                'order_id' => $orderId,
                'amount' => $amount,
                'status' => 'pending',
                'snap_token' => $snapToken,
            ]);

            return response()->json([
                'snap_token' => $snapToken,
                'client_key' => $midtrans->clientKey(),
                'snap_url' => $midtrans->snapJsUrl(),
            ]);
        } catch (Exception $e) {
            return response()->json([
                'message' => 'Failed to generate payment token: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Create Snap Token for Invoice Payment
     */
    public function createInvoiceSnapToken(Request $request, Workspace $workspace, Invoice $invoice, MidtransService $midtrans): JsonResponse
    {
        if (! Gate::allows('view-workspace', $workspace)) {
            abort(403);
        }

        if ($invoice->workspace_id !== $workspace->id) {
            abort(404);
        }

        $canManage = Gate::allows('manage-workspace', $workspace);
        if (! $canManage && $invoice->client_id !== $request->user()->id) {
            abort(403, 'You can only pay for your own invoices.');
        }

        if ($invoice->status === 'paid') {
            return response()->json(['message' => 'Invoice is already paid.'], 422);
        }

        $user = $request->user();
        $amount = (int) round((float) $invoice->total);
        $orderId = 'INV-'.$invoice->id.'-'.time().'-'.Str::random(4);

        $items = [];
        foreach ($invoice->items as $item) {
            $items[] = [
                'id' => 'ITEM-'.$item->id,
                'price' => (int) round((float) $item->unit_price),
                'quantity' => (int) $item->quantity,
                'name' => mb_strimwidth($item->description, 0, 45, '...'),
            ];
        }

        if (empty($items)) {
            $items[] = [
                'id' => 'INV-'.$invoice->id,
                'price' => $amount,
                'quantity' => 1,
                'name' => "Invoice {$invoice->invoice_number}",
            ];
        }

        $params = [
            'transaction_details' => [
                'order_id' => $orderId,
                'gross_amount' => $amount,
            ],
            'customer_details' => [
                'first_name' => $invoice->client_name ?: $user->name,
                'email' => $invoice->client_email ?: $user->email,
            ],
            'item_details' => $items,
        ];

        try {
            $snapToken = Snap::getSnapToken($params);

            Payment::create([
                'workspace_id' => $workspace->id,
                'user_id' => $user->id,
                'invoice_id' => $invoice->id,
                'type' => 'invoice',
                'order_id' => $orderId,
                'amount' => $amount,
                'status' => 'pending',
                'snap_token' => $snapToken,
            ]);

            $invoice->update(['snap_token' => $snapToken]);

            return response()->json([
                'snap_token' => $snapToken,
                'client_key' => $midtrans->clientKey(),
                'snap_url' => $midtrans->snapJsUrl(),
            ]);
        } catch (Exception $e) {
            return response()->json([
                'message' => 'Failed to generate invoice payment token: '.$e->getMessage(),
            ], 500);
        }
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use App\Models\Workspace;
use App\Services\MidtransService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MidtransWebhookController extends Controller
{
    public function handle(Request $request, MidtransService $midtrans): JsonResponse
    {
        $payload = $request->all();
        $orderId = (string) ($payload['order_id'] ?? '');
        $statusCode = (string) ($payload['status_code'] ?? '');
        $grossAmount = (string) ($payload['gross_amount'] ?? '');
        $signatureKey = (string) ($payload['signature_key'] ?? '');
        $transactionStatus = (string) ($payload['transaction_status'] ?? '');
        $fraudStatus = (string) ($payload['fraud_status'] ?? '');
        $paymentType = (string) ($payload['payment_type'] ?? null);

        if (! $midtrans->verifySignature($orderId, $statusCode, $grossAmount, $signatureKey)) {
            return response()->json(['message' => 'Invalid signature'], 403);
        }

        $payment = Payment::where('order_id', $orderId)->first();

        if (! $payment) {
            return response()->json(['message' => 'Order not found'], 404);
        }

        $isSuccess = false;

        if ($transactionStatus === 'capture') {
            if ($fraudStatus === 'accept') {
                $isSuccess = true;
            }
        } elseif ($transactionStatus === 'settlement') {
            $isSuccess = true;
        }

        DB::transaction(function () use ($payment, $transactionStatus, $paymentType, $payload, $isSuccess) {
            $payment = Payment::query()->lockForUpdate()->findOrFail($payment->id);
            $wasSettled = $payment->settled_at !== null;

            $payment->update([
                'status' => $transactionStatus,
                'payment_type' => $paymentType,
                'raw_response' => $payload,
                'settled_at' => $isSuccess && ! $wasSettled ? now() : $payment->settled_at,
            ]);

            if ($isSuccess && ! $wasSettled) {
                if (in_array($payment->type, ['account_subscription', 'subscription'], true)) {
                    $workspace = $payment->workspace_id
                        ? Workspace::query()->find($payment->workspace_id)
                        : null;
                    $userId = $workspace->owner_id ?? $payment->user_id;
                    $user = $userId
                        ? User::query()->lockForUpdate()->find($userId)
                        : null;

                    if ($user) {
                        $expiresAt = $user->account_tier_expires_at?->isFuture()
                            ? $user->account_tier_expires_at->addMonth()
                            : now()->addMonth();

                        $user->account_tier = 'pro';
                        $user->max_workspaces = User::PRO_WORKSPACE_LIMIT;
                        $user->account_tier_expires_at = $expiresAt;
                        $user->save();

                        Workspace::query()
                            ->where('owner_id', $user->id)
                            ->update([
                                'tier' => 'pro',
                                'tier_expires_at' => $expiresAt,
                            ]);
                    }
                } elseif ($payment->type === 'invoice' && $payment->invoice_id) {
                    $invoice = Invoice::find($payment->invoice_id);
                    if ($invoice) {
                        $invoice->update([
                            'status' => 'paid',
                        ]);
                    }
                }
            } elseif (in_array($transactionStatus, ['cancel', 'deny', 'expire'], true)) {
                if ($payment->type === 'invoice' && $payment->invoice_id) {
                    $invoice = Invoice::find($payment->invoice_id);
                    if ($invoice && $invoice->status !== 'paid') {
                        $invoice->update([
                            'status' => $transactionStatus === 'expire' ? 'overdue' : 'cancelled',
                        ]);
                    }
                }
            }
        });

        return response()->json(['message' => 'OK']);
    }
}

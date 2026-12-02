<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Models\Workspace;
use App\Services\MidtransService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Midtrans\Snap;

class AccountBillingController extends Controller
{
    private const PRO_MONTHLY_PRICE = 490_000;

    public function show(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('settings/Billing', [
            'plan' => [
                'tier' => $user->activeAccountTier(),
                'expires_at' => $user->account_tier_expires_at?->toIso8601String(),
                'owned_workspaces' => Workspace::query()->where('owner_id', $user->id)->count(),
                'workspace_limit' => $user->workspaceLimit(),
                'monthly_price' => self::PRO_MONTHLY_PRICE,
            ],
            'recentPayments' => Payment::query()
                ->where('user_id', $user->id)
                ->whereIn('type', ['account_subscription', 'subscription'])
                ->latest('id')
                ->limit(10)
                ->get(['id', 'amount', 'status', 'settled_at', 'created_at']),
        ]);
    }

    public function checkout(Request $request, MidtransService $midtrans): JsonResponse
    {
        $user = $request->user();
        $amount = self::PRO_MONTHLY_PRICE;
        $orderId = 'ACC-SUB-'.Str::uuid();

        $params = [
            'transaction_details' => [
                'order_id' => $orderId,
                'gross_amount' => $amount,
            ],
            'customer_details' => [
                'first_name' => $user->name,
                'email' => $user->email,
            ],
            'item_details' => [
                [
                    'id' => 'ACCOUNT-PRO-MONTHLY',
                    'price' => $amount,
                    'quantity' => 1,
                    'name' => 'Syncdesk Pro Account (1 Month)',
                ],
            ],
        ];

        try {
            $snapToken = Snap::getSnapToken($params);

            Payment::create([
                'user_id' => $user->id,
                'type' => 'account_subscription',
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
        } catch (\Exception $exception) {
            report($exception);

            return response()->json([
                'message' => 'Failed to start Pro checkout. Please try again.',
            ], 500);
        }
    }
}

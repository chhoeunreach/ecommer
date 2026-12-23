<?php

namespace App\Http\Middleware;

use App\Models\CombinedOrder;
use App\Models\CustomerPackage;
use App\Models\Order;
use App\Models\SellerPackage;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Mobile/API payment endpoints receive "amount" from the client. For anything
 * whose price is known on the server, replace it with the database value so a
 * tampered app cannot pay less than the real price.
 * Wallet top-ups keep the client amount (the customer chooses it).
 */
class EnforceServerPaymentAmount
{
    public function handle(Request $request, Closure $next)
    {
        $type = $request->input('payment_type');
        if (! is_string($type) || $type === 'wallet_payment') {
            return $next($request);
        }

        $amount = match ($type) {
            'cart_payment' => CombinedOrder::find($request->input('combined_order_id'))?->grand_total,
            'order_re_payment' => Order::find($request->input('order_id'))?->grand_total,
            'customer_package_payment' => CustomerPackage::find($request->input('package_id'))?->amount,
            'seller_package_payment' => SellerPackage::find($request->input('package_id'))?->amount,
            default => false,
        };

        if ($amount === false) {
            return $next($request);
        }
        if ($amount === null) {
            return response()->json(['result' => false, 'message' => 'Invalid payment reference.'], 422);
        }

        $sent = $request->input('amount');
        if ($sent !== null && abs((float) $sent - (float) $amount) > 0.01) {
            Log::channel('security')->warning('Payment amount mismatch corrected', [
                'path' => $request->path(), 'payment_type' => $type,
                'sent' => (string) $sent, 'expected' => (string) $amount, 'ip' => $request->ip(),
            ]);
        }

        $request->merge(['amount' => (float) $amount]);
        $request->query->set('amount', (float) $amount);

        return $next($request);
    }
}

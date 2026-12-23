<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\EnforceServerPaymentAmount;
use App\Models\CombinedOrder;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PaymentTamperingTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['security.enabled' => false, 'app.system_key' => 'test-system-key']);
        config(['logging.channels.security' => ['driver' => 'single', 'path' => storage_path('logs/security-test.log')]]);
    }

    private function customer(): User
    {
        $u = new User();
        $u->forceFill(['name' => 'Pay test', 'email' => uniqid('pay_') . '@test.local', 'password' => Hash::make('x'),
            'user_type' => 'customer', 'email_verified_at' => now(), 'balance' => 0])->save();

        return $u;
    }

    private function order(User $u, float $total): array
    {
        $combined = new CombinedOrder();
        $combined->forceFill(['user_id' => $u->id, 'shipping_address' => '{}', 'grand_total' => $total])->save();
        $order = new Order();
        $order->forceFill(['combined_order_id' => $combined->id, 'user_id' => $u->id, 'seller_id' => 1,
            'shipping_address' => '{}', 'payment_status' => 'unpaid', 'delivery_status' => 'pending',
            'grand_total' => $total, 'code' => 'PAY-' . uniqid(), 'date' => time()])->save();

        return [$combined, $order];
    }

    private function runMiddleware(array $params): Request
    {
        $request = Request::create('/api/v2/paypal/payment/url', 'GET', $params);
        $seen = null;
        (new EnforceServerPaymentAmount())->handle($request, function ($r) use (&$seen) { $seen = $r; return response('ok'); });

        return $seen;
    }

    public function test_cart_payment_amount_comes_from_the_database(): void
    {
        [$combined] = $this->order($this->customer(), 909.00);
        $r = $this->runMiddleware(['payment_type' => 'cart_payment', 'combined_order_id' => $combined->id, 'amount' => '1']);
        $this->assertSame(909.0, $r->input('amount'));
        $this->assertSame(909.0, $r->query('amount'));
    }

    public function test_order_re_payment_amount_comes_from_the_database(): void
    {
        [, $order] = $this->order($this->customer(), 250.50);
        $r = $this->runMiddleware(['payment_type' => 'order_re_payment', 'order_id' => $order->id, 'amount' => '0.01']);
        $this->assertSame(250.5, $r->input('amount'));
    }

    public function test_wallet_top_up_keeps_the_chosen_amount(): void
    {
        $r = $this->runMiddleware(['payment_type' => 'wallet_payment', 'amount' => '50']);
        $this->assertSame('50', $r->input('amount'));
    }

    public function test_unknown_order_is_rejected(): void
    {
        $request = Request::create('/x', 'GET', ['payment_type' => 'cart_payment', 'combined_order_id' => 999999999, 'amount' => '1']);
        $response = (new EnforceServerPaymentAmount())->handle($request, fn () => response('should not run'));
        $this->assertSame(422, $response->getStatusCode());
    }

    public function test_online_pay_success_no_longer_marks_orders_paid_or_credits_wallets(): void
    {
        $u = $this->customer();
        [$combined, $order] = $this->order($u, 909.00);
        $headers = ['System-Key' => 'test-system-key'];

        $this->withHeaders($headers)->get('/api/v2/online-pay/success?payment_type=cart_payment&order_id=' . $combined->id);
        $this->withHeaders($headers)->get('/api/v2/online-pay/success?payment_type=wallet_payment&user_id=' . $u->id . '&amount=100000');

        $this->assertSame('unpaid', $order->fresh()->payment_status);
        $this->assertEquals(0, (float) $u->fresh()->balance);
    }

    public function test_online_pay_init_rejects_class_injection(): void
    {
        $u = $this->customer();
        $this->actingAs($u, 'sanctum')->withHeaders(['System-Key' => 'test-system-key'])
            ->getJson('/api/v2/online-pay/init?payment_option=..\\..\\Foo')
            ->assertNotFound();
    }
}

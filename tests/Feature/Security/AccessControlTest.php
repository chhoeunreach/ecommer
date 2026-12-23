<?php

namespace Tests\Feature\Security;

use App\Models\Order;
use App\Models\Upload;
use App\Models\User;
use App\Services\Security\TwoFactor;
use App\Support\Security\SafeHtml;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AccessControlTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['security.enabled' => false]);
    }

    private function makeUser(string $type): User
    {
        $user = new User();
        $user->forceFill([
            'name' => 'AC ' . $type,
            'email' => uniqid('ac_') . '@test.local',
            'password' => Hash::make('Secret-12345'),
            'user_type' => $type,
            'email_verified_at' => now(),
        ])->save();

        return $user;
    }

    private function makeOrder(User $owner): Order
    {
        $order = new Order();
        $order->forceFill([
            'user_id' => $owner->id,
            'seller_id' => User::where('user_type', 'admin')->value('id') ?? 1,
            'shipping_address' => json_encode(['name' => 'Victim', 'phone' => '012345678', 'address' => 'Secret street']),
            'payment_type' => 'cash_on_delivery',
            'payment_status' => 'unpaid',
            'delivery_status' => 'pending',
            'grand_total' => 100,
            'code' => 'TEST-' . uniqid(),
            'date' => time(),
        ])->save();

        return $order;
    }

    public function test_customer_cannot_open_another_customers_invoice(): void
    {
        $victim = $this->makeUser('customer');
        $attacker = $this->makeUser('customer');
        $order = $this->makeOrder($victim);

        $this->actingAs($attacker)->get('/invoice/' . $order->id)->assertNotFound();
        $this->actingAs($attacker)->get('/invoice-print/' . $order->id)->assertNotFound();
        $this->actingAs($attacker)->get('/purchase_history/details/' . encrypt($order->id))->assertNotFound();
    }

    public function test_owner_can_still_open_their_invoice(): void
    {
        $victim = $this->makeUser('customer');
        $order = $this->makeOrder($victim);

        $status = $this->actingAs($victim)->get('/invoice-print/' . $order->id)->status();
        $this->assertNotContains($status, [403, 404]);
    }

    public function test_api_invoice_is_owner_only(): void
    {
        $victim = $this->makeUser('customer');
        $attacker = $this->makeUser('customer');
        $order = $this->makeOrder($victim);

        $response = $this->actingAs($attacker, 'sanctum')->getJson("/api/v2/invoice/download/{$order->id}");
        // The API reports "not found" as {"result": false}; what matters is that no PDF is returned.
        $this->assertStringNotContainsString('application/pdf', (string) $response->headers->get('Content-Type'));
        $response->assertJson(['result' => false]);
    }

    public function test_demo_code_is_gone(): void
    {
        $admin = $this->makeUser('admin');
        $this->withSession([TwoFactor::SESSION_KEY => $admin->id])->actingAs($admin);

        $this->post('/admin/import-data')->assertNotFound();
        $this->get('/admin/system/import-demo-data')->assertNotFound();
        $this->get('/demo/cron_1')->assertNotFound();
        $this->get('/convert_assets')->assertNotFound();
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('handleDemoLogin'));
    }

    public function test_xml_upload_is_rejected(): void
    {
        $customer = $this->makeUser('customer');
        $before = Upload::count();
        $file = UploadedFile::fake()->createWithContent('x.xml',
            '<html xmlns="http://www.w3.org/1999/xhtml"><script>alert(1)</script></html>');

        $this->actingAs($customer)->post('/aiz-uploader/upload', ['aiz_file' => $file]);
        $this->assertSame($before, Upload::count());
    }

    public function test_ticket_html_is_sanitized(): void
    {
        $dirty = '<p>Hi <b>there</b></p><script>alert(1)</script><img src=x onerror=alert(2)><a href="javascript:alert(3)">x</a>';
        $clean = SafeHtml::clean($dirty);

        $this->assertStringContainsString('<b>there</b>', $clean);
        $this->assertStringNotContainsString('<script', $clean);
        $this->assertStringNotContainsString('onerror', $clean);
        $this->assertStringNotContainsString('javascript:', $clean);
    }

    public function test_sitemap_admin_file_actions_reject_other_files(): void
    {
        $admin = $this->makeUser('admin');
        $this->withSession([TwoFactor::SESSION_KEY => $admin->id])->actingAs($admin)
            ->post(route('delete_sitemap'), ['file_name' => '../.env'])->assertNotFound();
    }
}

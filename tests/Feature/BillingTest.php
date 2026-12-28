<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

class BillingTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->owner = User::factory()->create();
        $this->freezeSecond();
        config(['billing' => ['mode' => 'test', 'key' => 'rzp_test_example', 'secret' => 'testing', 'webhook' => 'test-secret', 'amount' => 29900]]);
        Http::preventStrayRequests();
        Http::fake(['https://api.razorpay.com/v1/payment_links' => Http::sequence()
            ->push(['id' => 'plink_one', 'short_url' => 'https://rzp.io/i/one'])
            ->push(['id' => 'plink_two', 'short_url' => 'https://rzp.io/i/two'])]);
    }

    private function checkout(): array
    {
        $this->actingAs($this->owner->fresh())->post('/account/checkout', ['amount' => 1])->assertRedirect();
        $order = DB::table('purchases')->latest('id')->first();

        return ['event' => 'payment_link.paid', 'payload' => [
            'payment_link' => ['entity' => ['reference_id' => $order->reference, 'id' => $order->link_id, 'status' => 'paid', 'amount' => 29900, 'amount_paid' => 29900, 'currency' => 'INR']],
            'payment' => ['entity' => ['id' => 'pay_'.$order->id, 'status' => 'captured', 'amount' => 29900, 'currency' => 'INR']],
        ]];
    }

    private function webhook(array $event, string $key = 'test-secret')
    {
        $body = json_encode($event);

        return $this->call('POST', '/billing/razorpay', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_RAZORPAY_SIGNATURE' => hash_hmac('sha256', $body, $key)], $body);
    }

    public function test_home_and_checkout_guardrails(): void
    {
        $this->get('/')->assertInertia(fn (Page $p) => $p->where('price', 29900));
        config(['billing.mode' => 'off']);
        $this->actingAs($this->owner)->post('/account/checkout')->assertForbidden();
        config(['billing.mode' => 'test', 'billing.key' => 'rzp_live_invalid']);
        $this->post('/account/checkout')->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_checkout_uses_server_amount_and_rejects_forgery_and_mismatches(): void
    {
        $event = $this->checkout();
        $this->checkout();
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request['amount'] === 29900 && $request['currency'] === 'INR');
        $this->webhook($event, 'bad')->assertForbidden();
        $event['payload']['payment']['entity']['amount'] = 1;
        $this->webhook($event)->assertStatus(422);
        $this->assertSame('starter', $this->owner->fresh()->plan);
        $this->assertDatabaseCount('account_alerts', 0);
    }

    public function test_payment_is_idempotent_and_renewal_extends_existing_period(): void
    {
        $event = $this->checkout();
        $this->webhook($event)->assertNoContent();
        $this->webhook($event)->assertNoContent();
        $this->assertDatabaseCount('account_alerts', 1);
        $this->assertTrue($this->owner->fresh()->plan_until->eq(now()->addDays(30)));
        $this->travel(4)->days();
        $this->webhook($this->checkout())->assertNoContent();
        $this->assertTrue($this->owner->fresh()->plan_until->eq(now()->addDays(56)));
        $id = DB::table('purchases')->first()->id;
        $this->get('/account/invoices/'.$id)->assertDownload('test-invoice-'.$id.'.pdf');
        $this->actingAs(User::factory()->create())->get('/account/invoices/'.$id)->assertNotFound();
    }

    public function test_reminders_expiration_and_settings(): void
    {
        $this->owner->trees()->create(['name' => 'Original']);
        $this->webhook($this->checkout())->assertNoContent();
        $this->travel(25)->days();
        $this->actingAs($this->owner->fresh())->get('/account')->assertOk();
        $this->get('/account')->assertOk();
        $this->assertDatabaseCount('account_alerts', 2);
        $this->post('/account/read');
        $this->assertSame(0, DB::table('account_alerts')->whereNull('read_at')->count());
        $this->travel(6)->days();
        $this->get('/trees')->assertInertia(fn (Page $p) => $p->where('usage.plan', 'starter')->has('trees', 1));
        $this->post('/account', ['name' => 'Updated', 'reminders' => false, 'is_admin' => true, 'plan' => 'family'])->assertSessionHasNoErrors();
        $owner = $this->owner->fresh();
        $this->assertFalse($owner->reminders);
        $this->assertFalse($owner->is_admin);
        $this->assertSame('starter', $owner->plan);
        $this->assertDatabaseCount('account_alerts',3);
    }
}

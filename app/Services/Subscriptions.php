<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class Subscriptions
{
    public static function enabled(): bool
    {
        return app()->environment('local', 'testing', 'staging') && config('billing.mode') === 'test'
        && str_starts_with((string) config('billing.key'), 'rzp_test_') && filled(config('billing.secret')) && filled(config('billing.webhook')) && config('billing.amount') >= 100;
    }

    public static function notify(User $user, string $message, ?string $dedup = null): void
    {
        DB::table('account_alerts')->insertOrIgnore(['user_id' => $user->id, 'message' => $message, 'dedup' => $dedup, 'created_at' => now()]);
    }

    public static function refresh(User $account): void
    {
        if (! $account->plan_until || $account->plan_until->gt(now()->addDays(7))) {
            return;
        }
        DB::transaction(function () use ($account) {
            $user = Usage::lock($account);
            if (! $user->plan_until || $user->plan !== 'family') {
                return;
            }
            if ($user->plan_until->lte(now())) {
                $user->plan = 'starter';
                $user->plan_until = null;
                $user->save();
                self::notify($user, 'Your Family period ended. Starter limits now apply. All existing records are retained.');
                Audit::record('Plan.expired', $user->id);
            } elseif ($user->reminders && $user->plan_until->lte(now()->addDays(7))) {
                self::notify($user, 'Family expires on '.$user->plan_until->toDateString().' UTC. Renew to keep the higher limits.', "renew-{$user->id}-{$user->plan_until->timestamp}");
            }
        });
        $account->refresh();
    }

    public static function checkout(User $account): string
    {
        abort_unless(self::enabled(), 403);

        return DB::transaction(function () use ($account) {
            $user = Usage::lock($account);
            if ($user->plan === 'family' && ! $user->plan_until) {
                throw ValidationException::withMessages(['payment' => 'Your plan is managed by an administrator.']);
            }
            $pending = DB::table('purchases')->where('user_id', $user->id)->whereNull('paid_at')->where('amount', config('billing.amount'))->where('expires_at', '>', now())->latest('id')->first();
            if ($pending) {
                return $pending->checkout_url;
            }
            $reference = (string) Str::uuid();
            $expires = now()->addMinutes(30);
            try {
                $response = Http::withBasicAuth(config('billing.key'), config('billing.secret'))->timeout(12)->withoutRedirecting()->post('https://api.razorpay.com/v1/payment_links', [
                    'reference_id' => $reference, 'amount' => config('billing.amount'), 'currency' => 'INR', 'accept_partial' => false,
                    'description' => 'Legacy Leaves Family · 30 days', 'expire_by' => $expires->timestamp,
                ]);
            } catch (ConnectionException) {
                throw ValidationException::withMessages(['payment' => 'Checkout is unavailable. Please retry later.']);
            }
            $url = $response->json('short_url');
            if (! $response->successful() || ! $response->json('id') || ! is_string($url) || ! str_starts_with($url, 'https://rzp.io/')) {
                throw ValidationException::withMessages(['payment' => 'Unable to create the test payment link.']);
            }
            DB::table('purchases')->insert(['user_id' => $user->id, 'reference' => $reference, 'link_id' => $response->json('id'), 'checkout_url' => $url, 'amount' => config('billing.amount'), 'expires_at' => $expires, 'created_at' => now(), 'updated_at' => now()]);

            return $url;
        });
    }

    public static function settle(array $link, array $payment): void
    {
        DB::transaction(function () use ($link, $payment) {
            $ref = $link['reference_id'] ?? null;
            abort_unless(is_string($ref) && Str::isUuid($ref), 422);
            $order = DB::table('purchases')->where('reference', $ref)->first();
            abort_unless($order, 404);
            $user = User::lockForUpdate()->findOrFail($order->user_id);
            $order = DB::table('purchases')->where('id', $order->id)->lockForUpdate()->first();
            abort_unless(($link['id'] ?? null) === $order->link_id && ($link['status'] ?? null) === 'paid'
            && ($payment['status'] ?? null) === 'captured' && is_string($payment['id'] ?? null) && filled($payment['id'])
            && ($link['currency'] ?? null) === 'INR' && ($payment['currency'] ?? null) === 'INR'
            && ($link['amount_paid'] ?? null) === (int) $order->amount && ($link['amount'] ?? null) === (int) $order->amount
            && ($payment['amount'] ?? null) === (int) $order->amount, 422);
            if ($order->paid_at) {
                return;
            }
            $until = ($user->plan_until?->isFuture() ? $user->plan_until : now())->addDays(30);
            DB::table('purchases')->where('id', $order->id)->update(['paid_at' => now(), 'updated_at' => now(), 'payment_id' => $payment['id'], 'customer' => $user->name, 'valid_until' => $until]);
            if ($user->plan !== 'family' || $user->plan_until) {
                $user->plan = 'family';
                $user->plan_until = $until;
                $user->save();
            }
            self::notify($user, 'Test payment confirmed. Your PDF invoice is available in Account.');
            Audit::record('Billing.testPayment',$order->id);
        });
    }
}

<?php

namespace App\Http\Controllers;

use App\Services\Audit;
use App\Services\Subscriptions;
use App\Services\Usage;
use Dompdf\Dompdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class BillingController extends Controller
{
    public function home(Request $request)
    {
        if ($request->user()) {
            return redirect('/trees');
        }

        return Inertia::render('Home', ['plans' => config('plans'), 'price' => Subscriptions::enabled() ? config('billing.amount') : null]);
    }

    public function account(Request $request)
    {
        $user = $request->user();

        return Inertia::render('Account', [
            'profile' => $user->only(['name', 'email', 'reminders']),
            'until' => $user->plan_until?->toDateTimeString(),
            'usage' => Usage::summary($user),
            'price' => Subscriptions::enabled() ? config('billing.amount') : null,
            'alerts' => DB::table('account_alerts')->where('user_id', $user->id)->latest('id')->limit(30)->get(),
            'invoices' => DB::table('purchases')->select('id', 'amount', 'paid_at', 'valid_until')->where('user_id', $user->id)->whereNotNull('paid_at')->latest('paid_at')->simplePaginate(12),
        ]);
    }

    public function settings(Request $request)
    {
        $data = $request->validate(['name' => 'required|string|max:100', 'reminders' => 'required|boolean']);
        $user = $request->user();
        $user->name = $data['name'];
        $user->reminders = $data['reminders'];
        $user->save();
        Audit::record('Account.settings', $user->id);

        return back()->with('notice', 'Settings saved.');
    }

    public function read(Request $request)
    {
        DB::table('account_alerts')->where('user_id', $request->user()->id)->whereNull('read_at')->update(['read_at' => now()]);

        return back();
    }

    public function checkout(Request $request)
    {
        return Inertia::location(Subscriptions::checkout($request->user()));
    }

    public function webhook(Request $request)
    {
        abort_unless(Subscriptions::enabled(), 403);
        $signature = hash_hmac('sha256', $request->getContent(), config('billing.webhook'));
        abort_unless(hash_equals($signature, (string) $request->header('X-Razorpay-Signature')), 403);
        $event = json_decode($request->getContent(), true);
        abort_unless(is_array($event), 400);
        if (($event['event'] ?? null) === 'payment_link.paid') {
            $link = data_get($event, 'payload.payment_link.entity');
            $payment = data_get($event, 'payload.payment.entity');
            abort_unless(is_array($link) && is_array($payment), 422);
            Subscriptions::settle($link, $payment);
        }

        return response()->noContent();
    }

    public function invoice(Request $request, int $id)
    {
        $order = DB::table('purchases')->where('user_id', $request->user()->id)->whereNotNull('paid_at')->find($id);
        abort_unless($order, 404);
        $pdf = new Dompdf;
        $pdf->loadHtml(view('invoice', compact('order'))->render(), 'UTF-8');
        $pdf->render();

        return response($pdf->output(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="test-invoice-'.$id.'.pdf"', 'Cache-Control' => 'private, no-store']);
    }
}

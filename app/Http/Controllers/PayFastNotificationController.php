<?php

namespace App\Http\Controllers;

use App\Billing\PayFast;
use App\Billing\Subscriptions;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * PayFast's notifications (ITN) about subscriptions (ADR-33). Outside sign-in and CSRF; trusted only after
 * PayFast::refusalReason's checks. Answers 200 once handled or refused, so PayFast doesn't resend; an error answers
 * 500 and PayFast tries again. Logs never include card details or credentials.
 */
class PayFastNotificationController extends Controller
{
    public function __invoke(Request $request, PayFast $payFast, Subscriptions $subscriptions): Response
    {
        $data = $request->request->all();
        $subscription = $subscriptions->forNotification($data);
        $context = ['m_payment_id' => (string) ($data['m_payment_id'] ?? ''), 'pf_payment_id' => (string) ($data['pf_payment_id'] ?? ''), 'payment_status' => (string) ($data['payment_status'] ?? '')];

        if ($subscription === null) {
            Log::warning('billing.itn_unknown_subscription', $context);

            return response('', 200);
        }

        $expected = strtoupper((string) ($data['payment_status'] ?? '')) === 'COMPLETE' ? $subscription->amount_cents : null;
        $refusal = $payFast->refusalReason($request, $expected);

        if ($refusal !== null) {
            Log::warning('billing.itn_refused', [...$context, 'reason' => $refusal, 'ip' => $request->ip()]);

            return response('', 200);
        }

        Log::info('billing.itn', [...$context, 'outcome' => $subscriptions->applyNotification($subscription, $data)]);

        return response('', 200);
    }
}

<?php

namespace App\Billing;

use App\Models\Subscription;
use App\Models\User;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * PayFast subscriptions (ADR-33, KN-21): the signed checkout form, checks on PayFast's notifications (ITN), and the
 * subscriptions API. Our own small client instead of PayFast's SDK, using Laravel's HTTP client. Credentials come
 * from config/services.php (.env only) and are never logged.
 */
class PayFast
{
    /**
     * The hosts PayFast sends notifications from (PayFast's PHP SDK, lib/PaymentIntegrations/Notification.php).
     *
     * @var list<string>
     */
    public const NOTIFY_HOSTS = ['www.payfast.co.za', 'sandbox.payfast.co.za', 'w1w.payfast.co.za', 'w2w.payfast.co.za'];

    public const API_URL = 'https://api.payfast.co.za';

    public function isConfigured(): bool
    {
        return filled($this->config('merchant_id')) && filled($this->config('merchant_key')) && filled($this->config('passphrase'));
    }

    public function isSandbox(): bool
    {
        return (bool) $this->config('sandbox');
    }

    public function processUrl(): string
    {
        return $this->baseUrl().'/eng/process';
    }

    /**
     * The checkout form's fields, signed. PayFast signs them in the order sent, so the order here matters.
     * m_payment_id is our subscription's ID; PayFast sends it back with every notification.
     *
     * @return array<string, string>
     */
    public function checkoutFields(Subscription $subscription, User $buyer, string $itemName, string $returnUrl, string $cancelUrl, string $notifyUrl): array
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('PayFast is not configured.');
        }

        [$firstName, $lastName] = array_pad(explode(' ', trim($buyer->name), 2), 2, '');
        $amount = self::amount($subscription->amount_cents);

        $fields = [
            'merchant_id' => (string) $this->config('merchant_id'),
            'merchant_key' => (string) $this->config('merchant_key'),
            'return_url' => $returnUrl,
            'cancel_url' => $cancelUrl,
            'notify_url' => $notifyUrl,
            'name_first' => $firstName,
            'name_last' => $lastName,
            'email_address' => $buyer->email,
            'm_payment_id' => (string) $subscription->getKey(),
            'amount' => $amount,
            'item_name' => mb_substr($itemName, 0, 100),
            'subscription_type' => '1',
            'billing_date' => now()->toDateString(),
            'recurring_amount' => $amount,
            'frequency' => (string) $subscription->billing_period->payFastFrequency(),
            'cycles' => '0',
        ];

        $fields['signature'] = self::signature($fields, (string) $this->config('passphrase'));

        return $fields;
    }

    /**
     * MD5 of the non-empty fields as key=urlencoded value pairs in the order given, with the passphrase last.
     *
     * @param  array<string, string>  $fields
     */
    public static function signature(array $fields, ?string $passphrase): string
    {
        $pairs = [];

        foreach ($fields as $key => $value) {
            if ($key !== 'signature' && trim((string) $value) !== '') {
                $pairs[] = $key.'='.urlencode(trim((string) $value));
            }
        }

        if (filled($passphrase)) {
            $pairs[] = 'passphrase='.urlencode(trim((string) $passphrase));
        }

        return md5(implode('&', $pairs));
    }

    /**
     * Check a notification (ITN). Returns why it was refused, or null when it passed: the signature (over the fields
     * as posted, up to the signature), the sender's address (one of PayFast's hosts), the amount (when given, within
     * one cent), and PayFast's own confirmation that it sent it.
     */
    public function refusalReason(Request $request, ?int $expectedCents): ?string
    {
        $posted = $request->request->all();
        $pairs = [];

        foreach ($posted as $key => $value) {
            if ($key === 'signature') {
                break;
            }
            $pairs[] = $key.'='.urlencode(is_string($value) ? $value : '');
        }

        $paramString = implode('&', $pairs);
        $signed = filled($this->config('passphrase')) ? $paramString.'&passphrase='.urlencode(trim((string) $this->config('passphrase'))) : $paramString;

        if (! hash_equals(md5($signed), (string) ($posted['signature'] ?? ''))) {
            return 'signature';
        }

        if ($this->config('verify_source') && ! in_array($request->ip(), $this->notifyAddresses(), true)) {
            return 'source';
        }

        if ($expectedCents !== null && abs(self::cents((string) ($posted['amount_gross'] ?? '0')) - $expectedCents) > 1) {
            return 'amount';
        }

        $confirmation = Http::timeout(10)->withBody($paramString, 'application/x-www-form-urlencoded')->post($this->baseUrl().'/eng/query/validate');

        return trim($confirmation->body()) === 'VALID' ? null : 'confirmation';
    }

    /**
     * Change the amount PayFast charges from the next payment (Team members, ADR-33). The API takes cents
     * (unconfirmed, KN-21).
     */
    public function updateAmount(string $token, int $cents): void
    {
        $this->api('patch', "subscriptions/{$token}/update", ['amount' => $cents])->throw();
    }

    /**
     * Stop PayFast charging the subscription.
     */
    public function cancel(string $token): void
    {
        $this->api('put', "subscriptions/{$token}/cancel")->throw();
    }

    /**
     * Cents from a PayFast amount such as "149.00".
     */
    public static function cents(string $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }

    /**
     * A PayFast amount such as "149.00" from cents.
     */
    public static function amount(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }

    /**
     * A signed call to the subscriptions API. The signature covers the headers, the body and the passphrase, sorted
     * by key; the sandbox's testing=true is not signed.
     *
     * @param  array<string, mixed>  $body
     */
    private function api(string $method, string $path, array $body = []): Response
    {
        $headers = [
            'merchant-id' => (string) $this->config('merchant_id'),
            'version' => 'v1',
            'timestamp' => now()->format('Y-m-d\TH:i:sO'),
        ];

        $signed = [...$headers, ...$body, 'passphrase' => (string) $this->config('passphrase')];
        ksort($signed);
        $headers['signature'] = md5(implode('&', array_map(fn (string $key): string => $key.'='.urlencode((string) $signed[$key]), array_keys($signed))));

        $url = self::API_URL.'/'.$path.($this->isSandbox() ? '?testing=true' : '');

        return Http::withHeaders($headers)->acceptJson()->timeout(15)->send(strtoupper($method), $url, $body === [] ? [] : ['json' => $body]);
    }

    /**
     * @return list<string>
     */
    private function notifyAddresses(): array
    {
        return once(fn (): array => collect(self::NOTIFY_HOSTS)
            ->flatMap(fn (string $host): array => gethostbynamel($host) ?: [])
            ->unique()
            ->values()
            ->all());
    }

    private function baseUrl(): string
    {
        return $this->isSandbox() ? 'https://sandbox.payfast.co.za' : 'https://www.payfast.co.za';
    }

    private function config(string $key): mixed
    {
        return config("services.payfast.{$key}");
    }
}

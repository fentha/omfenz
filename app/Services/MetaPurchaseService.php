<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class MetaPurchaseService
{
    public function checkoutContext(Request $request): array
    {
        if (!config('services.meta.capi_token') || !$request->userAgent()) {
            return [];
        }

        $context = [
            'client_user_agent' => substr($request->userAgent(), 0, 512),
            'event_source_url' => url('/aktivitas-anak'),
        ];

        $ip = $request->ip();
        if (is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP)) {
            $context['client_ip_address'] = $ip;
        }

        // Pixel cookies are written by JavaScript and are not Laravel-encrypted cookies.
        $cookies = (string) $request->header('Cookie');
        foreach (['fbp', 'fbc'] as $name) {
            if (preg_match('/(?:^|;\s*)_' . $name . '=(fb\.\d+\.\d+\.[A-Za-z0-9_-]{1,256})(?:;|$)/', $cookies, $parts)) {
                $context[$name] = $parts[1];
            }
        }

        return $context;
    }

    public function send(Order $order): void
    {
        $token = config('services.meta.capi_token');
        $pixelId = (string) config('services.meta.pixel_id');
        $context = is_array($order->meta_context) ? $order->meta_context : [];
        $eventId = $order->goqris_ref_id ?: ('order-' . $order->id);
        $value = (int) ($order->qris_total ?: $order->amount);

        if (!$token || !ctype_digit($pixelId) || $order->status !== 'success' || $value <= 0) {
            return;
        }

        $sourceUrl = $context['event_source_url'] ?? url('/aktivitas-anak');
        unset($context['event_source_url']);

        // Meta requires client_ip_address to be sent together with client_user_agent.
        $ip = $context['client_ip_address'] ?? null;
        if (!is_string($ip) || !filter_var($ip, FILTER_VALIDATE_IP)) {
            unset($context['client_ip_address'], $context['client_user_agent']);
        }

        $email = strtolower(trim((string) $order->email));
        if ($email !== '') {
            $context['em'] = [hash('sha256', $email)];
        }

        $context['external_id'] = [hash('sha256', 'omfenz-order-' . $order->id)];

        $phone = preg_replace('/\D+/', '', (string) $order->phone);
        if ($phone !== '') {
            if (str_starts_with($phone, '0')) {
                $phone = '62' . substr($phone, 1);
            }
            if (strlen($phone) >= 8) {
                $context['ph'] = [hash('sha256', $phone)];
            }
        }

        $nameParts = preg_split('/\s+/', strtolower(trim((string) $order->name)), -1, PREG_SPLIT_NO_EMPTY);
        if (!empty($nameParts[0])) {
            $context['fn'] = [hash('sha256', $nameParts[0])];
            if (count($nameParts) > 1) {
                $context['ln'] = [hash('sha256', implode(' ', array_slice($nameParts, 1)))];
            }
        }

        $context['country'] = [hash('sha256', 'id')];

        $payload = ['data' => [[
            'event_name' => 'Purchase',
            'event_time' => ($order->paid_at ?? now())->timestamp,
            'event_id' => $eventId,
            'action_source' => 'website',
            'event_source_url' => $sourceUrl,
            'user_data' => $context,
            'custom_data' => [
                'currency' => 'IDR',
                'value' => $value,
                'content_type' => 'product',
                'content_name' => 'Paket 99.000++ Aktivitas Anak',
            ],
        ]]];

        if ($testCode = config('services.meta.test_event_code')) {
            $payload['test_event_code'] = $testCode;
        }

        try {
            $response = Http::withToken($token)
                ->acceptJson()
                ->connectTimeout(2)
                ->timeout(5)
                ->post("https://graph.facebook.com/v25.0/{$pixelId}/events", $payload);

            if (!$response->successful() || (int) $response->json('events_received') < 1) {
                Log::warning('Meta CAPI Purchase not accepted on omfenz', [
                    'order_id' => $order->id,
                    'http_status' => $response->status(),
                    'body' => $response->body(),
                ]);
            }
        } catch (ConnectionException $e) {
            Log::warning('Meta CAPI connection failed on omfenz', [
                'order_id' => $order->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}

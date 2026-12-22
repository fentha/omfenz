<?php

namespace App\Http\Controllers;

use App\Mail\AdminNewOrderMail;
use App\Mail\AdminOrderPaidMail;
use App\Mail\OrderSuccessMail;
use App\Models\Order;
use App\Services\MailketingService;
use App\Services\MetaPurchaseService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class GoqrisOrderController extends Controller
{
    public const PRODUCT_PRICE = 28000;

    public function create(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'phone' => 'required|string|max:25',
        ]);

        $config = config('goqris');
        if (empty($config['key']) || empty($config['secret']) || empty($config['project'])) {
            return response()->json([
                'message' => 'Konfigurasi GoQRIS belum lengkap di server. Silakan hubungi admin.',
            ], 503);
        }

        $baseAmount = (int) ($config['amount'] ?: self::PRODUCT_PRICE);
        $expiryMinutes = 30;
        if (!empty($config['expiry_minutes']) && (int) $config['expiry_minutes'] > 0) {
            $expiryMinutes = (int) $config['expiry_minutes'];
        }
        $email = strtolower(trim($validated['email']));

        // Reuse active pending QRIS order for the same email & base price so user doesn't create duplicate invoices.
        $existing = Order::where('email', $email)
            ->where('status', 'pending')
            ->whereNotNull('goqris_ref_id')
            ->whereNotNull('qris_string')
            ->whereBetween('amount', [$baseAmount, $baseAmount + 999])
            ->where('qris_expires_at', '>', now()->addSeconds(30))
            ->latest()
            ->first();

        if ($existing) {
            return response()->json($this->formatOrderResponse($existing));
        }

        // Generate 3-digit unique code (101-299) not currently used by any active pending order.
        $usedAmounts = Order::where('status', 'pending')
            ->whereNotNull('goqris_ref_id')
            ->where('qris_expires_at', '>', now())
            ->whereBetween('qris_total', [$baseAmount + 1, $baseAmount + 999])
            ->pluck('qris_total')
            ->map(fn ($v) => (int) $v)
            ->all();

        $uniqueCode = null;
        for ($i = 0; $i < 50; $i++) {
            $candidate = random_int(101, 299);
            if (!in_array($baseAmount + $candidate, $usedAmounts, true)) {
                $uniqueCode = $candidate;
                break;
            }
        }
        $uniqueCode = $uniqueCode ?? random_int(300, 499);
        $amount = $baseAmount + $uniqueCode;

        $refId = (string) Str::uuid();
        $order = Order::create([
            'name' => trim($validated['name']),
            'email' => $email,
            'phone' => trim($validated['phone']),
            'amount' => $amount,
            'status' => 'pending',
            'goqris_ref_id' => $refId,
            'goqris_project' => $config['project'],
            'meta_context' => app(MetaPurchaseService::class)->checkoutContext($request),
            'payment_method' => 'GOQRIS QRIS',
        ]);

        $payload = [
            'apikey' => $config['key'],
            'nama_project' => $config['project'],
            'ref_id' => $refId,
            'amount' => $amount,
            'expired' => $expiryMinutes,
        ];

        try {
            $response = Http::acceptJson()->timeout(10)->post('https://api.goqris.web.id/order', $payload);
        } catch (ConnectionException $e) {
            Log::warning('GoQRIS connection failed on omfenz', ['ref_id' => $refId, 'error' => $e->getMessage()]);
            $order->update(['status' => 'failed']);

            return response()->json([
                'message' => 'Tidak dapat terhubung ke layanan QRIS saat ini. Silakan coba beberapa saat lagi.',
            ], 502);
        }

        $data = $response->json('data');
        $qr = data_get($data, 'payment_detail.qr_string');

        if ($response->successful()
            && data_get($data, 'ref_id') === $refId
            && (int) data_get($data, 'amount') === $amount
            && is_string(data_get($data, 'trx_id')) && data_get($data, 'trx_id') !== ''
            && is_int(data_get($data, 'total_amount')) && $data['total_amount'] > 0
            && is_string($qr) && $qr !== '' && strlen($qr) <= 1000
            && is_string(data_get($data, 'expires_at'))
            && data_get($data, 'payment_status') === 'pending') {
            $order->update([
                'goqris_trx_id' => $data['trx_id'],
                'qris_total' => (int) $data['total_amount'],
                'qris_string' => $qr,
                'qris_expires_at' => Carbon::parse($data['expires_at'])->setTimezone(config('app.timezone')),
            ]);

            try {
                MailketingService::sendMailable('fenthalari@gmail.com', new AdminNewOrderMail($order));
            } catch (\Throwable $e) {
                Log::warning('Gagal kirim email notifikasi admin omfenz: ' . $e->getMessage());
            }

            return response()->json($this->formatOrderResponse($order->fresh()));
        }

        Log::warning('GoQRIS order rejected on omfenz', [
            'ref_id' => $refId,
            'http_status' => $response->status(),
            'body' => $response->json(),
        ]);
        $order->update(['status' => 'failed']);

        return response()->json([
            'message' => 'Gagal membuat kode QRIS otomatis. Silakan coba lagi.',
        ], 502);
    }

    public function status(string $refId)
    {
        abort_unless(Str::isUuid($refId), 404);
        $order = Order::where('goqris_ref_id', $refId)->firstOrFail();

        $expired = $order->status === 'pending'
            && $order->qris_expires_at
            && $order->qris_expires_at->isPast();

        return response()->json([
            'ref_id' => $order->goqris_ref_id,
            'status' => $expired ? 'expired' : $order->status,
            'redirect_url' => $order->status === 'success'
                ? url('/payment/success?order_id=' . $order->id)
                : null,
            'product_url' => $order->status === 'success'
                ? 'https://drive.google.com/drive/folders/1w9EHs2jMM8jMypicDPVYL1tNHpfomMOZ'
                : null,
        ])->header('Cache-Control', 'no-store');
    }

    public function callback(Request $request)
    {
        $body = $request->getContent();
        abort_unless(strlen($body) <= 131072, 413);
        abort_unless($request->isJson(), 415);

        $secret = config('goqris.secret');
        abort_unless($secret && hash_equals(
            'sha256=' . hash_hmac('sha256', $body, $secret),
            (string) $request->header('X-GoQRIS-Signature')
        ), 401);

        $event = json_decode($body, true);
        $delivery = data_get($event, 'id');
        $refId = data_get($event, 'data.ref_id');

        abort_unless(
            data_get($event, 'event') === 'payment.paid'
            && $request->header('X-GoQRIS-Event') === 'payment.paid'
            && data_get($event, 'version') === '1'
            && is_string($delivery) && preg_match('/^[A-Za-z0-9_-]{1,191}$/D', $delivery)
            && $request->header('X-GoQRIS-Delivery') === $delivery
            && is_string($refId) && $refId !== ''
            && data_get($event, 'data.payment_status') === 'paid'
            && data_get($event, 'data.currency') === 'IDR',
            400
        );

        // Ignore callbacks belonging to other websites (e.g. calonasn.id) with 204 so GoQRIS stops retrying.
        $projectName = data_get($event, 'data.project_name');
        $ownProject = config('goqris.project');
        if ($ownProject && is_string($projectName) && $projectName !== '' && $projectName !== $ownProject) {
            return response()->noContent();
        }

        if (!Str::isUuid($refId)) {
            return response()->noContent();
        }

        $paidOrderId = DB::transaction(function () use ($event, $refId) {
            $order = Order::where('goqris_ref_id', $refId)->lockForUpdate()->first();
            if (!$order) {
                return null;
            }

            $data = $event['data'];
            if (($data['trx_id'] ?? null) !== $order->goqris_trx_id
                || ($data['project_name'] ?? null) !== $order->goqris_project
                || (int) ($data['amount'] ?? 0) !== (int) $order->amount
                || (int) ($data['total_amount'] ?? 0) !== (int) $order->qris_total) {
                Log::warning('GoQRIS callback payload mismatch on omfenz', ['ref_id' => $refId, 'data' => $data]);
                abort(422);
            }

            if ($order->status === 'pending') {
                $order->update([
                    'status' => 'success',
                    'payment_method' => 'GOQRIS QRIS',
                    'fee' => 0,
                    'net_amount' => (int) $data['total_amount'],
                    'paid_at' => now(),
                ]);

                return $order->id;
            }

            return false;
        });

        if (is_int($paidOrderId)) {
            $order = Order::find($paidOrderId);
            if ($order) {
                try {
                    MailketingService::sendMailable($order->email, new OrderSuccessMail($order));
                    Log::info('Email akses produk GoQRIS terkirim ke: ' . $order->email, ['order_id' => $order->id]);
                } catch (\Throwable $e) {
                    Log::error('Gagal kirim email akses produk GoQRIS: ' . $e->getMessage(), ['order_id' => $order->id]);
                }

                try {
                    MailketingService::sendMailable('fenthalari@gmail.com', new AdminOrderPaidMail($order));
                    Log::info('Email konfirmasi lunas admin terkirim untuk order: ' . $order->id);
                } catch (\Throwable $e) {
                    Log::warning('Gagal kirim email konfirmasi lunas admin: ' . $e->getMessage(), ['order_id' => $order->id]);
                }

                try {
                    app(MetaPurchaseService::class)->send($order);
                } catch (\Throwable $e) {
                    Log::warning('Gagal kirim Meta CAPI Purchase omfenz: ' . $e->getMessage(), ['order_id' => $order->id]);
                }
            }
        }

        return response()->noContent();
    }

    private function formatOrderResponse(Order $order): array
    {
        $remainingSeconds = $order->qris_expires_at
            ? max(0, (int) now()->diffInSeconds($order->qris_expires_at, false))
            : 0;

        return [
            'order_id' => $order->id,
            'ref_id' => $order->goqris_ref_id,
            'status' => $order->status,
            'amount' => (int) $order->amount,
            'total_amount' => (int) $order->qris_total,
            'qr_string' => $order->qris_string,
            'expires_at' => $order->qris_expires_at?->toIso8601String(),
            'remaining_seconds' => $remainingSeconds,
            'status_url' => route('aktivitas.qris.status', $order->goqris_ref_id),
            'success_url' => url('/payment/success?order_id=' . $order->id),
        ];
    }
}

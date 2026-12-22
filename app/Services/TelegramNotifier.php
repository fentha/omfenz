<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TelegramNotifier
{
    public static function send(string $text): bool
    {
        $token = trim((string) config('services.telegram.bot_token', ''));
        $chatId = trim((string) config('services.telegram.chat_id', ''));

        if ($token === '' || $chatId === '') {
            return false;
        }

        try {
            $response = Http::timeout(8)
                ->post("https://api.telegram.org/bot{$token}/sendMessage", [
                    'chat_id' => $chatId,
                    'text' => $text,
                    'parse_mode' => 'HTML',
                    'disable_web_page_preview' => true,
                ]);

            if (!$response->successful()) {
                Log::warning('Respons gagal dari Telegram omfenz', [
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);
                return false;
            }

            return true;
        } catch (\Throwable $e) {
            Log::warning('Gagal mengirim notifikasi Telegram omfenz', [
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }

    public static function notifyNewOrder(Order $order): bool
    {
        $total = number_format((int) ($order->qris_total ?: $order->amount), 0, ',', '.');
        $text = "⏳ <b>QRIS Dibuat — BELUM BAYAR (Omfenz)</b>\n"
            . "Status: Menunggu Pembayaran\n\n"
            . "Order ID: <b>#{$order->id}</b>\n"
            . "Nama: " . e($order->name) . "\n"
            . "Email: " . e($order->email) . "\n"
            . "WA: " . e($order->phone) . "\n"
            . "Nominal: <b>Rp {$total}</b>\n\n"
            . "<i>Akan ada pesan lunas terpisah jika pembeli sudah membayar.</i>";

        return self::send($text);
    }

    public static function notifyOrderPaid(Order $order): bool
    {
        $total = number_format((int) ($order->qris_total ?: $order->amount), 0, ',', '.');
        $paidAt = ($order->paid_at ?? now())->format('d M Y H:i');
        $text = "✅ <b>PEMBAYARAN LUNAS (Omfenz)</b>\n\n"
            . "Order ID: <b>#{$order->id}</b>\n"
            . "Nama: " . e($order->name) . "\n"
            . "Email: " . e($order->email) . "\n"
            . "WA: " . e($order->phone) . "\n"
            . "Total Bayar: <b>Rp {$total}</b>\n"
            . "Metode: " . e($order->payment_method ?: 'GOQRIS QRIS') . "\n"
            . "Waktu: {$paidAt} WIB\n\n"
            . "📩 Email akses Google Drive sudah dikirim otomatis ke pembeli.";

        return self::send($text);
    }

    public static function notifyError(\Throwable $e): bool
    {
        // Ignore common non-critical HTTP/user exceptions to avoid Telegram spam from bots.
        if (
            $e instanceof \Illuminate\Validation\ValidationException
            || $e instanceof \Illuminate\Auth\AuthenticationException
            || $e instanceof \Illuminate\Session\TokenMismatchException
            || $e instanceof \Symfony\Component\HttpKernel\Exception\NotFoundHttpException
            || $e instanceof \Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException
        ) {
            return false;
        }

        // Throttle identical errors (max 1 alert per 5 minutes per error location).
        $cacheKey = 'tg_err_' . md5(get_class($e) . '|' . $e->getFile() . '|' . $e->getLine());
        try {
            if (!\Illuminate\Support\Facades\Cache::add($cacheKey, true, now()->addMinutes(5))) {
                return false;
            }
        } catch (\Throwable) {
            // Continue sending if cache store is unavailable.
        }

        $url = 'CLI / Background';
        try {
            if (!app()->runningInConsole()) {
                $url = request()->fullUrl();
            }
        } catch (\Throwable) {
            // Ignore URL detection errors.
        }

        $file = str_replace(base_path() . DIRECTORY_SEPARATOR, '', $e->getFile());
        $message = \Illuminate\Support\Str::limit(trim($e->getMessage()) ?: '(tanpa pesan)', 400);
        $env = app()->environment();
        $time = now()->format('d M Y H:i:s');

        $text = "🚨 <b>ERROR WEBSITE (Omfenz)</b>\n\n"
            . "Env: <b>" . e($env) . "</b>\n"
            . "URL: " . e($url) . "\n"
            . "Tipe: <code>" . e(get_class($e)) . "</code>\n"
            . "Pesan: <code>" . e($message) . "</code>\n"
            . "Lokasi: <code>" . e($file . ':' . $e->getLine()) . "</code>\n"
            . "Waktu: {$time} WIB";

        return self::send($text);
    }
}

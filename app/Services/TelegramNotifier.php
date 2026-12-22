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
        $text = "🛒 <b>Order QRIS Baru (Omfenz)</b>\n"
            . "Status: Menunggu Pembayaran\n\n"
            . "Order ID: <b>#{$order->id}</b>\n"
            . "Nama: " . e($order->name) . "\n"
            . "Email: " . e($order->email) . "\n"
            . "WA: " . e($order->phone) . "\n"
            . "Nominal: <b>Rp {$total}</b>";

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
}

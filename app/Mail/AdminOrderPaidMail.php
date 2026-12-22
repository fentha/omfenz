<?php

namespace App\Mail;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AdminOrderPaidMail extends Mailable
{
    use Queueable, SerializesModels;

    public Order $order;

    public function __construct(Order $order)
    {
        $this->order = $order;
    }

    public function envelope(): Envelope
    {
        $total = number_format((int) ($this->order->qris_total ?: $this->order->amount), 0, ',', '.');

        return new Envelope(
            subject: "Pembayaran Lunas (Omfenz): {$this->order->name} - Rp {$total}",
        );
    }

    public function content(): Content
    {
        $total = number_format((int) ($this->order->qris_total ?: $this->order->amount), 0, ',', '.');
        $paidAt = ($this->order->paid_at ?? now())->format('d M Y H:i');

        $html = '
        <div style="font-family: Arial, sans-serif; color: #1e293b; max-width: 560px; margin: 0 auto; border: 1px solid #e2e8f0; border-radius: 12px; padding: 24px;">
            <h2 style="color: #16a34a; margin-top: 0;">Pembayaran Lunas Diterima!</h2>
            <p>Ada pembayaran QRIS otomatis yang baru saja <strong>LUNAS</strong> di <strong>Omfenz Digital</strong>:</p>
            <table style="width: 100%; border-collapse: collapse; margin: 16px 0; font-size: 14px;">
                <tr><td style="padding: 6px 0; color: #64748b;">Order ID</td><td style="padding: 6px 0; font-weight: bold;">#' . e($this->order->id) . '</td></tr>
                <tr><td style="padding: 6px 0; color: #64748b;">Nama Pembeli</td><td style="padding: 6px 0; font-weight: bold;">' . e($this->order->name) . '</td></tr>
                <tr><td style="padding: 6px 0; color: #64748b;">Email</td><td style="padding: 6px 0;">' . e($this->order->email) . '</td></tr>
                <tr><td style="padding: 6px 0; color: #64748b;">WhatsApp</td><td style="padding: 6px 0;">' . e($this->order->phone) . '</td></tr>
                <tr><td style="padding: 6px 0; color: #64748b;">Total Bayar</td><td style="padding: 6px 0; font-weight: bold; color: #c05621;">Rp ' . $total . '</td></tr>
                <tr><td style="padding: 6px 0; color: #64748b;">Metode</td><td style="padding: 6px 0;">' . e($this->order->payment_method ?: 'GOQRIS QRIS') . '</td></tr>
                <tr><td style="padding: 6px 0; color: #64748b;">Waktu Lunas</td><td style="padding: 6px 0;">' . e($paidAt) . ' WIB</td></tr>
            </table>
            <p style="font-size: 13px; color: #64748b; margin-bottom: 0;">Email akses Google Drive sudah dikirim otomatis ke pembeli.</p>
        </div>';

        return new Content(
            htmlString: $html,
        );
    }
}

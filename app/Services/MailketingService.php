<?php

namespace App\Services;

use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class MailketingService
{
    public static function sendMailable(string $recipient, Mailable $mailable): bool
    {
        $token = config('services.mailketing.api_token');
        if (empty($token)) {
            Mail::to($recipient)->send($mailable);
            return true;
        }

        $fromEmail = config('services.mailketing.from_email') ?: config('mail.from.address', 'info@omfenz.com');
        $fromName = config('services.mailketing.from_name') ?: config('mail.from.name', 'Omfenz Digital');
        $envelope = $mailable->envelope();
        $subject = (string) ($envelope->subject ?? 'Omfenz Digital');
        $html = $mailable->render();

        $response = Http::withHeaders([
            'Content-Type' => 'application/json',
            'X-Api-Token' => $token,
        ])->timeout(15)->post('https://api.mailketing.co.id/api/v2/send', [
            'from_name' => $fromName,
            'from_email' => $fromEmail,
            'subject' => $subject,
            'recipient' => $recipient,
            'content' => $html,
        ]);

        if ($response->successful()) {
            Log::info('Mailketing API v2 email sent', [
                'recipient' => $recipient,
                'subject' => $subject,
                'response' => $response->json(),
            ]);
            return true;
        }

        Log::error('Mailketing API v2 failed', [
            'recipient' => $recipient,
            'status' => $response->status(),
            'body' => $response->body(),
        ]);

        return false;
    }
}

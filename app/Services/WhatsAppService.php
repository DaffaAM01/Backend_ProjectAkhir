<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WhatsAppService
{
    public function send(string $target, string $message): bool
    {
        $token = config('services.fonnte.token');

        if (! $token || blank($target)) {
            Log::warning('WhatsAppService skipped: token atau target kosong.', [
                'has_token' => (bool) $token,
                'target' => $target,
            ]);
            return false;
        }

        $normalizedTarget = $this->normalizePhone($target);

        if ($normalizedTarget === '') {
            Log::warning('WhatsAppService skipped: nomor tidak valid.', ['target' => $target]);
            return false;
        }

        try {
            $response = Http::withHeaders([
                'Authorization' => $token,
            ])->timeout(10)->post('https://api.fonnte.com/send', [
                'target' => $normalizedTarget,
                'message' => $message,
                'countryCode' => '62',
            ]);

            $body = $response->json();
            $fonnteStatus = is_array($body) ? ($body['status'] ?? null) : null;

            if (! $response->successful() || $fonnteStatus === false) {
                Log::error('Fonnte menolak pengiriman WA.', [
                    'target' => $normalizedTarget,
                    'http_status' => $response->status(),
                    'body' => $response->body(),
                ]);
                return false;
            }

            return true;
        } catch (\Throwable $e) {
            Log::error('Gagal kirim WA ke ' . $normalizedTarget . ': ' . $e->getMessage());
            return false;
        }
    }

    public function sendToAdmins(string $message): void
    {
        $rawTargets = (string) config('services.fonnte.admin_targets', '');
        $targets = array_filter(array_map('trim', explode(',', $rawTargets)));

        foreach ($targets as $target) {
            $this->send($target, $message);
        }
    }

    private function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/[^0-9]/', '', $phone) ?? '';

        if ($digits === '') {
            return '';
        }

        if (str_starts_with($digits, '0')) {
            return '62' . substr($digits, 1);
        }

        if (str_starts_with($digits, '8')) {
            return '62' . $digits;
        }

        return $digits;
    }
}
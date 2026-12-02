<?php

namespace App\Support\WhatsApp;

class ClickToChat
{
    public static function normalizePhone(?string $phone): ?string
    {
        $phone = trim($phone ?? '');

        if (! preg_match('/^\+?[0-9() .-]+$/D', $phone)) {
            return null;
        }

        $digits = preg_replace('/\D/', '', $phone);

        if (! str_starts_with($phone, '+')) {
            if (preg_match('/^[1-9][0-9][2-9][0-9]{7,8}$/D', $digits)) {
                $digits = '55'.$digits;
            } elseif (! str_starts_with($digits, '55')) {
                return null;
            }
        }

        if (str_starts_with($digits, '55')) {
            return preg_match('/^55[1-9][0-9](?:[2-5][0-9]{7}|9[0-9]{8})$/D', $digits) ? $digits : null;
        }

        return preg_match('/^[1-9][0-9]{7,14}$/D', $digits) ? $digits : null;
    }

    public static function url(string $phone, string $message): string
    {
        return 'https://wa.me/'.$phone.'?text='.rawurlencode($message);
    }
}

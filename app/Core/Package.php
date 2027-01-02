<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Single Source of Truth untuk aturan 3 Paket TapReview:
 *  - basic  (Paket 1): Wajib mode direct, tanpa Mini Hub, tanpa /manage, tanpa upload masukan.
 *  - medium (Paket 2): Mode hub (jual lepas), boleh Wi-Fi & tautan, TANPA /manage & TANPA form DB/upload.
 *  - pro    (Paket 3): Full Service — Mini Hub, Portal /manage, inbox masukan DB + upload foto aman.
 */
final class Package
{
    public const BASIC = 'basic';
    public const MEDIUM = 'medium';
    public const PRO = 'pro';

    public const ALL = [self::BASIC, self::MEDIUM, self::PRO];

    public static function normalize(?string $plan): string
    {
        $p = strtolower(trim((string) $plan));
        return in_array($p, self::ALL, true) ? $p : self::BASIC;
    }

    public static function number(?string $plan): int
    {
        switch (self::normalize($plan)) {
            case self::PRO:
                return 3;
            case self::MEDIUM:
                return 2;
            default:
                return 1;
        }
    }

    public static function label(?string $plan): string
    {
        switch (self::normalize($plan)) {
            case self::PRO:
                return 'Paket 3 · Pro';
            case self::MEDIUM:
                return 'Paket 2 · Medium';
            default:
                return 'Paket 1 · Basic';
        }
    }

    public static function shortLabel(?string $plan): string
    {
        switch (self::normalize($plan)) {
            case self::PRO:
                return 'Pro';
            case self::MEDIUM:
                return 'Medium';
            default:
                return 'Basic';
        }
    }

    public static function badgeClass(?string $plan): string
    {
        switch (self::normalize($plan)) {
            case self::PRO:
                return 'badge-active';
            case self::MEDIUM:
                return 'badge-hub';
            default:
                return 'badge-direct';
        }
    }

    public static function allowsHub(?string $plan): bool
    {
        return in_array(self::normalize($plan), [self::MEDIUM, self::PRO], true);
    }

    public static function allowsManage(?string $plan): bool
    {
        return self::normalize($plan) === self::PRO;
    }

    public static function allowsFeedbackUpload(?string $plan): bool
    {
        return self::normalize($plan) === self::PRO;
    }

    /**
     * Paksa mode sesuai paket (validasi server-side agar tidak bisa di-bypass lewat DevTools/POST manual).
     */
    public static function enforceMode(string $plan, string $requestedMode): string
    {
        $p = self::normalize($plan);
        $m = ($requestedMode === 'hub') ? 'hub' : 'direct';

        if ($p === self::BASIC) {
            return 'direct';
        }
        if ($p === self::MEDIUM) {
            return 'hub';
        }
        return $m;
    }
}

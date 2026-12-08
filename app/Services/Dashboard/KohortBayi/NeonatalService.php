<?php
namespace App\Services\Dashboard\KohortBayi;

use DateTimeImmutable;
use DateTimeZone;

class NeonatalService
{
    public function classify(string $birthDate, ?string $birthTime, string $visit): ?string
    {
        $zone = new DateTimeZone(config('kohort_bayi.timezone'));
        $day = new DateTimeImmutable($birthDate, $zone);
        $at = new DateTimeImmutable($visit, $zone);
        if ($at < $day) return null;
        // Tanpa jam lahir, hanya klasifikasi jika seluruh rentang kemungkinan sama.
        $earliest = $day;
        $latest = $day->modify('+1 day')->modify('-1 second');
        if ($birthTime && preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d$/', $birthTime)
            && ($birthTime !== '00:00:00' || config('kohort_bayi.accept_midnight_birth'))) {
            $earliest = $latest = new DateTimeImmutable($birthDate.' '.$birthTime, $zone);
        }
        $a = $this->bucket($at->getTimestamp() - $earliest->getTimestamp());
        $b = $this->bucket($at->getTimestamp() - $latest->getTimestamp());
        return $a === $b ? $a : null;
    }

    private function bucket(int $seconds): ?string
    {
        if ($seconds < 0) return null;
        if ($seconds < 6*3600) return 'birth';
        if ($seconds <= 48*3600) return 'kn1';
        // Hari ke-3 dimulai setelah 48 jam; hari ke-8 setelah 7 hari.
        if ($seconds <= 7*86400) return 'kn2';
        if ($seconds <= 28*86400) return 'kn3';
        return null;
    }
}

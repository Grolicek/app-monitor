<?php

declare(strict_types=1);

namespace App\Modules\Mail;

use App\Modules\Mail\Graph\GraphCertificate;
use App\Modules\Mail\Graph\GraphFailure;
use App\Modules\Mail\Graph\GraphSettings;
use Carbon\CarbonImmutable;

final class CertificateWatch
{
    private const int WARN_BEFORE_DAYS = 21;

    public function isUsed(): bool
    {
        return $this->settings()?->usesCertificate() ?? false;
    }

    /**
     * The end of the certificate that signs in for mail, or null when it cannot be read.
     */
    public function expiresAt(): ?CarbonImmutable
    {
        $settings = $this->settings();

        if ($settings === null) {
            return null;
        }

        try {
            return GraphCertificate::load($settings)->expiresAt;
        } catch (GraphFailure) {
            return null;
        }
    }

    public function needsAttention(?CarbonImmutable $expiresAt): bool
    {
        return $expiresAt?->isBefore(CarbonImmutable::now()->addDays(self::WARN_BEFORE_DAYS)) ?? true;
    }

    private function settings(): ?GraphSettings
    {
        return GraphSettings::ofMailer((string) config('mail.default'));
    }
}

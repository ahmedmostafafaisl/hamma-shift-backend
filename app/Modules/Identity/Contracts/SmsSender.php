<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

/**
 * ADR-008 port for SMS delivery. Adapters live in app/Integrations/Sms and are bound by
 * App\Providers\IntegrationsServiceProvider according to config('services.sms.driver').
 */
interface SmsSender
{
    /** @param  string  $phone  E.164 */
    public function send(string $phone, string $message): void;
}

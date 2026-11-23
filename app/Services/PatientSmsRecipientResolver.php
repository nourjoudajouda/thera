<?php

namespace App\Services;

use RuntimeException;

class PatientSmsRecipientResolver
{
    public function resolve(string $actualPhone): string
    {
        if (! config('patient.sms.test_mode')) {
            return $actualPhone;
        }

        if (app()->isProduction()) {
            throw new RuntimeException('SMS test mode cannot be enabled in production.');
        }

        $testRecipient = config('patient.sms.test_recipient');
        if (! is_string($testRecipient) || ! preg_match('/^\+[1-9]\d{7,14}$/', $testRecipient)) {
            throw new RuntimeException('The development SMS recipient must be a valid E.164 number.');
        }

        return $testRecipient;
    }
}

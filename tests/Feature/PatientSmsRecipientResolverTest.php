<?php

namespace Tests\Feature;

use App\Services\PatientSmsRecipientResolver;
use RuntimeException;
use Tests\TestCase;

class PatientSmsRecipientResolverTest extends TestCase
{
    public function test_development_mode_routes_sms_to_the_safe_test_number(): void
    {
        config()->set('patient.sms.test_mode', true);
        config()->set('patient.sms.test_recipient', '+15005550006');

        $this->assertSame('+15005550006', app(PatientSmsRecipientResolver::class)->resolve('+970599123456'));
    }

    public function test_disabled_test_mode_preserves_the_actual_recipient(): void
    {
        config()->set('patient.sms.test_mode', false);

        $this->assertSame('+970599123456', app(PatientSmsRecipientResolver::class)->resolve('+970599123456'));
    }

    public function test_invalid_test_recipient_is_rejected_before_any_delivery_attempt(): void
    {
        config()->set('patient.sms.test_mode', true);
        config()->set('patient.sms.test_recipient', 'not-a-phone');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('valid E.164 number');

        app(PatientSmsRecipientResolver::class)->resolve('+970599123456');
    }
}

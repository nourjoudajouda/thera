<?php

namespace Tests\Feature\Doctor\Auth;

use App\Models\Doctor;
use App\Notifications\DoctorResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_forgot_password_uses_the_login_modal_instead_of_a_separate_page(): void
    {
        $this->get(route('doctor.password.request'))
            ->assertRedirect(route('doctor.login', ['recovery' => 1]));

        $this->get(route('doctor.login', ['recovery' => 1]))
            ->assertOk()
            ->assertSee('id="forgot-modal"', escape: false)
            ->assertSee('action="'.route('doctor.password.email').'"', escape: false);
    }

    public function test_doctor_can_request_a_password_reset_link_by_email(): void
    {
        Notification::fake();
        $doctor = Doctor::factory()->create(['email' => 'doctor@example.com']);

        $this->from(route('doctor.login'))
            ->post(route('doctor.password.email'), ['identity' => 'doctor@example.com'])
            ->assertRedirect(route('doctor.login'))
            ->assertSessionHas('recovery_status');

        Notification::assertSentTo($doctor, DoctorResetPassword::class);
    }

    public function test_password_reset_email_renders_thera_branding_and_a_valid_link(): void
    {
        config(['mail.default' => 'array', 'auth.passwords.doctors.expire' => 37]);
        $doctor = Doctor::factory()->create(['email' => 'doctor@example.com']);
        $transport = Mail::mailer()->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);

        $this->post(route('doctor.password.email'), ['identity' => $doctor->email])
            ->assertRedirect();

        $email = $transport->messages()->sole()->getOriginalMessage();
        $this->assertInstanceOf(Email::class, $email);
        $this->assertSame('doctor@example.com', $email->getTo()[0]->getAddress());
        $this->assertSame('إعادة تعيين كلمة المرور | ثييرا', $email->getSubject());
        $this->assertStringContainsString('src="cid:', $email->getHtmlBody());
        $this->assertStringContainsString('dir="rtl"', $email->getHtmlBody());
        $this->assertSame('thera-logo.png', $email->getAttachments()[0]->getFilename());
        $this->assertStringContainsString('بعد 37 دقيقة', $email->getHtmlBody());
        $this->assertStringContainsString('بعد 37 دقيقة', $email->getTextBody());
        $this->assertSame(1, preg_match('~href="([^"]+/doctor/reset-password/[^"]+)"~', $email->getHtmlBody(), $link));
        $resetUrl = html_entity_decode($link[1]);
        $this->assertStringContainsString($resetUrl, $email->getTextBody());
        $this->assertTrue(Password::broker('doctors')->tokenExists($doctor, basename(parse_url($resetUrl, PHP_URL_PATH))));
    }

    public function test_unknown_identity_receives_the_same_generic_response(): void
    {
        Notification::fake();

        $this->from(route('doctor.login'))
            ->post(route('doctor.password.email'), ['identity' => 'unknown@example.com'])
            ->assertRedirect(route('doctor.login'))
            ->assertSessionHas('recovery_status');

        Notification::assertNothingSent();
    }

    public function test_doctor_can_reset_the_password_with_a_valid_token(): void
    {
        $doctor = Doctor::factory()->create(['email' => 'doctor@example.com']);
        $token = Password::broker('doctors')->createToken($doctor);

        $this->post(route('doctor.password.update'), [
            'token' => $token,
            'email' => $doctor->email,
            'password' => 'NewSecurePassword123!',
            'password_confirmation' => 'NewSecurePassword123!',
        ])->assertRedirect(route('doctor.login'));

        $this->assertTrue(Hash::check('NewSecurePassword123!', $doctor->fresh()->password));
    }

    public function test_invalid_token_does_not_change_the_password(): void
    {
        $doctor = Doctor::factory()->create(['email' => 'doctor@example.com']);
        $oldPassword = $doctor->password;

        $this->post(route('doctor.password.update'), [
            'token' => 'invalid-token',
            'email' => $doctor->email,
            'password' => 'NewSecurePassword123!',
            'password_confirmation' => 'NewSecurePassword123!',
        ])->assertSessionHasErrors('email');

        $this->assertSame($oldPassword, $doctor->fresh()->password);
    }
}

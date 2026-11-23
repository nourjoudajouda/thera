<?php

namespace App\Services;

use App\Models\Doctor;
use App\Models\Patient;
use App\Models\PatientDirectoryEvent;
use App\Models\User;
use App\Notifications\PatientAccountCreated;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PatientAccountRegistrationService
{
    public function register(
        Doctor $doctor,
        string $name,
        string $phone,
        string $email,
        string $rateLimitKey,
        string $createdBy,
    ): Patient {
        $normalizedEmail = mb_strtolower(trim($email));
        $duplicateMessage = 'تعذر إنشاء حساب جديد بهذا البريد. المريض مسجل مسبقًا في ثيرا؛ استخدم ملفه الموجود حتى لا تتغير بيانات دخوله.';

        if (User::query()->whereRaw('LOWER(email) = ?', [$normalizedEmail])->exists()) {
            throw ValidationException::withMessages(['patient_email' => $duplicateMessage]);
        }

        abort_if(RateLimiter::tooManyAttempts($rateLimitKey, 10), 429, 'محاولات إنشاء حسابات كثيرة. حاول بعد دقيقة.');
        RateLimiter::hit($rateLimitKey, 60);

        $password = Str::password(20, symbols: false);

        try {
            $user = User::query()->create([
                'name' => $name,
                'email' => $normalizedEmail,
                'password' => $password,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['patient_email' => $duplicateMessage]);
        }

        $patient = Patient::query()->create([
            'user_id' => $user->id,
            'name' => $user->name,
            'phone' => $phone,
            'is_active' => true,
            'booking_enabled' => false,
        ]);

        $user->notify(new PatientAccountCreated($password, $patient->reference(), $createdBy));
        PatientDirectoryEvent::query()->create([
            'doctor_id' => $doctor->id,
            'patient_id' => $patient->id,
            'action' => 'account_created',
        ]);

        return $patient;
    }
}

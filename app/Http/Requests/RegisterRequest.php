<?php

namespace App\Http\Requests;

use App\Models\User;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/**
 * Sign up for i2wT (ADR-35): a new account and the organisation it administers.
 */
class RegisterRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => $this->string('name')->trim()->toString(),
            'email' => $this->string('email')->trim()->lower()->toString(),
            'organisation' => $this->string('organisation')->trim()->toString(),
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', $this->emailIsFree(...)],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
            'organisation' => ['required', 'string', 'max:120'],
        ];
    }

    /**
     * Emails are compared without case, as invitations do (ADR-6).
     */
    private function emailIsFree(string $attribute, mixed $value, Closure $fail): void
    {
        if (User::query()->whereRaw('lower(email) = ?', [$value])->exists()) {
            $fail('There is already an account with this email. Sign in, or reset your password if you have forgotten it.');
        }
    }
}

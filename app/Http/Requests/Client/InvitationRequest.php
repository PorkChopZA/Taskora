<?php

namespace App\Http\Requests\Client;

use App\Enums\Role;
use App\Models\Client;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Invite someone to a client (ADR-6), with the boards they will have access to (ADR-30). Access is checked by the
 * `manage-members` route gate.
 */
class InvitationRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['email' => $this->string('email')->trim()->lower()->toString()]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255'],
            'role' => ['required', Rule::enum(Role::class)],
            'boards' => ['array'],
            'boards.*' => ['uuid', Rule::exists('boards', 'id')->where('client_id', $this->route('client')->getKey())],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                /** @var Client $client */
                $client = $this->route('client');

                $alreadyMember = $client->memberships()
                    ->whereHas('user', fn ($query) => $query->whereRaw('lower(email) = ?', [$this->input('email')]))
                    ->exists();

                if ($alreadyMember) {
                    $validator->errors()->add('email', "{$this->input('email')} is already a member of {$client->name}.");
                }
            },
        ];
    }
}

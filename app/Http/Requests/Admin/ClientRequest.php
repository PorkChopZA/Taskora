<?php

namespace App\Http\Requests\Admin;

use App\Models\Client;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\NotIn;
use Illuminate\Validation\Rules\Unique;

/**
 * Create or update a client (plan Phase 1). The slug becomes the start of every tenant URL (ADR-5).
 */
class ClientRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-clients') ?? false;
    }

    /**
     * An empty slug is derived from the name, so most admins only type the name.
     */
    protected function prepareForValidation(): void
    {
        $slug = $this->string('slug')->trim()->lower()->toString();

        $this->merge([
            'name' => $this->string('name')->trim()->toString(),
            'slug' => $slug !== '' ? $slug : Str::slug($this->string('name')->toString()),
        ]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, list<ValidationRule|string|Unique|NotIn>>
     */
    public function rules(): array
    {
        /** @var Client|null $client */
        $client = $this->route('client');

        return [
            'name' => ['required', 'string', 'max:120'],
            'slug' => [
                'required',
                'string',
                'min:3',
                'max:40',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                'not_regex:/^\d+$/',
                Rule::notIn(Client::RESERVED_SLUGS),
                Rule::unique(Client::class)->ignore($client?->getKey()),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'slug.regex' => 'The slug may only use lowercase letters, numbers and single hyphens.',
            'slug.not_regex' => 'The slug needs at least one letter, so it can\'t be mistaken for a Card ID.',
            'slug.not_in' => 'That slug is reserved by i2wT. Choose another.',
            'slug.unique' => 'Another client already uses that slug.',
        ];
    }
}

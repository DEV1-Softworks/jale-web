<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\Trade;
use App\Models\User;
use App\Support\Phone;
use App\Support\Text;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * What a worker tells clients about themselves: used when onboarding and when
 * editing the profile later.
 */
final class WorkerProfileRequest extends FormRequest
{
    /**
     * Only a signed-in worker edits a profile, and only their own.
     */
    public function authorize(): bool
    {
        return $this->user() instanceof User;
    }

    protected function prepareForValidation(): void
    {
        $phone = $this->string('phone')->toString();

        $this->merge([
            'phone' => Phone::normalize($phone) ?? $phone,
            'slug' => Str::lower($this->string('slug')->toString()),
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'phone' => ['required', 'string', 'digits:10'],
            'trade' => ['required', Rule::enum(Trade::class)],
            'zone' => ['required', 'string', 'max:80'],
            'slug' => [
                'required',
                'string',
                'min:3',
                'max:'.User::SLUG_MAX_LENGTH,
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique(User::class, 'slug')->ignore($this->user()),
            ],
            'bio' => ['nullable', 'string', 'max:280'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'slug.regex' => Text::translate('Use only lowercase letters, numbers and hyphens, like juan-plomero.'),
        ];
    }
}

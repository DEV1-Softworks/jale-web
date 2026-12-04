<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Support\Phone;
use App\Support\Text;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A visitor asks a worker for a quote. No account: anyone may send it, and
 * the route is rate-limited.
 */
final class StoreLeadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $phone = $this->string('phone')->toString();

        $this->merge([
            'name' => $this->string('name')->squish()->toString(),
            'phone' => Phone::normalize($phone) ?? $phone,
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            // Letters only: the name is printed in the email to the worker.
            'name' => ['required', 'string', 'max:80', 'regex:/^[\pL\pM][\pL\pM .\'’\-]*$/u'],
            'phone' => ['required', 'string', 'digits:10'],
            'message' => ['required', 'string', 'max:1000'],
            'privacy' => ['accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.regex' => Text::translate('Write your name using letters only.'),
        ];
    }

    /**
     * Back to the form itself, not to the top of the page: on a phone the
     * errors would otherwise be below the fold.
     */
    protected function getRedirectUrl(): string
    {
        return route('public-profile.show', ['worker' => $this->route('worker')]).'#pedir-cotizacion';
    }
}

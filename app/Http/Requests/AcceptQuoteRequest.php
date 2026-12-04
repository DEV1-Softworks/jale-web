<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Support\Phone;
use App\Support\Text;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A client accepts a quote. No account: whoever has the link may accept it,
 * and the route is rate-limited.
 */
final class AcceptQuoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $name = $this->input('name');
        $phone = $this->input('phone');

        $this->merge([
            'name' => is_string($name) ? str($name)->squish()->toString() : $name,
            'phone' => is_string($phone) ? (Phone::normalize($phone) ?? $phone) : $phone,
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            // Letters only: the name is printed on the worker's pages and on the receipt.
            'name' => ['required', 'string', 'max:80', 'regex:/^[\pL\pM][\pL\pM .\'’\-]*$/u'],
            'phone' => ['required', 'string', 'digits:10'],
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
        return route('public-quote.show', ['publicQuote' => $this->route('publicQuote')]).'#aceptar';
    }
}

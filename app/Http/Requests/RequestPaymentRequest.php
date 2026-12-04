<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\PaymentMethod;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A client asks to pay. No account: whoever has the link may ask, and the
 * route is rate-limited.
 *
 * The only input is the method. The amount, the phone and the account that
 * receives the money all come from the database.
 */
final class RequestPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'method' => ['nullable', Rule::enum(PaymentMethod::class)],
        ];
    }

    /**
     * The method the client chose or, when they chose none, the one that
     * suits what they are holding.
     */
    public function paymentMethod(): PaymentMethod
    {
        return $this->enum('method', PaymentMethod::class) ?? PaymentMethod::suggestedFor($this->userAgent());
    }

    /**
     * Back to the payment section, not to the top of the page.
     */
    protected function getRedirectUrl(): string
    {
        return route('public-quote.show', ['publicQuote' => $this->route('publicQuote')]).'#pago';
    }
}

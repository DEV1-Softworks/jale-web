<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Data\QuoteData;
use App\Data\QuoteItemData;
use App\Enums\QuoteItemKind;
use App\Models\Quote;
use App\Models\QuoteItem;
use App\Models\User;
use App\Rules\MoneyAmount;
use App\Support\LocalTime;
use App\Support\Money;
use App\Support\Phone;
use App\Support\Text;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The quote form, for a new quote and for an edit. Ownership of an existing
 * quote is checked by QuotePolicy in the controller.
 */
final class QuoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() instanceof User;
    }

    protected function prepareForValidation(): void
    {
        $phone = $this->string('client_phone')->toString();

        $this->merge([
            'client_name' => $this->string('client_name')->squish()->toString(),
            'client_phone' => Phone::normalize($phone) ?? $phone,
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:120'],
            'client_name' => ['required', 'string', 'max:80'],
            'client_phone' => ['required', 'string', 'digits:10'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'valid_until' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:'.LocalTime::today(),
                'before_or_equal:'.LocalTime::daysFromToday(365),
            ],
            'deposit_percent' => ['required', 'integer', 'between:1,99'],
            'items' => ['required', 'array', 'min:1', 'max:'.Quote::MAX_ITEMS],
            'items.*' => ['required', 'array'],
            'items.*.description' => ['required', 'string', 'max:160'],
            'items.*.kind' => ['required', Rule::enum(QuoteItemKind::class)],
            'items.*.quantity' => ['required', 'integer', 'between:1,'.QuoteItem::MAX_QUANTITY],
            'items.*.unit_price' => ['required', new MoneyAmount(Quote::MAX_TOTAL_CENTAVOS)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'valid_until.after_or_equal' => Text::translate('The validity date cannot be in the past.'),
            'valid_until.before_or_equal' => Text::translate('The validity date cannot be more than a year away.'),
            'items.required' => Text::translate('Add at least one item.'),
            'items.min' => Text::translate('Add at least one item.'),
        ];
    }

    /**
     * Once every field is valid, check what only the whole quote can tell:
     * the total fits what CoDi accepts, and both payments are more than zero.
     *
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $data = $this->toData();

                if ($data->totalCentavos() > Quote::MAX_TOTAL_CENTAVOS) {
                    $validator->errors()->add('items', Text::translate('The total cannot be more than :max.', [
                        'max' => Money::format(Quote::MAX_TOTAL_CENTAVOS),
                    ]));

                    return;
                }

                if ($data->depositCentavos() < 1 || $data->balanceCentavos() < 1) {
                    $validator->errors()->add('deposit_percent', Text::translate('With this total and this percentage, the deposit or the balance would be zero.'));
                }
            },
        ];
    }

    /**
     * The validated form, with every price in centavos.
     */
    public function toData(): QuoteData
    {
        $items = [];

        foreach ($this->array('items') as $item) {
            if (! is_array($item)) {
                continue;
            }

            $kind = QuoteItemKind::tryFrom(self::text($item, 'kind'));
            $quantity = filter_var(self::text($item, 'quantity'), FILTER_VALIDATE_INT);
            $unitPrice = Money::tryParse(self::text($item, 'unit_price'));

            if ($kind === null || $quantity === false || $unitPrice === null) {
                continue;
            }

            $items[] = new QuoteItemData(self::text($item, 'description'), $kind, $quantity, $unitPrice);
        }

        $notes = $this->string('notes')->toString();

        return new QuoteData(
            title: $this->string('title')->toString(),
            clientName: $this->string('client_name')->toString(),
            clientPhone: $this->string('client_phone')->toString(),
            notes: $notes === '' ? null : $notes,
            validUntil: $this->string('valid_until')->toString(),
            depositPercent: $this->integer('deposit_percent'),
            items: $items,
        );
    }

    /**
     * @param  array<array-key, mixed>  $item
     */
    private static function text(array $item, string $key): string
    {
        $value = $item[$key] ?? null;

        return is_string($value) || is_int($value) ? trim((string) $value) : '';
    }
}

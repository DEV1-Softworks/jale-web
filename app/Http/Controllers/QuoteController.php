<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\CreateQuote;
use App\Actions\UpdateQuote;
use App\Enums\PaymentStatus;
use App\Enums\QuoteItemKind;
use App\Exceptions\QuoteStateException;
use App\Http\Requests\QuoteRequest;
use App\Models\Payment;
use App\Models\Quote;
use App\Support\LocalTime;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * A worker's quotes: the list, the form and the page of one quote.
 */
final class QuoteController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Quote::class);

        return view('quotes.index', [
            'quotes' => $this->currentUser($request)->quotes()
                ->withCount(['payments as new_payments_count' => static fn (Builder $payments) => $payments
                    ->whereIn('status', [PaymentStatus::Paid, PaymentStatus::AmountMismatch])
                    ->whereNull('seen_at')])
                ->latest()->latest('id')->paginate(20),
        ]);
    }

    /**
     * A new quote can start from a lead: "?lead={ulid}" fills in the client.
     */
    public function create(Request $request): View
    {
        Gate::authorize('create', Quote::class);

        $lead = $request->filled('lead')
            ? $this->currentUser($request)->leads()->where('ulid', $request->string('lead')->toString())->first()
            : null;

        $quote = new Quote([
            'client_name' => $lead?->name,
            'client_phone' => $lead?->phone,
            'valid_until' => LocalTime::daysFromToday(Quote::DEFAULT_VALIDITY_DAYS),
            'deposit_percent' => Quote::DEFAULT_DEPOSIT_PERCENT,
        ]);

        return view('quotes.create', [
            'quote' => $quote,
            'items' => $this->editorItems($request, $quote),
            'kinds' => QuoteItemKind::cases(),
            'formToken' => (string) Str::ulid(),
        ]);
    }

    public function store(QuoteRequest $request, CreateQuote $createQuote): RedirectResponse
    {
        Gate::authorize('create', Quote::class);

        $request->validate(['form_token' => ['required', 'ulid']]);

        $quote = $createQuote->handle(
            $this->currentUser($request),
            $request->toData(),
            $request->string('form_token')->toString(),
        );

        return $quote === null
            ? redirect()->route('quotes.index')
            : redirect()->route('quotes.show', $quote)->with('status', 'quote-saved');
    }

    public function show(Request $request, Quote $quote): View
    {
        Gate::authorize('view', $quote);

        $quote->load('items', 'events', 'payments');

        // Opening the quote is seeing its payments: they stop counting as
        // new on the menu. This page still marks them, once.
        $newPayments = $quote->payments
            ->filter(static fn (Payment $payment): bool => $payment->isSettled() && $payment->seen_at === null)
            ->modelKeys();

        Payment::query()->whereKey($newPayments)->whereNull('seen_at')->update(['seen_at' => now()]);

        return view('quotes.show', [
            'quote' => $quote,
            'newPayments' => $newPayments,
            'canCharge' => $this->currentUser($request)->canCharge(),
        ]);
    }

    public function edit(Request $request, Quote $quote): View|RedirectResponse
    {
        Gate::authorize('update', $quote);

        if (! $quote->status->isEditable()) {
            return redirect()->route('quotes.show', $quote)->with('error', QuoteStateException::notEditable()->getMessage());
        }

        return view('quotes.edit', [
            'quote' => $quote,
            'items' => $this->editorItems($request, $quote),
            'kinds' => QuoteItemKind::cases(),
        ]);
    }

    public function update(QuoteRequest $request, Quote $quote, UpdateQuote $updateQuote): RedirectResponse
    {
        Gate::authorize('update', $quote);

        try {
            $updateQuote->handle($quote, $request->toData());
        } catch (QuoteStateException $e) {
            return redirect()->route('quotes.show', $quote)->with('error', $e->getMessage());
        }

        return redirect()->route('quotes.show', $quote)->with('status', 'quote-saved');
    }

    /**
     * The rows of the item editor, as the strings its inputs hold: what the
     * worker typed last if the form came back with errors, otherwise the
     * saved items.
     *
     * @return list<array{description: string, kind: string, quantity: string, unit_price: string}>
     */
    private function editorItems(Request $request, Quote $quote): array
    {
        $old = $request->old('items');

        if (is_array($old)) {
            $rows = [];

            foreach ($old as $row) {
                if (is_array($row)) {
                    $rows[] = [
                        'description' => self::text($row, 'description'),
                        'kind' => self::text($row, 'kind'),
                        'quantity' => self::text($row, 'quantity'),
                        'unit_price' => self::text($row, 'unit_price'),
                    ];
                }
            }

            return $rows;
        }

        $rows = [];

        foreach ($quote->items as $item) {
            $rows[] = [
                'description' => $item->description,
                'kind' => $item->kind->value,
                'quantity' => (string) $item->quantity,
                'unit_price' => Money::toDecimal($item->unit_price_centavos),
            ];
        }

        return $rows;
    }

    /**
     * @param  array<array-key, mixed>  $row
     */
    private static function text(array $row, string $key): string
    {
        $value = $row[$key] ?? null;

        return is_string($value) ? $value : '';
    }
}

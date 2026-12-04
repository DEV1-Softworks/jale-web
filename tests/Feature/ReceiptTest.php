<?php

declare(strict_types=1);

use App\Data\Receipt;
use App\Enums\PaymentKind;
use App\Enums\QuoteStatus;
use App\Models\Payment;
use App\Models\Quote;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

// The receipt of an accepted quote, at /r/{receipt_token}: the agreement and
// the payments that were confirmed, for the client and for the worker.

/**
 * A quote of $1,500.00 by Juan the plumber that María accepted with the phone
 * 33 9876 5432. The worker wrote another phone for her.
 *
 * @param  array<string, mixed>  $overrides
 */
function quoteWithReceipt(array $overrides = [], ?User $worker = null): Quote
{
    return Quote::factory()->for($worker ?? plumber(), 'worker')->accepted()->create([
        'title' => 'Instalación de boiler',
        'client_name' => 'María López',
        'client_phone' => '3311112222',
        ...$overrides,
    ]);
}

/**
 * A charge of the quote that was paid some minutes after ten.
 *
 * @param  array<string, mixed>  $overrides
 */
function paidCharge(Quote $quote, int $minutesLater, array $overrides = []): Payment
{
    return Payment::factory()->for($quote)->paid()->create([
        'paid_at' => now()->addMinutes($minutesLater),
        ...$overrides,
    ]);
}

beforeEach(function (): void {
    $this->travelTo(Carbon::parse('2026-12-04 10:00:00', 'America/Mexico_City'));
});

describe('the receipt page', function (): void {
    it('shows the agreement of an accepted quote before anything is paid', function (): void {
        $quote = quoteWithReceipt();

        $response = $this->get("/r/{$quote->receipt_token}")->assertOk();

        $response
            ->assertSee('Recibo · Folio '.Str::upper(Str::substr($quote->receipt_token, -8)))
            ->assertSee('Instalación de boiler')
            ->assertSee('Estado: Aceptada')
            ->assertSeeInOrder(['Quien hace el trabajo', 'Juan Pérez', 'Plomería', 'Iztapalapa, CDMX'])
            ->assertSeeInOrder(['Cliente', 'María López'])
            ->assertSeeInOrder(['Aceptó la cotización', '4 dic. 2026, 10:00'])
            ->assertSeeInOrder(['Mano de obra', '$1,000.00', 'Tubo de cobre', '2 × $250.00', '$500.00'])
            ->assertSeeInOrder(['Total', '$1,500.00', 'Anticipo (50%)', '$750.00', 'Saldo al terminar', '$750.00'])
            ->assertSee('Todavía no hay pagos confirmados.')
            ->assertSeeInOrder(['Pagado', '$0.00', 'Por pagar', '$1,500.00'])
            ->assertSee('Jale no recibe ni guarda el dinero.')
            ->assertSee('Este recibo no es una factura ni un comprobante fiscal.')
            ->assertSee('Consultado el 4 dic. 2026, 10:00.');

        // Personal: not for a shared cache and not for a search engine.
        expect($response->headers->get('Cache-Control'))->toContain('no-store')->toContain('private')
            ->and($response->headers->get('X-Robots-Tag'))->toBe('noindex, nofollow');

        $response->assertSee('<meta name="robots" content="noindex, nofollow">', false);
    });

    it('lists only the payments that were confirmed, with their Pey transaction', function (): void {
        $quote = quoteWithReceipt(['status' => QuoteStatus::BalanceRequested]);

        paidCharge($quote, 5, ['pey_transaction_id' => '01JDEPOSITPAID000000000001']);
        Payment::factory()->for($quote)->balance()->lapsed()->create(['attempt' => 1, 'pey_transaction_id' => '01JBALANCELAPSED0000000002']);
        Payment::factory()->for($quote)->balance()->failed()->create(['attempt' => 2, 'pey_transaction_id' => null]);
        Payment::factory()->for($quote)->balance()->amountMismatch()->create(['attempt' => 3, 'pey_transaction_id' => '01JBALANCEMISMATCH00000003']);
        Payment::factory()->for($quote)->balance()->qr()->create(['attempt' => 4]);

        $this->get("/r/{$quote->receipt_token}")
            ->assertOk()
            ->assertSee('Estado: Saldo solicitado')
            ->assertSeeInOrder(['✓ Anticipo pagado', '$750.00', 'Notificación al celular', '4 dic. 2026, 10:05', 'Transacción en Pey:', '01JDEPOSITPAID000000000001'])
            ->assertSeeInOrder(['Pagado', '$750.00', 'Por pagar', '$750.00'])
            ->assertDontSee('Saldo pagado')
            ->assertDontSee('01JBALANCELAPSED0000000002')
            ->assertDontSee('01JBALANCEMISMATCH00000003')
            ->assertDontSee('Todavía no hay pagos confirmados.')
            ->assertDontSee('de más');
    });

    it('shows both payments in the order they were paid, and nothing left to pay', function (): void {
        $quote = quoteWithReceipt(['status' => QuoteStatus::Paid]);

        // Written in the other order: the receipt goes by the date paid.
        paidCharge($quote, 90, ['kind' => PaymentKind::Balance, 'pey_transaction_id' => '01JBALANCEPAID000000000002']);
        paidCharge($quote, 5, ['pey_transaction_id' => '01JDEPOSITPAID000000000001']);

        $this->get("/r/{$quote->receipt_token}")
            ->assertOk()
            ->assertSee('Estado: Pagada')
            ->assertSeeInOrder([
                '✓ Anticipo pagado', '4 dic. 2026, 10:05', '01JDEPOSITPAID000000000001',
                '✓ Saldo pagado', '4 dic. 2026, 11:30', '01JBALANCEPAID000000000002',
                'Pagado', '$1,500.00', 'Por pagar', '$0.00',
            ])
            ->assertDontSee('de más');
    });

    it('adds up to the centavo', function (): void {
        $quote = quoteWithReceipt(['total_centavos' => 1_000_01, 'deposit_centavos' => 500_01, 'balance_centavos' => 500_00]);
        paidCharge($quote, 5, ['amount_centavos' => 500_01]);

        $receipt = Receipt::for($quote->load('payments'));

        expect($receipt->paidCentavos)->toBe(500_01)
            ->and($receipt->pendingCentavos)->toBe(500_00)
            ->and($receipt->extraCentavos)->toBe(0)
            ->and($receipt->isPaidInFull())->toBeFalse();

        $this->get("/r/{$quote->receipt_token}")
            ->assertOk()
            ->assertSeeInOrder(['Total', '$1,000.01', 'Pagado', '$500.01', 'Por pagar', '$500.00']);
    });

    it('says so when a part was paid twice', function (): void {
        $quote = quoteWithReceipt(['status' => QuoteStatus::DepositPaid]);
        paidCharge($quote, 5);
        paidCharge($quote, 6, ['attempt' => 2, 'pey_transaction_id' => '01JDEPOSITPAIDTWICE0000002']);

        $receipt = Receipt::for($quote->load('payments'));

        expect($receipt->paidCentavos)->toBe(1_500_00)
            ->and($receipt->pendingCentavos)->toBe(0)
            ->and($receipt->extraCentavos)->toBe(0);

        paidCharge($quote, 90, ['kind' => PaymentKind::Balance, 'pey_transaction_id' => '01JBALANCEPAID000000000003']);

        $this->get("/r/{$quote->receipt_token}")
            ->assertOk()
            ->assertSeeInOrder(['Pagado', '$2,250.00', 'Por pagar', '$0.00'])
            ->assertSee('Se pagaron $750.00 de más. Acuérdalo con Juan Pérez.');
    });

    it('shows a quote that was cancelled after it was accepted, with what was paid', function (): void {
        $quote = quoteWithReceipt(['status' => QuoteStatus::Cancelled, 'cancelled_at' => now()->addDay()]);
        paidCharge($quote, 5);

        $this->get("/r/{$quote->receipt_token}")
            ->assertOk()
            ->assertSee('Estado: Cancelada')
            ->assertSee('Esta cotización fue cancelada el 5 dic. 2026, 10:00.')
            ->assertSeeInOrder(['✓ Anticipo pagado', 'Pagado', '$750.00'])
            ->assertDontSee('Por pagar');
    });

    it('answers 404 when there is no receipt', function (Closure $token): void {
        $this->get('/r/'.$token())->assertNotFound();
    })->with([
        'an unknown token' => [fn (): string => Str::lower((string) Str::ulid())],
        'not a token' => [fn (): string => 'recibo'],
        'a draft' => [fn (): string => Quote::factory()->for(plumber(), 'worker')->create()->receipt_token],
        'a quote nobody accepted' => [fn (): string => Quote::factory()->for(plumber(), 'worker')->sent()->create()->receipt_token],
        'a quote cancelled before it was accepted' => [fn (): string => Quote::factory()->for(plumber(), 'worker')->cancelled()->create()->receipt_token],
        'the token of the quote itself' => [fn (): string => quoteWithReceipt()->token],
    ]);

    it('is rate-limited, unknown tokens included', function (): void {
        $quote = quoteWithReceipt();

        foreach (range(1, 60) as $attempt) {
            $this->get("/r/{$quote->receipt_token}")->assertOk();
        }

        $this->get("/r/{$quote->receipt_token}")->assertTooManyRequests();
        $this->get('/r/'.Str::lower((string) Str::ulid()))->assertTooManyRequests();
    });

    it('shows no phone number and no email, whole or masked', function (): void {
        $quote = quoteWithReceipt();
        paidCharge($quote, 5);

        $html = (string) $this->get("/r/{$quote->receipt_token}")->assertOk()->getContent();

        expect($html)
            ->not->toContain('3398765432')
            ->not->toContain('3311112222')
            ->not->toContain('5512345678')
            ->not->toContain('••')
            ->not->toContain('juan@example.com')
            ->not->toContain('wa.me');
    });

    it('gives no way to the quote: whoever holds a receipt cannot accept or pay', function (): void {
        $quote = quoteWithReceipt();

        $html = (string) $this->get("/r/{$quote->receipt_token}")->assertOk()->getContent();

        expect($quote->receipt_token)->not->toBe($quote->token)
            ->and($html)
            ->not->toContain($quote->token)
            ->not->toContain('/q/')
            ->not->toContain('<form');
    });

    it('loads the stylesheet and nothing else: no script and no other origin', function (): void {
        $quote = quoteWithReceipt();
        paidCharge($quote, 5);

        $html = (string) $this->get("/r/{$quote->receipt_token}")->assertOk()->getContent();

        expect($html)
            ->not->toContain('<script')
            ->not->toContain('style=')
            ->not->toContain('onclick')
            ->not->toContain('fonts.')
            ->not->toContain('cdn.')
            ->not->toContain('manifest');

        preg_match_all('/(?:src|href)="(https?:)?\/\/([^"\/]+)/', $html, $found);

        expect(array_values(array_unique($found[2])))->toBe(['localhost']);
    });

    it('is explained in the privacy notice', function (): void {
        $this->get('/privacidad')
            ->assertOk()
            ->assertSee('El recibo de una cotización aceptada muestra tu nombre, lo acordado y los pagos, sin tu teléfono.')
            ->assertSee('Lo ve quien tenga su enlace');
    });

    it('shows the same page to a signed-in worker and to anyone with the link', function (): void {
        $quote = quoteWithReceipt();

        $this->actingAs(User::factory()->create())->get("/r/{$quote->receipt_token}")->assertOk()->assertSee('María López');
    });
});

describe('a receipt for every quote', function (): void {
    it('gives each quote its own receipt token, different from its link', function (): void {
        $first = quoteWithReceipt();
        $second = quoteWithReceipt(['title' => 'Cambio de llave'], $first->worker);

        expect($first->receipt_token)->toMatch('/^[0-9a-z]{26}$/')
            ->and($first->receipt_token)->not->toBe($first->token)
            ->and($first->receipt_token)->not->toBe($second->receipt_token)
            ->and($first->receiptUrl())->toBe(url("/r/{$first->receipt_token}"))
            ->and($first->receiptNumber())->toBe(Str::upper(Str::substr($first->receipt_token, -8)));
    });

    it('has no receipt until the client accepts', function (QuoteStatus $status, bool $expected): void {
        $quote = Quote::factory()->for(plumber(), 'worker')->create(['status' => $status]);

        expect($quote->hasReceipt())->toBe($expected);
    })->with([
        [QuoteStatus::Draft, false],
        [QuoteStatus::Sent, false],
        [QuoteStatus::Expired, false],
    ]);
});

describe('where the receipt is offered', function (): void {
    it('links to the receipt from the client\'s page once the quote is accepted', function (): void {
        $quote = quoteWithReceipt();

        $this->get("/q/{$quote->token}")
            ->assertOk()
            ->assertSee('Ver recibo')
            ->assertSee('href="'.$quote->receiptUrl().'"', false);
    });

    it('offers no receipt on the client\'s page before that', function (): void {
        $quote = Quote::factory()->for(plumber(), 'worker')->sent()->create();

        $this->get("/q/{$quote->token}")
            ->assertOk()
            ->assertDontSee('Ver recibo')
            ->assertDontSee($quote->receipt_token);
    });

    it('offers the worker the receipt and a way to send it', function (): void {
        $quote = quoteWithReceipt();

        $html = (string) $this->actingAs($quote->worker)->get("/quotes/{$quote->token}")
            ->assertOk()
            ->assertSee('Ver recibo')
            ->assertSee('href="'.$quote->receiptUrl().'"', false)
            ->assertSee('Enviar recibo por WhatsApp')
            ->getContent();

        // The page never prints the phone the client accepted with.
        expect($html)->not->toContain('3398765432');
    });

    it('offers the worker no receipt before the client accepts', function (): void {
        $quote = Quote::factory()->for(plumber(), 'worker')->sent()->create();

        $this->actingAs($quote->worker)->get("/quotes/{$quote->token}")
            ->assertOk()
            ->assertDontSee('Ver recibo')
            ->assertDontSee('Enviar recibo por WhatsApp');
    });
});

describe('sending the receipt by WhatsApp', function (): void {
    it('opens WhatsApp on the phone the client accepted with, with the receipt\'s link', function (): void {
        $quote = quoteWithReceipt();

        $response = $this->actingAs($quote->worker)->post("/quotes/{$quote->token}/send-receipt");

        $message = 'Hola María López, aquí está tu recibo de "Instalación de boiler": '.$quote->receiptUrl();

        $response->assertRedirect('https://wa.me/523398765432?text='.rawurlencode($message));

        // The message leads to the receipt, not to the quote.
        expect($message)->not->toContain($quote->token);
    });

    it('tells the worker there is no receipt before the client accepts', function (): void {
        $quote = Quote::factory()->for(plumber(), 'worker')->sent()->create();

        $this->actingAs($quote->worker)
            ->post("/quotes/{$quote->token}/send-receipt")
            ->assertRedirect("/quotes/{$quote->token}")
            ->assertSessionHas('error', 'Todavía no hay recibo: tu cliente no ha aceptado la cotización.');
    });

    it('answers 404 to another worker', function (): void {
        $quote = quoteWithReceipt();
        $other = plumber(['email' => 'ana@example.com', 'slug' => 'ana-electricista', 'phone' => '5587654321']);

        $this->actingAs($other)->post("/quotes/{$quote->token}/send-receipt")->assertNotFound();
    });

    it('sends a guest to sign in', function (): void {
        $quote = quoteWithReceipt();

        $this->post("/quotes/{$quote->token}/send-receipt")->assertRedirect('/login');
    });
});

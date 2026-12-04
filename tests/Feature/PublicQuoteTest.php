<?php

declare(strict_types=1);

use App\Enums\QuoteEventType;
use App\Enums\QuoteStatus;
use App\Models\Quote;
use App\Models\User;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A quote of Juan the plumber for María, sent and waiting for her answer.
 *
 * @param  array<string, mixed>  $overrides
 */
function sentQuote(array $overrides = []): Quote
{
    return Quote::factory()->for(plumber(), 'worker')->sent()->create([
        'client_name' => 'María López',
        'client_phone' => '3398765432',
        'valid_until' => '2026-12-18',
        ...$overrides,
    ]);
}

/**
 * What the client types to accept.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function acceptance(array $overrides = []): array
{
    return [
        'name' => 'María López',
        'phone' => '33 1234 5678',
        'privacy' => '1',
        ...$overrides,
    ];
}

beforeEach(function (): void {
    $this->travelTo(Carbon::parse('2026-12-04 10:00:00', 'America/Mexico_City'));
});

describe('opening a quote', function (): void {
    it('shows the client the quote, with exact amounts', function (): void {
        $quote = sentQuote(['notes' => 'Incluye limpieza al terminar.']);

        $this->get("/q/{$quote->token}")
            ->assertOk()
            ->assertSeeText('Cotización de')
            ->assertSeeText('Juan Pérez')
            ->assertSeeText('Plomería')
            ->assertSeeText('Reparación de fuga en baño')
            ->assertSeeText('Para María López')
            ->assertSeeText('Mano de obra')
            ->assertSeeText('Tubo de cobre')
            ->assertSeeText('2 × $250.00')
            ->assertSeeText('$500.00')
            ->assertSeeText('$1,500.00')
            ->assertSeeText('Anticipo (50%)')
            ->assertSeeText('$750.00')
            ->assertSeeText('Saldo al terminar')
            ->assertSeeText('Vigente hasta el 18 dic. 2026.')
            ->assertSeeText('Incluye limpieza al terminar.')
            ->assertSeeText('Aceptar cotización')
            ->assertSee(route('public-profile.show', $quote->worker));
    });

    it('never shows the phone the worker wrote, not even masked', function (): void {
        $quote = sentQuote();

        $html = $this->get("/q/{$quote->token}")->assertOk()->getContent();

        expect($html)
            ->not->toContain('3398765432')
            ->not->toContain('33 9876 5432')
            ->not->toContain('••32')
            ->not->toContain($quote->worker->phone)
            ->not->toContain($quote->worker->email);
    });

    it('needs no account and loads no script', function (): void {
        $quote = sentQuote();

        $response = $this->get("/q/{$quote->token}")->assertOk();

        expect($response->getContent())
            ->not->toContain('<script')
            ->not->toMatch('/\son[a-z]+\s*=\s*["\']/i')
            ->not->toMatch('/\sstyle\s*=/i')
            ->toContain('<meta name="robots" content="noindex, nofollow">');

        expect($response->headers->get('Cache-Control'))->toContain('no-store')->toContain('private')
            ->and($response->headers->get('X-Robots-Tag'))->toBe('noindex, nofollow')
            ->and($response->headers->get('Content-Security-Policy'))->toContain("frame-ancestors 'none'")
            ->and($response->headers->get('Referrer-Policy'))->toBe('same-origin');
    });

    it('answers 404 for a token nobody was given', function (string $method, string $suffix, Closure $token): void {
        sentQuote();

        $this->call($method, '/q/'.$token().$suffix, acceptance())->assertNotFound();
    })->with([
        ['GET', ''],
        ['POST', '/aceptar'],
    ])->with([
        'an unknown token' => [fn (): string => strtolower((string) Str::ulid())],
        'not a token at all' => [fn (): string => 'cotizacion-1'],
        'a numeric id' => [fn (): string => '1'],
        'a draft the worker has not sent' => [fn (): string => Quote::factory()->create()->token],
    ]);

    it('is rate-limited, unknown tokens included', function (): void {
        $quote = sentQuote();

        foreach (range(1, 60) as $attempt) {
            $this->get("/q/{$quote->token}")->assertOk();
        }

        $this->get("/q/{$quote->token}")->assertTooManyRequests();
        $this->get('/q/'.strtolower((string) Str::ulid()))->assertTooManyRequests();
    });

    it('is the link the worker sends', function (): void {
        $quote = sentQuote();

        expect($quote->publicUrl())->toBe(url("/q/{$quote->token}"))
            ->and(urldecode($quote->whatsappUrl()))->toContain(url("/q/{$quote->token}"));
    });
});

describe('noting that the client opened it', function (): void {
    it('notes the first visit, once', function (): void {
        $quote = sentQuote();

        $this->get("/q/{$quote->token}")->assertOk();
        $this->travel(5)->minutes();
        $this->get("/q/{$quote->token}")->assertOk();

        expect($quote->fresh()->viewed_at->toIso8601String())->toBe('2026-12-04T16:00:00+00:00')
            ->and(timelineCount($quote, QuoteEventType::Viewed))->toBe(1);

        $this->actingAs($quote->worker)
            ->get("/quotes/{$quote->token}")
            ->assertSeeText('Tu cliente la abrió')
            ->assertSeeText('La abrió el 4 dic. 2026, 10:00.');
    });

    it('does not count a link preview', function (string $agent): void {
        $quote = sentQuote();

        $this->withHeader('User-Agent', $agent)->get("/q/{$quote->token}")->assertOk();

        expect($quote->fresh()->viewed_at)->toBeNull()
            ->and(timelineCount($quote, QuoteEventType::Viewed))->toBe(0);
    })->with([
        'WhatsApp' => ['WhatsApp/2.23.20.0 A'],
        'Facebook' => ['facebookexternalhit/1.1 (+http://www.facebook.com/externalhit_uatext.php)'],
        'Telegram' => ['TelegramBot (like TwitterBot)'],
        'a search engine' => ['Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'],
        'no user agent' => [''],
    ]);

    it('does not count the worker looking at their own quote', function (): void {
        $quote = sentQuote();

        $this->actingAs($quote->worker)->get("/q/{$quote->token}")->assertOk();

        expect($quote->fresh()->viewed_at)->toBeNull();
    });

    it('counts another signed-in worker like any client', function (): void {
        $quote = sentQuote();

        $this->actingAs(User::factory()->create())->get("/q/{$quote->token}")->assertOk();

        expect($quote->fresh()->viewed_at)->not->toBeNull();
    });
});

describe('accepting a quote', function (): void {
    it('accepts it with the name and phone the client types', function (): void {
        $quote = sentQuote();

        $this->post("/q/{$quote->token}/aceptar", acceptance())
            ->assertRedirect(url("/q/{$quote->token}"))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'quote-accepted');

        $quote->refresh();

        expect($quote->status)->toBe(QuoteStatus::Accepted)
            ->and($quote->accepted_name)->toBe('María López')
            ->and($quote->accepted_phone)->toBe('3312345678')
            ->and($quote->accepted_at->toIso8601String())->toBe('2026-12-04T16:00:00+00:00')
            ->and($quote->privacy_accepted_at->toIso8601String())->toBe('2026-12-04T16:00:00+00:00')
            // What the worker wrote stays as it was.
            ->and($quote->client_phone)->toBe('3398765432')
            ->and($quote->total_centavos)->toBe(150000)
            ->and(timelineCount($quote, QuoteEventType::Accepted))->toBe(1);
    });

    it('shows the accepted quote with the phone masked and no form', function (): void {
        $quote = sentQuote();

        $html = $this->followingRedirects()
            ->post("/q/{$quote->token}/aceptar", acceptance())
            ->assertOk()
            ->assertSeeText('Listo, aceptaste la cotización.')
            ->assertSeeText('✓ Cotización aceptada')
            ->assertSeeText('La aceptó María López el 4 dic. 2026, 10:00.')
            ->assertSeeText('Teléfono para el cobro: 33 •••• ••78.')
            ->assertSeeText('Estado: Aceptada')
            // Juan has not connected a Pey account, so there is nothing to tap yet.
            ->assertSeeText('Paga el anticipo')
            ->assertSeeText('$750.00')
            ->assertSeeText('Juan Pérez todavía no puede recibir pagos con CoDi aquí. Avísale.')
            ->assertDontSee('<form', false)
            ->getContent();

        expect($html)->not->toContain('3312345678')->not->toContain('3398765432');
    });

    it('tells the worker who accepted, with the phone masked', function (): void {
        $quote = sentQuote();
        $this->post("/q/{$quote->token}/aceptar", acceptance(['name' => 'Mario López']));

        $html = $this->actingAs($quote->worker)
            ->get("/quotes/{$quote->token}")
            ->assertOk()
            ->assertSeeText('Aceptada')
            ->assertSeeText('Tu cliente la aceptó')
            ->assertSeeText('Aceptó como')
            ->assertSeeText('Mario López')
            ->assertSeeText('(33 •••• ••78)')
            ->assertDontSeeText('Enviar por WhatsApp')
            ->getContent();

        expect($html)->not->toContain('3312345678');
    });

    it('accepts once, however many times the button is tapped', function (): void {
        $quote = sentQuote();

        $this->post("/q/{$quote->token}/aceptar", acceptance())->assertSessionHas('status', 'quote-accepted');
        $this->travel(1)->hours();
        $this->post("/q/{$quote->token}/aceptar", acceptance(['name' => 'Otra Persona', 'phone' => '5500000000']))
            ->assertSessionHas('status', 'quote-accepted');

        $quote->refresh();

        expect(timelineCount($quote, QuoteEventType::Accepted))->toBe(1)
            ->and($quote->accepted_name)->toBe('María López')
            ->and($quote->accepted_phone)->toBe('3312345678')
            ->and($quote->accepted_at->toIso8601String())->toBe('2026-12-04T16:00:00+00:00');
    });

    it('says in Spanish what is missing', function (array $input, string $field, string $message): void {
        $quote = sentQuote();

        $this->from("/q/{$quote->token}")
            ->post("/q/{$quote->token}/aceptar", acceptance($input))
            ->assertRedirect(url("/q/{$quote->token}").'#aceptar')
            ->assertSessionHasErrors([$field => $message]);

        expect($quote->fresh()->status)->toBe(QuoteStatus::Sent)
            ->and($quote->fresh()->accepted_at)->toBeNull();
    })->with([
        'no name' => [['name' => ''], 'name', 'El nombre es obligatorio.'],
        'a name with a link' => [['name' => '[premio](http://evil.test)'], 'name', 'Escribe tu nombre solo con letras.'],
        'a name with markup' => [['name' => '<b>María</b>'], 'name', 'Escribe tu nombre solo con letras.'],
        'a name that is too long' => [['name' => str_repeat('a', 81)], 'name', 'El nombre no debe tener más de 80 caracteres.'],
        'a name that is not text' => [['name' => ['María']], 'name', 'Escribe tu nombre solo con letras.'],
        'no phone' => [['phone' => ''], 'phone', 'El teléfono es obligatorio.'],
        'a short phone' => [['phone' => '33 9876'], 'phone', 'El teléfono debe tener 10 dígitos.'],
        'letters in the phone' => [['phone' => 'mi teléfono'], 'phone', 'El teléfono debe tener 10 dígitos.'],
        'no consent' => [['privacy' => ''], 'privacy', 'Debes aceptar el aviso de privacidad.'],
    ]);

    it('gives the form back with what the client typed', function (): void {
        $quote = sentQuote();

        $this->followingRedirects()
            ->from("/q/{$quote->token}")
            ->post("/q/{$quote->token}/aceptar", acceptance(['name' => 'Mario López', 'phone' => '33 12']))
            ->assertOk()
            ->assertSeeText('El teléfono debe tener 10 dígitos.')
            ->assertSee('value="Mario López"', false)
            ->assertSee('value="33 12"', false);
    });

    it('accepts names and phones as people write them', function (string $name, string $phone, string $stored): void {
        $quote = sentQuote();

        $this->post("/q/{$quote->token}/aceptar", acceptance(['name' => $name, 'phone' => $phone]))
            ->assertSessionHasNoErrors();

        expect($quote->fresh()->accepted_phone)->toBe($stored)
            ->and($quote->fresh()->accepted_name)->toBe(trim(preg_replace('/\s+/', ' ', $name)));
    })->with([
        ['José Ángel Núñez', '3312345678', '3312345678'],
        ["María  de la O'Brien-Pérez", '+52 33 1234 5678', '3312345678'],
        ['Ma. Fernanda', '(33) 1234-5678', '3312345678'],
    ]);

    it('refuses a quote that is closed, and says why', function (Closure $quote, string $message): void {
        $quote = $quote();
        $status = $quote->status;

        $this->post("/q/{$quote->token}/aceptar", acceptance())
            ->assertRedirect(url("/q/{$quote->token}"))
            ->assertSessionHas('error', $message);

        expect($quote->fresh()->status)->toBe($status)
            ->and($quote->fresh()->accepted_at)->toBeNull()
            ->and(timelineCount($quote, QuoteEventType::Accepted))->toBe(0);

        $this->get("/q/{$quote->token}")->assertSeeText($message)->assertDontSee('<form', false);
    })->with([
        'cancelled' => [fn (): Quote => sentQuote(['status' => QuoteStatus::Cancelled]), 'Esta cotización ya no se puede aceptar.'],
        'expired' => [fn (): Quote => sentQuote(['status' => QuoteStatus::Expired]), 'Esta cotización ya no se puede aceptar.'],
        'past its validity' => [fn (): Quote => sentQuote(['valid_until' => '2026-12-03']), 'Esta cotización ya venció. Pide una nueva.'],
    ]);

    it('is valid through the whole of its last day in central Mexico', function (): void {
        $quote = sentQuote(['valid_until' => '2026-12-04']);
        // 23:30 on the 4th in Mexico City is already the 5th in UTC.
        $this->travelTo(Carbon::parse('2026-12-04 23:30:00', 'America/Mexico_City'));

        $this->get("/q/{$quote->token}")->assertSeeText('Aceptar cotización')->assertDontSeeText('ya venció');
        $this->post("/q/{$quote->token}/aceptar", acceptance())->assertSessionHas('status', 'quote-accepted');
    });

    it('limits how often one address can try', function (): void {
        $quote = sentQuote();

        foreach (range(1, 5) as $attempt) {
            $this->post("/q/{$quote->token}/aceptar", acceptance(['phone' => '']))->assertStatus(302);
        }

        $this->post("/q/{$quote->token}/aceptar", acceptance())->assertTooManyRequests();

        expect($quote->fresh()->status)->toBe(QuoteStatus::Sent);
    });

    it('stops the worker from editing what the client accepted', function (): void {
        $quote = sentQuote();
        $this->post("/q/{$quote->token}/aceptar", acceptance());

        $this->actingAs($quote->worker)
            ->get("/quotes/{$quote->token}/edit")
            ->assertRedirect(route('quotes.show', $quote));
    });
});

describe('a quote that is closed', function (): void {
    it('tells the client it was cancelled, without its amounts', function (): void {
        $quote = sentQuote(['status' => QuoteStatus::Cancelled]);

        $this->get("/q/{$quote->token}")
            ->assertOk()
            ->assertSeeText('Esta cotización fue cancelada')
            ->assertSeeText('Pedir otra cotización')
            ->assertSee(route('public-profile.show', $quote->worker))
            ->assertDontSeeText('$1,500.00')
            ->assertDontSeeText('Aceptar cotización');
    });

    it('tells the client it expired, and keeps the amounts', function (Closure $quote): void {
        $quote = $quote();

        $this->get("/q/{$quote->token}")
            ->assertOk()
            ->assertSeeText('Esta cotización ya venció')
            ->assertSeeText('Estuvo vigente hasta el 3 dic. 2026.')
            ->assertSeeText('$1,500.00')
            ->assertDontSeeText('Aceptar cotización')
            ->assertDontSee('<form', false);
    })->with([
        'past its validity' => [fn (): Quote => sentQuote(['valid_until' => '2026-12-03'])],
        'marked as expired' => [fn (): Quote => sentQuote(['valid_until' => '2026-12-03', 'status' => QuoteStatus::Expired])],
    ]);

    it('shows a paid deposit as its state', function (): void {
        $quote = Quote::factory()->for(plumber(), 'worker')->depositPaid()->create();

        $this->get("/q/{$quote->token}")
            ->assertOk()
            ->assertSeeText('✓ Cotización aceptada')
            ->assertSeeText('Estado: Anticipo pagado')
            ->assertDontSeeText('Aceptar cotización');
    });
});

describe('a form that waited too long', function (): void {
    it('sends the client back to the page instead of an error', function (string $path, string $back): void {
        $response = app(ExceptionHandler::class)->render(
            Request::create($path, 'POST'),
            new TokenMismatchException('CSRF token mismatch.'),
        );

        expect($response->getStatusCode())->toBe(302)
            ->and($response->headers->get('Location'))->toBe(url($back))
            ->and(session('error'))->toBe('La página caducó mientras la leías. Inténtalo de nuevo.');
    })->with([
        'accepting a quote' => ['/q/01jabcdefghjkmnpqrstvwxyz0/aceptar', '/q/01jabcdefghjkmnpqrstvwxyz0'],
        'asking for a charge' => ['/q/01jabcdefghjkmnpqrstvwxyz0/pagos', '/q/01jabcdefghjkmnpqrstvwxyz0'],
        'asking for a quote' => ['/t/juan-plomero/solicitudes', '/t/juan-plomero'],
    ]);

    it('leaves every other expired form as it was', function (): void {
        $response = app(ExceptionHandler::class)->render(
            Request::create('/quotes', 'POST'),
            new TokenMismatchException('CSRF token mismatch.'),
        );

        expect($response->getStatusCode())->toBe(419);
    });

    it('shows the message on the page', function (): void {
        $quote = sentQuote();

        $this->withSession(['error' => 'La página caducó mientras la leías. Inténtalo de nuevo.'])
            ->get("/q/{$quote->token}")
            ->assertSeeText('La página caducó mientras la leías. Inténtalo de nuevo.');

        $this->withSession(['error' => 'La página caducó mientras la leías. Inténtalo de nuevo.'])
            ->get('/t/juan-plomero')
            ->assertSeeText('La página caducó mientras la leías. Inténtalo de nuevo.');
    });
});

<?php

declare(strict_types=1);

use App\Enums\QuoteEventType;
use App\Enums\QuoteItemKind;
use App\Enums\QuoteStatus;
use App\Models\Lead;
use App\Models\Quote;
use App\Models\QuoteEvent;
use App\Models\User;
use App\Support\LocalTime;
use Illuminate\Support\Str;

function quoteForm(array $overrides = []): array
{
    return [
        'form_token' => (string) Str::ulid(),
        'title' => 'Reparación de fuga en baño',
        'client_name' => 'María López',
        'client_phone' => '33 9876 5432',
        'notes' => 'Incluye garantía de 30 días.',
        'valid_until' => LocalTime::daysFromToday(15),
        'deposit_percent' => '50',
        'items' => [
            ['description' => 'Mano de obra', 'kind' => 'labor', 'quantity' => '1', 'unit_price' => '1,000.00'],
            ['description' => 'Tubo de cobre', 'kind' => 'material', 'quantity' => '2', 'unit_price' => '250.50'],
        ],
        ...$overrides,
    ];
}

function oneItem(array $overrides = []): array
{
    return ['items' => [['description' => 'Trabajo', 'kind' => 'labor', 'quantity' => '1', 'unit_price' => '10', ...$overrides]]];
}

describe('creating a quote', function (): void {
    it('shows the form with a deposit of 50% and 15 days of validity', function (): void {
        $this->actingAs(plumber())
            ->get('/quotes/create')
            ->assertOk()
            ->assertSee('Nueva cotización')
            ->assertSee('data-deposit-percent="50"', escape: false)
            ->assertSee('value="'.LocalTime::daysFromToday(15).'"', escape: false)
            ->assertSee('name="form_token"', escape: false);
    });

    it('saves a draft with totals computed in centavos', function (): void {
        $worker = plumber();

        $this->actingAs($worker)->post('/quotes', quoteForm())->assertSessionHasNoErrors();

        $quote = Quote::query()->sole();

        $this->get("/quotes/{$quote->token}")->assertOk()->assertSee('Cotización guardada');

        expect($quote->user_id)->toBe($worker->id)
            ->and($quote->status)->toBe(QuoteStatus::Draft)
            ->and($quote->title)->toBe('Reparación de fuga en baño')
            ->and($quote->client_name)->toBe('María López')
            ->and($quote->client_phone)->toBe('3398765432')
            ->and($quote->notes)->toBe('Incluye garantía de 30 días.')
            ->and($quote->valid_until->toDateString())->toBe(LocalTime::daysFromToday(15))
            ->and($quote->deposit_percent)->toBe(50)
            ->and($quote->total_centavos)->toBe(1_501_00)
            ->and($quote->deposit_centavos)->toBe(750_50)
            ->and($quote->balance_centavos)->toBe(750_50)
            ->and($quote->token)->toHaveLength(26);

        $items = $quote->items;

        expect($items)->toHaveCount(2)
            ->and($items[0]->description)->toBe('Mano de obra')
            ->and($items[0]->kind)->toBe(QuoteItemKind::Labor)
            ->and($items[0]->quantity)->toBe(1)
            ->and($items[0]->unit_price_centavos)->toBe(1_000_00)
            ->and($items[1]->kind)->toBe(QuoteItemKind::Material)
            ->and($items[1]->quantity)->toBe(2)
            ->and($items[1]->unit_price_centavos)->toBe(250_50)
            ->and($items[1]->totalCentavos())->toBe(501_00);

        expect($quote->events->map(fn (QuoteEvent $event): QuoteEventType => $event->type)->all())
            ->toBe([QuoteEventType::Created]);
    });

    it('rounds the deposit half-up and never loses a centavo', function (string $price, int $percent, int $total, int $deposit, int $balance): void {
        $this->actingAs(plumber())
            ->post('/quotes', quoteForm(['deposit_percent' => (string) $percent, ...oneItem(['unit_price' => $price])]))
            ->assertSessionHasNoErrors();

        $quote = Quote::query()->sole();

        expect($quote->total_centavos)->toBe($total)
            ->and($quote->deposit_centavos)->toBe($deposit)
            ->and($quote->balance_centavos)->toBe($balance)
            ->and($quote->deposit_centavos + $quote->balance_centavos)->toBe($quote->total_centavos);
    })->with([
        'half of an odd centavo rounds up' => ['100.01', 50, 100_01, 50_01, 50_00],
        'exactly half a centavo rounds up' => ['0.50', 5, 50, 3, 47],
        'a third' => ['999.99', 33, 999_99, 330_00, 669_99],
        'one peso each' => ['2', 50, 2_00, 1_00, 1_00],
        'the largest quote' => ['1,000,000.00', 30, 1_000_000_00, 300_000_00, 700_000_00],
        'a peso sign and one decimal' => ['$1,234.5', 10, 1_234_50, 123_45, 1_111_05],
    ]);

    it('ignores any total the browser sends', function (): void {
        $this->actingAs(plumber())->post('/quotes', quoteForm([
            'total_centavos' => '1',
            'deposit_centavos' => '1',
            'balance_centavos' => '0',
            'status' => 'paid',
            'user_id' => '999',
        ]))->assertSessionHasNoErrors();

        $quote = Quote::query()->sole();

        expect($quote->total_centavos)->toBe(1_501_00)
            ->and($quote->deposit_centavos)->toBe(750_50)
            ->and($quote->status)->toBe(QuoteStatus::Draft);
    });

    it('stores a double submit of the same form once', function (): void {
        $worker = plumber();
        $form = quoteForm();

        $this->actingAs($worker)->post('/quotes', $form)->assertSessionHasNoErrors();
        $quote = Quote::query()->sole();

        $this->post('/quotes', $form)->assertRedirect("/quotes/{$quote->token}");

        expect(Quote::query()->count())->toBe(1)
            ->and(QuoteEvent::query()->count())->toBe(1);
    });

    it('stores two different forms as two quotes', function (): void {
        $this->actingAs(plumber());

        $this->post('/quotes', quoteForm());
        $this->post('/quotes', quoteForm());

        expect(Quote::query()->count())->toBe(2);
    });

    it('explains in Spanish what is wrong', function (array $overrides, string $field, string $message): void {
        $this->actingAs(plumber())
            ->from('/quotes/create')
            ->post('/quotes', quoteForm($overrides))
            ->assertRedirect('/quotes/create')
            ->assertSessionHasErrors([$field => $message]);

        expect(Quote::query()->count())->toBe(0);
    })->with([
        'no title' => [['title' => ''], 'title', 'El título es obligatorio.'],
        'no client name' => [['client_name' => ''], 'client_name', 'El nombre del cliente es obligatorio.'],
        'a short phone' => [['client_phone' => '33 9876'], 'client_phone', 'El teléfono del cliente debe tener 10 dígitos.'],
        'a validity in the past' => [['valid_until' => '2020-01-01'], 'valid_until', 'La vigencia no puede ser una fecha pasada.'],
        'a validity too far away' => [['valid_until' => '2099-01-01'], 'valid_until', 'La vigencia no puede ser de más de un año.'],
        'no deposit' => [['deposit_percent' => '0'], 'deposit_percent', 'El anticipo debe estar entre 1 y 99.'],
        'all of it as deposit' => [['deposit_percent' => '100'], 'deposit_percent', 'El anticipo debe estar entre 1 y 99.'],
        'a deposit with decimals' => [['deposit_percent' => '33.5'], 'deposit_percent', 'El anticipo debe ser un número entero.'],
        'no items' => [['items' => []], 'items', 'Agrega al menos un concepto.'],
        'an item without a description' => [oneItem(['description' => '']), 'items.0.description', 'El concepto es obligatorio.'],
        'an unknown kind' => [oneItem(['kind' => 'magia']), 'items.0.kind', 'El valor elegido para el tipo no es válido.'],
        'a quantity of zero' => [oneItem(['quantity' => '0']), 'items.0.quantity', 'La cantidad debe estar entre 1 y 9999.'],
        'a quantity with decimals' => [oneItem(['quantity' => '1.5']), 'items.0.quantity', 'La cantidad debe ser un número entero.'],
        'a price that is not an amount' => [oneItem(['unit_price' => 'mil pesos']), 'items.0.unit_price', 'Escribe el precio como una cantidad, por ejemplo 1,250.50.'],
        'a price with three decimals' => [oneItem(['unit_price' => '10.005']), 'items.0.unit_price', 'Escribe el precio como una cantidad, por ejemplo 1,250.50.'],
        'a negative price' => [oneItem(['unit_price' => '-5']), 'items.0.unit_price', 'Escribe el precio como una cantidad, por ejemplo 1,250.50.'],
        'a price of zero' => [oneItem(['unit_price' => '0']), 'items.0.unit_price', 'El precio debe ser mayor que cero.'],
        'a price above what CoDi accepts' => [oneItem(['unit_price' => '1,000,000.01']), 'items.0.unit_price', 'El precio no puede ser mayor que $1,000,000.00.'],
        'a total above what CoDi accepts' => [oneItem(['quantity' => '2', 'unit_price' => '600,000']), 'items', 'El total no puede ser mayor que $1,000,000.00.'],
        'a total too small to split' => [oneItem(['unit_price' => '0.01']), 'deposit_percent', 'Con este total y este porcentaje, el anticipo o el saldo quedarían en cero.'],
    ]);

    it('refuses a form without its token', function (): void {
        $this->actingAs(plumber())
            ->post('/quotes', quoteForm(['form_token' => 'not-a-ulid']))
            ->assertSessionHasErrors('form_token');

        expect(Quote::query()->count())->toBe(0);
    });

    it('gives the form back with what the worker typed', function (): void {
        $this->actingAs(plumber())
            ->from('/quotes/create')
            ->post('/quotes', quoteForm(['title' => '']));

        $this->get('/quotes/create')
            ->assertOk()
            ->assertSee('Mano de obra')
            ->assertSee('1,000.00')
            ->assertSee('value="María López"', escape: false);
    });

    it('starts from a lead of the same worker', function (): void {
        $worker = plumber();
        $lead = Lead::factory()->for($worker, 'worker')->create(['name' => 'María López', 'phone' => '3398765432']);

        $this->actingAs($worker)
            ->get("/quotes/create?lead={$lead->ulid}")
            ->assertOk()
            ->assertSee('value="María López"', escape: false)
            ->assertSee('value="3398765432"', escape: false);
    });

    it('never fills the form from another worker\'s lead', function (): void {
        $lead = Lead::factory()->for(plumber(), 'worker')->create(['name' => 'María López', 'phone' => '3398765432']);

        $this->actingAs(User::factory()->create())
            ->get("/quotes/create?lead={$lead->ulid}")
            ->assertOk()
            ->assertDontSee('María López')
            ->assertDontSee('3398765432');
    });
});

describe('the worker\'s quotes', function (): void {
    it('lists them newest first with a status in words', function (): void {
        $worker = plumber();
        Quote::factory()->for($worker, 'worker')->create(['title' => 'Primera', 'created_at' => now()->subDay()]);
        Quote::factory()->for($worker, 'worker')->sent()->create(['title' => 'Segunda', 'valid_until' => '2026-12-18']);

        $this->actingAs($worker)
            ->get('/quotes')
            ->assertOk()
            ->assertSeeInOrder(['Segunda', 'Enviada', 'Primera', 'Borrador'])
            ->assertSee('$1,500.00')
            ->assertSee('Vigente hasta 18 dic. 2026');
    });

    it('never lists another worker\'s quotes', function (): void {
        Quote::factory()->for(plumber(), 'worker')->create(['title' => 'Trabajo ajeno']);

        $this->actingAs(User::factory()->create())
            ->get('/quotes')
            ->assertOk()
            ->assertDontSee('Trabajo ajeno')
            ->assertSee('Todavía no tienes cotizaciones');
    });

    it('shows one quote with its items, totals and timeline', function (): void {
        $worker = plumber();
        $quote = Quote::factory()->for($worker, 'worker')->create([
            'client_name' => 'María López',
            'client_phone' => '3398765432',
            'notes' => 'Incluye garantía.',
        ]);
        $quote->record(QuoteEventType::Created);

        $this->actingAs($worker)
            ->get("/quotes/{$quote->token}")
            ->assertOk()
            ->assertSeeText('Reparación de fuga en baño')
            ->assertSeeText('Borrador')
            ->assertSeeText('María López')
            ->assertSeeText('33 •••• ••32')
            ->assertDontSeeText('3398765432')
            ->assertSeeText('1 × $1,000.00')
            ->assertSeeText('2 × $250.00')
            ->assertSeeText('$500.00')
            ->assertSeeText('$1,500.00')
            ->assertSeeText('Anticipo (50%)')
            ->assertSeeText('$750.00')
            ->assertSeeText('Incluye garantía.')
            ->assertSeeText('Creaste la cotización')
            ->assertSeeText('Enviar por WhatsApp')
            ->assertSee(url("/q/{$quote->token}"));
    });

    it('counts the quotes on the dashboard', function (): void {
        $worker = plumber();

        $this->actingAs($worker)->get('/dashboard')->assertSee('Arma tu primera cotización');

        Quote::factory()->count(2)->for($worker, 'worker')->create();

        $this->actingAs($worker)->get('/dashboard')->assertSee('Tienes 2 cotizaciones.');
    });

    it('escapes what the worker wrote', function (): void {
        $worker = plumber();
        $quote = Quote::factory()->for($worker, 'worker')->create([
            'title' => '<script>alert(1)</script>',
            'notes' => '<img src=x onerror=alert(1)>',
        ]);

        $this->actingAs($worker)
            ->get("/quotes/{$quote->token}")
            ->assertOk()
            ->assertDontSee('<script>alert(1)</script>', escape: false)
            ->assertDontSee('<img src=x', escape: false);
    });
});

describe('editing a quote', function (): void {
    it('shows the saved values in the form', function (): void {
        $worker = plumber();
        $quote = Quote::factory()->for($worker, 'worker')->create(['client_phone' => '3398765432']);

        $this->actingAs($worker)
            ->get("/quotes/{$quote->token}/edit")
            ->assertOk()
            ->assertSee('value="3398765432"', escape: false)
            ->assertSee('1000.00')
            ->assertSee('Tubo de cobre');
    });

    it('replaces the items and recomputes the totals', function (QuoteStatus $status): void {
        $worker = plumber();
        $quote = Quote::factory()->for($worker, 'worker')->create(['status' => $status]);

        $this->actingAs($worker)
            ->put("/quotes/{$quote->token}", quoteForm([
                'title' => 'Cambio de boiler',
                'deposit_percent' => '30',
                'items' => [['description' => 'Boiler de paso', 'kind' => 'material', 'quantity' => '1', 'unit_price' => '3,333.33']],
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect("/quotes/{$quote->token}");

        $quote->refresh();

        expect($quote->title)->toBe('Cambio de boiler')
            ->and($quote->status)->toBe($status)
            ->and($quote->items)->toHaveCount(1)
            ->and($quote->total_centavos)->toBe(3_333_33)
            ->and($quote->deposit_centavos)->toBe(1_000_00)
            ->and($quote->balance_centavos)->toBe(2_333_33)
            ->and($quote->events->last()?->type)->toBe(QuoteEventType::Updated);
    })->with([QuoteStatus::Draft, QuoteStatus::Sent]);

    it('refuses to change a quote the client already accepted', function (QuoteStatus $status): void {
        $worker = plumber();
        $quote = Quote::factory()->for($worker, 'worker')->create(['status' => $status]);

        $this->actingAs($worker)
            ->put("/quotes/{$quote->token}", quoteForm(['title' => 'Otro trabajo']))
            ->assertRedirect("/quotes/{$quote->token}")
            ->assertSessionHas('error', 'Esta cotización ya no se puede editar.');

        $this->actingAs($worker)
            ->get("/quotes/{$quote->token}/edit")
            ->assertRedirect("/quotes/{$quote->token}");

        $this->get("/quotes/{$quote->token}")->assertDontSee('Enviar por WhatsApp');

        expect($quote->refresh()->title)->toBe('Reparación de fuga en baño')
            ->and($quote->total_centavos)->toBe(1_500_00)
            ->and($quote->events)->toHaveCount(0);
    })->with([
        QuoteStatus::Accepted,
        QuoteStatus::DepositPaid,
        QuoteStatus::BalanceRequested,
        QuoteStatus::Paid,
        QuoteStatus::Cancelled,
        QuoteStatus::Expired,
    ]);

    it('keeps the quote unchanged when the form is invalid', function (): void {
        $worker = plumber();
        $quote = Quote::factory()->for($worker, 'worker')->create();

        $this->actingAs($worker)
            ->from("/quotes/{$quote->token}/edit")
            ->put("/quotes/{$quote->token}", quoteForm(['items' => []]))
            ->assertRedirect("/quotes/{$quote->token}/edit")
            ->assertSessionHasErrors('items');

        expect($quote->refresh()->items)->toHaveCount(2);
    });
});

describe('sending a quote', function (): void {
    it('marks the draft as sent and opens WhatsApp with the link', function (): void {
        $this->freezeTime();
        $worker = plumber();
        $quote = Quote::factory()->for($worker, 'worker')->create([
            'client_name' => 'María López',
            'client_phone' => '3398765432',
        ]);

        $response = $this->actingAs($worker)->post("/quotes/{$quote->token}/send")->assertRedirect();

        $location = (string) $response->headers->get('Location');
        $message = rawurldecode(Str::after($location, '?text='));

        expect($location)->toStartWith('https://wa.me/523398765432?text=')
            ->and($message)->toBe('Hola María López, te envío la cotización de "Reparación de fuga en baño" por $1,500.00. Ábrela y acéptala aquí: '.url("/q/{$quote->token}"));

        $quote->refresh();

        expect($quote->status)->toBe(QuoteStatus::Sent)
            ->and($quote->sent_at?->timestamp)->toBe(now()->timestamp)
            ->and($quote->events->sole()->type)->toBe(QuoteEventType::Sent);
    });

    it('sends again without a second transition', function (): void {
        $worker = plumber();
        $quote = Quote::factory()->for($worker, 'worker')->create();

        $this->actingAs($worker)->post("/quotes/{$quote->token}/send")->assertRedirect();
        $sentAt = $quote->refresh()->sent_at;

        $this->travel(5)->minutes();

        expect((string) $this->post("/quotes/{$quote->token}/send")->headers->get('Location'))->toStartWith('https://wa.me/');

        $quote->refresh();

        expect($quote->status)->toBe(QuoteStatus::Sent)
            ->and($quote->sent_at?->equalTo($sentAt))->toBeTrue()
            ->and($quote->events)->toHaveCount(1);
    });

    it('refuses to send a quote that is past its validity', function (): void {
        $worker = plumber();
        $quote = Quote::factory()->for($worker, 'worker')->pastValidity()->create();

        $this->actingAs($worker)
            ->post("/quotes/{$quote->token}/send")
            ->assertRedirect("/quotes/{$quote->token}")
            ->assertSessionHas('error', 'La vigencia ya pasó. Edita la cotización y elige una nueva fecha antes de enviarla.');

        expect($quote->refresh()->status)->toBe(QuoteStatus::Draft);

        $this->get("/quotes/{$quote->token}")->assertSee('Ya venció');
    });

    it('counts the validity in the time of central Mexico', function (): void {
        // 03:00 UTC on December 5 is still 21:00 on December 4 in central Mexico.
        $this->travelTo('2026-12-05 03:00:00');

        $worker = plumber();
        $quote = Quote::factory()->for($worker, 'worker')->create(['valid_until' => '2026-12-04']);

        $this->actingAs($worker)->post("/quotes/{$quote->token}/send");

        expect($quote->refresh()->status)->toBe(QuoteStatus::Sent);

        $this->travelTo('2026-12-05 06:00:00');

        expect($quote->refresh()->validityHasPassed())->toBeTrue();
    });

    it('refuses to send a quote that is closed or already accepted', function (QuoteStatus $status): void {
        $worker = plumber();
        $quote = Quote::factory()->for($worker, 'worker')->create(['status' => $status]);

        $this->actingAs($worker)
            ->post("/quotes/{$quote->token}/send")
            ->assertRedirect("/quotes/{$quote->token}")
            ->assertSessionHas('error', 'Esta cotización ya no se puede enviar.');

        expect($quote->refresh()->status)->toBe($status);
    })->with([QuoteStatus::Accepted, QuoteStatus::Paid, QuoteStatus::Cancelled, QuoteStatus::Expired]);
});

describe('cancelling a quote', function (): void {
    it('cancels a quote nobody has paid', function (QuoteStatus $status): void {
        $worker = plumber();
        $quote = Quote::factory()->for($worker, 'worker')->create(['status' => $status]);

        $this->actingAs($worker)
            ->post("/quotes/{$quote->token}/cancel")
            ->assertRedirect("/quotes/{$quote->token}");

        $quote->refresh();

        expect($quote->status)->toBe(QuoteStatus::Cancelled)
            ->and($quote->cancelled_at)->not->toBeNull()
            ->and($quote->events->sole()->type)->toBe(QuoteEventType::Cancelled);

        $this->get("/quotes/{$quote->token}")
            ->assertSee('Cancelada')
            ->assertDontSee('Enviar por WhatsApp')
            ->assertDontSee('Cancelar esta cotización');
    })->with([QuoteStatus::Draft, QuoteStatus::Sent, QuoteStatus::Accepted]);

    it('changes nothing when cancelled twice', function (): void {
        $worker = plumber();
        $quote = Quote::factory()->for($worker, 'worker')->create();

        $this->actingAs($worker)->post("/quotes/{$quote->token}/cancel");
        $this->post("/quotes/{$quote->token}/cancel")->assertSessionMissing('error');

        expect($quote->refresh()->events)->toHaveCount(1);
    });

    it('refuses once money has been paid', function (QuoteStatus $status): void {
        $worker = plumber();
        $quote = Quote::factory()->for($worker, 'worker')->create(['status' => $status]);

        $this->actingAs($worker)
            ->post("/quotes/{$quote->token}/cancel")
            ->assertSessionHas('error', 'Esta cotización ya no se puede cancelar.');

        expect($quote->refresh()->status)->toBe($status);
    })->with([QuoteStatus::DepositPaid, QuoteStatus::BalanceRequested, QuoteStatus::Paid, QuoteStatus::Expired]);
});

describe('who may touch a quote', function (): void {
    it('sends a guest to sign in', function (string $method, string $uri): void {
        $quote = Quote::factory()->create();

        $this->{$method}(str_replace('{token}', $quote->token, $uri))->assertRedirect('/login');
    })->with([
        ['get', '/quotes'],
        ['get', '/quotes/create'],
        ['post', '/quotes'],
        ['get', '/quotes/{token}'],
        ['get', '/quotes/{token}/edit'],
        ['put', '/quotes/{token}'],
        ['post', '/quotes/{token}/send'],
        ['post', '/quotes/{token}/cancel'],
        ['post', '/quotes/{token}/request-balance'],
        ['get', '/quotes/{token}/status'],
    ]);

    it('answers 404 to another worker', function (string $method, string $uri): void {
        $quote = Quote::factory()->for(plumber(), 'worker')->create();

        $this->actingAs(User::factory()->create())
            ->{$method}(str_replace('{token}', $quote->token, $uri), quoteForm())
            ->assertNotFound();

        $quote->refresh();

        expect($quote->status)->toBe(QuoteStatus::Draft)
            ->and($quote->title)->toBe('Reparación de fuga en baño')
            ->and($quote->events)->toHaveCount(0);
    })->with([
        ['get', '/quotes/{token}'],
        ['get', '/quotes/{token}/edit'],
        ['put', '/quotes/{token}'],
        ['post', '/quotes/{token}/send'],
        ['post', '/quotes/{token}/cancel'],
        ['post', '/quotes/{token}/request-balance'],
        ['get', '/quotes/{token}/status'],
    ]);

    it('answers 404 for a token that does not exist', function (string $token): void {
        $quote = Quote::factory()->for($worker = plumber(), 'worker')->create();

        $this->actingAs($worker)
            ->get('/quotes/'.str_replace('{id}', (string) $quote->id, $token))
            ->assertNotFound();
    })->with(['{id}', 'abc', '01ARZ3NDEKTSV4RRFFQ69G5FAV']);

    it('sends a worker who has not onboarded to do it first', function (): void {
        $this->actingAs(User::factory()->notOnboarded()->create())
            ->get('/quotes')
            ->assertRedirect('/onboarding');
    });
});

describe('the timeline', function (): void {
    it('cannot be changed', function (): void {
        $event = Quote::factory()->create()->record(QuoteEventType::Created);

        $event->type = QuoteEventType::Cancelled;

        expect(fn () => $event->save())->toThrow(LogicException::class);
        expect($event->fresh()?->type)->toBe(QuoteEventType::Created);
    });

    it('cannot be deleted', function (): void {
        $event = Quote::factory()->create()->record(QuoteEventType::Created);

        expect(fn () => $event->delete())->toThrow(LogicException::class);
        expect(QuoteEvent::query()->count())->toBe(1);
    });

    it('names every state, kind and event in Spanish', function (): void {
        foreach ([...QuoteStatus::cases(), ...QuoteItemKind::cases(), ...QuoteEventType::cases()] as $case) {
            expect($case->label())->not->toContain('quotes.')->not->toBe('');
        }
    });
});

it('deletes the quotes with the account', function (): void {
    $worker = plumber();
    $quote = Quote::factory()->for($worker, 'worker')->create();
    $quote->record(QuoteEventType::Created);

    $this->actingAs($worker)->delete('/profile', ['password' => 'password'])->assertRedirect('/');

    expect(Quote::query()->count())->toBe(0);
});

<?php

declare(strict_types=1);

use App\Events\LeadReceived;
use App\Listeners\SendLeadReceivedEmail;
use App\Mail\LeadReceivedMail;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Events\CallQueuedListener;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

function leadData(array $overrides = []): array
{
    return [
        'name' => 'María López',
        'phone' => '33 9876 5432',
        'message' => 'Tengo una fuga en el baño. ¿Puedes venir el sábado?',
        'privacy' => '1',
        ...$overrides,
    ];
}

describe('asking for a quote', function (): void {
    it('stores the request and emails the worker', function (): void {
        Mail::fake();
        $worker = plumber();

        $this->post('/t/juan-plomero/solicitudes', leadData())
            ->assertSessionHasNoErrors()
            ->assertRedirect('/t/juan-plomero#pedir-cotizacion');

        $lead = Lead::query()->sole();

        expect($lead->user_id)->toBe($worker->id)
            ->and($lead->name)->toBe('María López')
            ->and($lead->phone)->toBe('3398765432')
            ->and($lead->message)->toBe('Tengo una fuga en el baño. ¿Puedes venir el sábado?')
            ->and($lead->privacy_accepted_at)->not->toBeNull()
            ->and($lead->notified_at)->not->toBeNull()
            ->and($lead->ulid)->toHaveLength(26);

        Mail::assertSent(LeadReceivedMail::class, fn (LeadReceivedMail $mail): bool => $mail->hasTo('juan@example.com'));
        Mail::assertSentCount(1);
    });

    it('thanks the visitor on the worker\'s page', function (): void {
        Mail::fake();
        plumber();

        $this->followingRedirects()
            ->post('/t/juan-plomero/solicitudes', leadData())
            ->assertOk()
            ->assertSee('Juan Pérez recibió tu solicitud');
    });

    it('writes an email with a masked phone and no message', function (): void {
        $lead = Lead::factory()->for(plumber(), 'worker')->create([
            'name' => 'María López',
            'phone' => '3398765432',
            'message' => 'Tengo una fuga en el baño.',
        ]);

        $mail = new LeadReceivedMail($lead);

        $mail->assertHasSubject('Nueva solicitud de cotización de María López');
        $mail->assertSeeInHtml('María López');
        $mail->assertSeeInHtml('33 •••• ••32');
        $mail->assertSeeInHtml(route('leads.show', $lead));
        $mail->assertDontSeeInHtml('3398765432');
        $mail->assertDontSeeInHtml('9876');
        $mail->assertDontSeeInHtml('fuga');
        $mail->assertDontSeeInText('3398765432');
        $mail->assertDontSeeInText('fuga');
    });

    it('explains in Spanish what is wrong', function (array $overrides, string $field, string $message): void {
        Mail::fake();
        plumber();

        $this->post('/t/juan-plomero/solicitudes', leadData($overrides))
            ->assertRedirect('/t/juan-plomero#pedir-cotizacion')
            ->assertSessionHasErrors([$field => $message]);

        expect(Lead::query()->count())->toBe(0);
        Mail::assertNothingSent();
    })->with([
        'no name' => [['name' => ''], 'name', 'El nombre es obligatorio.'],
        'a name with a link' => [['name' => '[premio](http://evil.test)'], 'name', 'Escribe tu nombre solo con letras.'],
        'a name with markup' => [['name' => '<b>María</b>'], 'name', 'Escribe tu nombre solo con letras.'],
        'a name that is too long' => [['name' => str_repeat('a', 81)], 'name', 'El nombre no debe tener más de 80 caracteres.'],
        'no phone' => [['phone' => ''], 'phone', 'El teléfono es obligatorio.'],
        'a short phone' => [['phone' => '33 9876'], 'phone', 'El teléfono debe tener 10 dígitos.'],
        'letters in the phone' => [['phone' => 'mi teléfono'], 'phone', 'El teléfono debe tener 10 dígitos.'],
        'no message' => [['message' => ''], 'message', 'El mensaje es obligatorio.'],
        'a message that is too long' => [['message' => str_repeat('a', 1001)], 'message', 'El mensaje no debe tener más de 1000 caracteres.'],
        'no consent' => [['privacy' => ''], 'privacy', 'Debes aceptar el aviso de privacidad.'],
    ]);

    it('accepts names as people write them', function (string $name): void {
        Mail::fake();
        plumber();

        $this->post('/t/juan-plomero/solicitudes', leadData(['name' => $name]))->assertSessionHasNoErrors();

        expect(Lead::query()->sole()->name)->toBe(trim((string) preg_replace('/\s+/', ' ', $name)));
    })->with(['José Ángel Núñez', "María O'Farrill", 'Ana-Sofía  de la O', 'Ma. Guadalupe']);

    it('stores a double submit once and sends one email', function (): void {
        Mail::fake();
        plumber();

        $this->post('/t/juan-plomero/solicitudes', leadData())->assertSessionHasNoErrors();
        $this->post('/t/juan-plomero/solicitudes', leadData())
            ->assertSessionHasNoErrors()
            ->assertRedirect('/t/juan-plomero#pedir-cotizacion');

        expect(Lead::query()->count())->toBe(1);
        Mail::assertSentCount(1);
    });

    it('stores a different request from the same person', function (): void {
        Mail::fake();
        plumber();

        $this->post('/t/juan-plomero/solicitudes', leadData());
        $this->post('/t/juan-plomero/solicitudes', leadData(['message' => 'También necesito cambiar una llave.']));

        expect(Lead::query()->count())->toBe(2);
    });

    it('accepts the same request again after a while', function (): void {
        Mail::fake();
        plumber();

        $this->post('/t/juan-plomero/solicitudes', leadData());
        $this->travel(11)->minutes();
        $this->post('/t/juan-plomero/solicitudes', leadData());

        expect(Lead::query()->count())->toBe(2);
    });

    it('answers 404 for an unknown worker', function (): void {
        $this->post('/t/nadie/solicitudes', leadData())->assertNotFound();

        expect(Lead::query()->count())->toBe(0);
    });

    it('is rate-limited per worker', function (): void {
        Mail::fake();
        plumber();

        foreach (range(1, 3) as $attempt) {
            $this->post('/t/juan-plomero/solicitudes', leadData(['message' => "Solicitud {$attempt}"]))->assertRedirect();
        }

        $this->post('/t/juan-plomero/solicitudes', leadData(['message' => 'Solicitud 4']))->assertTooManyRequests();

        expect(Lead::query()->count())->toBe(3);
    });

    it('needs a CSRF token', function (): void {
        plumber();

        $this->get('/t/juan-plomero')->assertSee('name="_token"', escape: false);
    });
});

describe('telling the worker', function (): void {
    it('queues the email and carries only the id of the lead', function (): void {
        Queue::fake();
        plumber();

        $this->post('/t/juan-plomero/solicitudes', leadData());

        $lead = Lead::query()->sole();

        expect(new SendLeadReceivedEmail)->toBeInstanceOf(ShouldQueue::class);

        Queue::assertPushed(
            CallQueuedListener::class,
            fn (CallQueuedListener $job): bool => $job->class === SendLeadReceivedEmail::class
                && ! str_contains(serialize($job), '3398765432')
                && ! str_contains(serialize($job), 'María')
                && ! str_contains(serialize($job), 'fuga'),
        );

        expect(serialize(new LeadReceived($lead->id)))->not->toContain('3398765432');
    });

    it('sends one email when the job runs twice', function (): void {
        Mail::fake();
        $lead = Lead::factory()->for(plumber(), 'worker')->create();

        (new SendLeadReceivedEmail)->handle(new LeadReceived($lead->id));
        (new SendLeadReceivedEmail)->handle(new LeadReceived($lead->id));

        Mail::assertSentCount(1);
    });

    it('does not write to an address nobody verified, and still keeps the request', function (): void {
        Mail::fake();
        plumber(['email_verified_at' => null]);

        $this->post('/t/juan-plomero/solicitudes', leadData())->assertSessionHasNoErrors();

        Mail::assertNothingSent();

        expect(Lead::query()->sole()->notified_at)->toBeNull();
    });

    it('lets the retry send when the mail server fails', function (): void {
        $lead = Lead::factory()->for(plumber(), 'worker')->create();

        Mail::shouldReceive('to')->once()->andThrow(new RuntimeException('mail server down'));

        expect(fn () => (new SendLeadReceivedEmail)->handle(new LeadReceived($lead->id)))
            ->toThrow(RuntimeException::class);

        expect($lead->refresh()->notified_at)->toBeNull();
    });

    it('ignores a lead that no longer exists', function (): void {
        Mail::fake();

        (new SendLeadReceivedEmail)->handle(new LeadReceived(999));

        Mail::assertNothingSent();
    });

    it('never logs the visitor\'s phone', function (): void {
        Mail::fake();
        Log::spy();
        plumber();

        $this->post('/t/juan-plomero/solicitudes', leadData());

        Log::shouldNotHaveReceived('info');
        Log::shouldNotHaveReceived('debug');
        Log::shouldNotHaveReceived('warning');
        Log::shouldNotHaveReceived('error');
    });
});

describe('the worker\'s list', function (): void {
    it('sends a guest to sign in', function (): void {
        $lead = Lead::factory()->create();

        $this->get('/leads')->assertRedirect('/login');
        $this->get("/leads/{$lead->ulid}")->assertRedirect('/login');
    });

    it('shows a worker their requests, newest first, with the phone masked', function (): void {
        // A fixed day: the first request is a day older than it, and the second
        // was made an hour before it, whatever today's date is.
        $this->travelTo('2026-12-04 00:00:00');

        $worker = plumber();
        Lead::factory()->for($worker, 'worker')->create(['name' => 'Primera Persona', 'created_at' => now()->subDay()]);
        Lead::factory()->for($worker, 'worker')->create([
            'name' => 'María López',
            'phone' => '3398765432',
            'message' => 'Tengo una fuga en el baño.',
            'created_at' => '2026-12-03 23:05:00',
        ]);

        $response = $this->actingAs($worker)->get('/leads')->assertOk();

        $response->assertSeeInOrder(['María López', 'Primera Persona'])
            ->assertSeeText('33 •••• ••32')
            ->assertSeeText('Tengo una fuga en el baño.')
            ->assertSeeText('3 dic. 2026, 17:05')
            ->assertDontSeeText('3398765432')
            ->assertSee('https://wa.me/523398765432')
            ->assertSee('tel:+523398765432');
    });

    it('never lists another worker\'s requests', function (): void {
        Lead::factory()->for(plumber(), 'worker')->create(['name' => 'María López']);

        $this->actingAs(User::factory()->create())
            ->get('/leads')
            ->assertOk()
            ->assertDontSee('María López')
            ->assertSee('Todavía nadie te ha pedido una cotización');
    });

    it('opens a request for its worker', function (): void {
        $worker = plumber();
        $lead = Lead::factory()->for($worker, 'worker')->create(['name' => 'María López']);

        $this->actingAs($worker)
            ->get("/leads/{$lead->ulid}")
            ->assertOk()
            ->assertSee('Solicitud de María López');
    });

    it('answers 404 to another worker', function (): void {
        $lead = Lead::factory()->for(plumber(), 'worker')->create();

        $this->actingAs(User::factory()->create())
            ->get("/leads/{$lead->ulid}")
            ->assertNotFound();
    });

    it('answers 404 for an id that is not a ULID', function (string $id): void {
        $lead = Lead::factory()->for($worker = plumber(), 'worker')->create();

        $this->actingAs($worker)
            ->get('/leads/'.str_replace('{id}', (string) $lead->id, $id))
            ->assertNotFound();
    })->with(['{id}', 'abc', '01ARZ3NDEKTSV4RRFFQ69G5FAV']);

    it('escapes what the visitor wrote', function (): void {
        $worker = plumber();
        Lead::factory()->for($worker, 'worker')->create(['message' => '<img src=x onerror=alert(1)>']);

        $this->actingAs($worker)
            ->get('/leads')
            ->assertOk()
            ->assertDontSee('<img src=x', escape: false);
    });

    it('counts the requests on the dashboard', function (): void {
        $worker = plumber();

        $this->actingAs($worker)->get('/dashboard')->assertSee('Todavía nadie te ha pedido una cotización');

        Lead::factory()->count(2)->for($worker, 'worker')->create();

        $this->actingAs($worker)->get('/dashboard')->assertSee('Tienes 2 solicitudes.');
    });

    it('deletes the requests with the account', function (): void {
        $worker = plumber();
        Lead::factory()->count(2)->for($worker, 'worker')->create();

        $this->actingAs($worker)->delete('/profile', ['password' => 'password'])->assertRedirect('/');

        expect(Lead::query()->count())->toBe(0);
    });
});

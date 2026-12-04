<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\CreateQuote;
use App\Actions\SendQuote;
use App\Data\QuoteData;
use App\Data\QuoteItemData;
use App\Enums\QuoteItemKind;
use App\Enums\Trade;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Creates the demo worker, once, and a sample quote that is ready for its
 * client, through the same actions the app uses.
 *
 * The worker gets a random password that is printed once and stored hashed.
 * No Pey account is connected here: a key never comes from a command line or
 * a setting. The demo worker connects one in "Cobros con CoDi", like anyone.
 */
#[Signature('jale:demo-seed
    {--phone=5500000000 : A phone of 10 digits for the demo worker and their client. The default is not a real number}')]
#[Description('Create the demo worker, once, and a sample quote ready for the client')]
final class DemoSeed extends Command
{
    public const EMAIL = 'demo@jale.test';

    public const SLUG = 'jale-demo';

    public function handle(CreateQuote $createQuote, SendQuote $sendQuote): int
    {
        $phone = $this->option('phone');

        if (! is_string($phone) || preg_match('/^\d{10}$/D', $phone) !== 1) {
            $this->error('The phone must have 10 digits.');

            return self::FAILURE;
        }

        $worker = User::query()->where('email', self::EMAIL)->first();
        $password = null;

        if ($worker === null) {
            $password = Str::password(20, symbols: false);

            $worker = new User([
                'name' => 'Juan Pérez (demo)',
                'email' => self::EMAIL,
                'password' => $password,
                'phone' => $phone,
                'trade' => Trade::Plumbing,
                'zone' => 'Iztapalapa, CDMX',
                'slug' => self::SLUG,
                'bio' => 'Fugas, instalaciones y boilers. Cuenta de demostración.',
            ]);
            $worker->email_verified_at = now();
            $worker->save();
        }

        $quote = $createQuote->handle($worker, new QuoteData(
            title: 'Reparación de fuga en baño',
            clientName: 'María López',
            clientPhone: $phone,
            notes: 'Incluye revisión de la instalación. Garantía de 30 días.',
            validUntil: now('America/Mexico_City')->addDays(15)->toDateString(),
            depositPercent: 50,
            items: [
                new QuoteItemData('Mano de obra', QuoteItemKind::Labor, 1, 900_00),
                new QuoteItemData('Tubo de cobre de 1/2"', QuoteItemKind::Material, 2, 180_00),
                new QuoteItemData('Llave de paso', QuoteItemKind::Material, 1, 240_00),
            ],
        ), (string) Str::uuid());

        if ($quote === null) {
            $this->error('The sample quote could not be created.');

            return self::FAILURE;
        }

        // Marked as sent without opening WhatsApp, so that its link works.
        $quote = $sendQuote->handle($quote);

        $this->info('Demo worker: '.self::EMAIL);
        $this->line($password === null
            ? 'Password: the one printed when the worker was created.'
            : 'Password (shown only now): '.$password);
        $this->line('Public page: '.url('/t/'.$worker->slug));
        $this->line('Sample quote, as the worker: '.route('quotes.show', $quote));
        $this->line('Sample quote, as the client: '.$quote->publicUrl());

        if (! $worker->canCharge()) {
            $this->warn('No Pey account is connected. Sign in and connect one in "Cobros con CoDi" before the client pays.');
        }

        return self::SUCCESS;
    }
}

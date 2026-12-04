{{-- The fields of a quote, for a new one and for an edit. Expects $quote,
     $items (the editor rows) and $kinds. The totals shown while typing are a
     preview: the server computes the real ones when saving. --}}
@php
    $itemErrors = collect($errors->get('items.*'))
        ->mapWithKeys(fn (array $messages, string $key): array => [substr($key, 6) => $messages[0] ?? ''])
        ->all();
@endphp

<div>
    <x-input-label for="title" value="¿Qué trabajo es?" />
    <x-text-input id="title" name="title" type="text" class="mt-1 block w-full" :value="old('title', $quote->title)" required maxlength="120" autocomplete="off" placeholder="Reparación de fuga en baño" />
    <x-input-error :messages="$errors->get('title')" class="mt-2" />
</div>

<fieldset class="space-y-4">
    <legend class="text-base font-semibold text-gray-900">Cliente</legend>

    <div>
        <x-input-label for="client_name" value="Nombre del cliente" />
        <x-text-input id="client_name" name="client_name" type="text" class="mt-1 block w-full" :value="old('client_name', $quote->client_name)" required maxlength="80" autocomplete="off" />
        <x-input-error :messages="$errors->get('client_name')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="client_phone" value="Su WhatsApp (10 dígitos)" />
        <x-text-input id="client_phone" name="client_phone" type="tel" inputmode="numeric" class="mt-1 block w-full" :value="old('client_phone', $quote->client_phone)" required autocomplete="off" />
        <x-input-error :messages="$errors->get('client_phone')" class="mt-2" />
    </div>
</fieldset>

<fieldset
    x-data="quoteEditor"
    data-items="{{ json_encode($items) }}"
    data-errors="{{ json_encode($itemErrors) }}"
    data-deposit-percent="{{ old('deposit_percent', $quote->deposit_percent) }}"
    class="space-y-4"
>
    <legend class="text-base font-semibold text-gray-900">Conceptos</legend>

    <x-input-error :messages="$errors->get('items')" />

    <template x-for="(item, index) in items" :key="item.key">
        <div class="space-y-3 rounded-md border border-gray-300 p-3">
            <div>
                <label :for="id(index, 'description')" class="block text-sm font-medium text-gray-700">Concepto</label>
                <input type="text" :id="id(index, 'description')" :name="name(index, 'description')" x-model="item.description" required maxlength="160" autocomplete="off" class="min-h-[44px] mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                <p x-show="error(index, 'description')" x-text="error(index, 'description')" class="mt-1 text-sm text-red-600"></p>
            </div>

            <div>
                <label :for="id(index, 'kind')" class="block text-sm font-medium text-gray-700">Tipo</label>
                <select :id="id(index, 'kind')" :name="name(index, 'kind')" x-model="item.kind" required autocomplete="off" class="min-h-[44px] mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                    @foreach ($kinds as $kind)
                        <option value="{{ $kind->value }}">{{ $kind->label() }}</option>
                    @endforeach
                </select>
                <p x-show="error(index, 'kind')" x-text="error(index, 'kind')" class="mt-1 text-sm text-red-600"></p>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label :for="id(index, 'quantity')" class="block text-sm font-medium text-gray-700">Cantidad</label>
                    <input type="text" inputmode="numeric" :id="id(index, 'quantity')" :name="name(index, 'quantity')" x-model="item.quantity" required autocomplete="off" class="min-h-[44px] mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                    <p x-show="error(index, 'quantity')" x-text="error(index, 'quantity')" class="mt-1 text-sm text-red-600"></p>
                </div>

                <div>
                    <label :for="id(index, 'unit_price')" class="block text-sm font-medium text-gray-700">Precio c/u ($)</label>
                    <input type="text" inputmode="decimal" :id="id(index, 'unit_price')" :name="name(index, 'unit_price')" x-model="item.unit_price" required autocomplete="off" placeholder="0.00" class="min-h-[44px] mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                    <p x-show="error(index, 'unit_price')" x-text="error(index, 'unit_price')" class="mt-1 text-sm text-red-600"></p>
                </div>
            </div>

            <div class="flex items-center justify-between">
                <p class="text-sm text-gray-700">Importe: <span class="font-semibold" x-text="format(lineTotal(item))"></span></p>

                <button type="button" x-on:click="remove(index)" class="min-h-[44px] px-2 text-sm font-medium text-red-700 underline">
                    Quitar
                </button>
            </div>
        </div>
    </template>

    <button type="button" x-on:click="add()" x-show="items.length < {{ \App\Models\Quote::MAX_ITEMS }}" class="flex min-h-[44px] w-full items-center justify-center rounded-md border border-dashed border-gray-400 bg-white px-4 py-3 text-sm font-semibold text-gray-700 hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2">
        + Agregar concepto
    </button>

    <div>
        <x-input-label for="deposit_percent" value="Anticipo (%)" />
        <x-text-input id="deposit_percent" name="deposit_percent" type="text" inputmode="numeric" class="mt-1 block w-full" x-model="depositPercent" :value="old('deposit_percent', $quote->deposit_percent)" required autocomplete="off" />
        <p class="mt-1 text-xs text-gray-600">Lo que el cliente paga al aceptar. El resto es el saldo, al terminar.</p>
        <x-input-error :messages="$errors->get('deposit_percent')" class="mt-2" />
    </div>

    <dl class="space-y-1 rounded-md bg-gray-50 p-3 text-sm text-gray-800" aria-live="polite">
        <div class="flex justify-between">
            <dt>Total</dt>
            <dd class="font-semibold" x-text="format(total())"></dd>
        </div>
        <div class="flex justify-between">
            <dt>Anticipo</dt>
            <dd x-text="format(deposit())"></dd>
        </div>
        <div class="flex justify-between">
            <dt>Saldo</dt>
            <dd x-text="format(balance())"></dd>
        </div>
    </dl>
</fieldset>

<div>
    <x-input-label for="valid_until" value="Vigente hasta" />
    <x-text-input id="valid_until" name="valid_until" type="date" class="mt-1 block w-full" :value="old('valid_until', $quote->valid_until?->toDateString())" required min="{{ \App\Support\LocalTime::today() }}" autocomplete="off" />
    <x-input-error :messages="$errors->get('valid_until')" class="mt-2" />
</div>

<div>
    <x-input-label for="notes" value="Notas para el cliente (opcional)" />
    <textarea id="notes" name="notes" rows="3" maxlength="1000" autocomplete="off" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500" placeholder="Incluye garantía de 30 días.">{{ old('notes', $quote->notes) }}</textarea>
    <x-input-error :messages="$errors->get('notes')" class="mt-2" />
</div>

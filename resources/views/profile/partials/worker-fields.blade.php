{{-- The fields of a worker's public profile. Used when onboarding and when
     editing the profile. Expects $user, $trades and, optionally, $suggestedSlug. --}}
<div>
    <x-input-label for="trade" value="¿A qué te dedicas?" />
    <select id="trade" name="trade" required autocomplete="off" class="min-h-[44px] mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
        <option value="" disabled @selected(old('trade', $user->trade?->value) === null)>Elige tu oficio</option>
        @foreach ($trades as $trade)
            <option value="{{ $trade->value }}" @selected(old('trade', $user->trade?->value) === $trade->value)>{{ $trade->label() }}</option>
        @endforeach
    </select>
    <x-input-error :messages="$errors->get('trade')" class="mt-2" />
</div>

<div>
    <x-input-label for="zone" value="¿En qué zona trabajas?" />
    <x-text-input id="zone" name="zone" type="text" class="mt-1 block w-full" :value="old('zone', $user->zone)" required maxlength="80" autocomplete="address-level2" placeholder="Iztapalapa, CDMX" />
    <x-input-error :messages="$errors->get('zone')" class="mt-2" />
</div>

<div>
    <x-input-label for="phone" value="Tu teléfono (10 dígitos)" />
    <x-text-input id="phone" name="phone" type="tel" inputmode="numeric" class="mt-1 block w-full" :value="old('phone', $user->phone)" required autocomplete="tel-national" />
    <p class="mt-1 text-xs text-gray-600">No se muestra en tu página pública.</p>
    <x-input-error :messages="$errors->get('phone')" class="mt-2" />
</div>

<div>
    <x-input-label for="slug" value="El enlace de tu página" />
    <p id="slug-prefix" class="mt-1 break-all text-xs text-gray-600">{{ url('/t') }}/</p>
    <x-text-input id="slug" name="slug" type="text" class="mt-1 block w-full" :value="old('slug', $user->slug ?? ($suggestedSlug ?? ''))" required minlength="3" maxlength="{{ \App\Models\User::SLUG_MAX_LENGTH }}" autocomplete="off" autocapitalize="none" spellcheck="false" aria-describedby="slug-prefix slug-hint" />
    <p id="slug-hint" class="mt-1 text-xs text-gray-600">Minúsculas, números y guiones. Es el enlace que compartes con tus clientes.</p>
    <x-input-error :messages="$errors->get('slug')" class="mt-2" />
</div>

<div>
    <x-input-label for="bio" value="Cuéntales qué haces (opcional)" />
    <textarea id="bio" name="bio" rows="3" maxlength="280" autocomplete="off" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">{{ old('bio', $user->bio) }}</textarea>
    <x-input-error :messages="$errors->get('bio')" class="mt-2" />
</div>

<section>
    <header>
        <h2 class="text-lg font-medium text-gray-900">Tu página pública</h2>

        <p class="mt-1 text-sm text-gray-600">
            Lo que ven tus clientes cuando abren tu enlace. Si cambias el enlace, el anterior deja de funcionar.
        </p>
    </header>

    <form method="post" action="{{ route('profile.worker.update') }}" class="mt-6 space-y-6">
        @csrf
        @method('put')

        @include('profile.partials.worker-fields')

        <div class="flex items-center gap-4">
            <x-primary-button>{{ __('Save') }}</x-primary-button>

            @if (session('status') === 'worker-profile-updated')
                <p role="status" class="text-sm text-gray-600">✓ {{ __('Saved.') }}</p>
            @endif
        </div>
    </form>
</section>

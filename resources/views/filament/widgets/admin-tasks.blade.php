{{-- The panel's stylesheet holds only Filament's own classes, so the layout is set here. --}}
<x-filament-widgets::widget>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,320px),1fr));gap:1.5rem;align-items:start">
        <x-filament::section icon="heroicon-o-bell-alert" heading="Needs your attention">
            @forelse ($tasks as [$title, $text, $button, $url])
                <div style="display:flex;flex-wrap:wrap;gap:.75rem;justify-content:space-between;align-items:center;{{ $loop->first ? '' : 'margin-top:1rem;padding-top:1rem;border-top:1px solid rgba(128,128,128,.2);' }}">
                    <div style="flex:1 1 200px">
                        <div style="font-weight:600">{{ $title }}</div>
                        <div class="text-sm text-gray-500 dark:text-gray-400">{{ $text }}</div>
                    </div>
                    <x-filament::button tag="a" :href="$url" color="gray" size="sm">{{ $button }}</x-filament::button>
                </div>
            @empty
                <div style="font-weight:600">All clear</div>
                <div class="text-sm text-gray-500 dark:text-gray-400">Nothing needs your attention.</div>
            @endforelse
        </x-filament::section>

        <x-filament::section icon="heroicon-o-bolt" heading="Quick links">
            <div style="display:grid;gap:.75rem">
                <x-filament::button tag="a" :href="\App\Filament\Resources\UserResource::getUrl('create')" icon="heroicon-m-user-plus">Add a user</x-filament::button>
                <x-filament::button tag="a" :href="\App\Filament\Resources\UserResource::getUrl('index')" color="gray" icon="heroicon-m-users">Manage users and MFA</x-filament::button>
                <x-filament::button tag="a" :href="route('home')" color="gray" icon="heroicon-m-briefcase">Open the case system</x-filament::button>
            </div>
        </x-filament::section>
    </div>
</x-filament-widgets::widget>

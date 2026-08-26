<x-filament-panels::page>
    <form wire:submit="enregistrer">
        {{ $this->form }}

        <div class="mt-6 flex justify-end">
            <x-filament::button type="submit">
                Enregistrer la configuration
            </x-filament::button>
        </div>
    </form>
</x-filament-panels::page>

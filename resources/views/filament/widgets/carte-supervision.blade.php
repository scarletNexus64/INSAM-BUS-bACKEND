<x-filament-widgets::widget>
    <x-filament::section>
        <x-slot name="heading">
            Supervision de la flotte en temps réel
        </x-slot>

        <x-slot name="description">
            Position des bus, statut de leur tour et taux d’occupation. Actualisation automatique.
        </x-slot>

        @php
            $bus = $this->getBus();
            $arrets = $this->getArrets();
            $centre = $this->getCentre();
        @endphp

        {{--
            Leaflet et le script de la carte sont enregistrés comme assets du panel
            (voir AdminPanelProvider) : un widget chargé en différé ne voit pas ses
            @push('scripts') atteindre la page.
        --}}

        @if (empty($bus))
            <div class="py-10 text-center text-sm text-gray-500">
                Aucun bus ne remonte de position pour le moment.
            </div>
        @else
            <div
                wire:ignore
                x-data="carteSupervision(@js($bus), @js($arrets), @js($centre))"
                x-init="init()"
                class="overflow-hidden rounded-xl border border-gray-200"
            >
                {{-- La hauteur est réduite sur tablette et téléphone (voir insam-admin.css). --}}
                <div
                    x-ref="carte"
                    class="insam-carte"
                    style="height: 460px; width: 100%; z-index: 0;"
                ></div>
            </div>

            {{-- Les positions changent à chaque sondage : on repousse les marqueurs
                 sans reconstruire la carte. --}}
            <div
                x-data
                x-effect="$dispatch('bus-mis-a-jour', { bus: @js($bus) })"
                class="hidden"
            ></div>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>

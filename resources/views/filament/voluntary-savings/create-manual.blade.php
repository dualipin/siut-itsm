<x-filament-panels::page>
    <form wire:submit="submit" class="space-y-6">
        {{ $this->form }}

        <div class="flex flex-wrap items-center justify-end gap-3">
            <x-filament::button
                type="button"
                wire:click="submit(true)"
                wire:loading.attr="disabled"
                wire:target="submit"
                color="gray"
                outlined
                icon="heroicon-m-plus-circle"
            >
                <span wire:loading.remove wire:target="submit">Guardar y registrar otro</span>
                <span wire:loading wire:target="submit">Guardando...</span>
            </x-filament::button>

            <x-filament::button
                type="submit"
                wire:loading.attr="disabled"
                wire:target="submit"
                icon="heroicon-m-check"
            >
                <span wire:loading.remove wire:target="submit">Guardar inscripción</span>
                <span wire:loading wire:target="submit">Guardando...</span>
            </x-filament::button>
        </div>
    </form>
</x-filament-panels::page>

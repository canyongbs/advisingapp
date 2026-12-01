@php
    $archivedTooltip = 'This organization is archived.';
@endphp

<span class="inline-flex items-center gap-x-1.5 align-middle">
    <span tabindex="0" x-tooltip="{ content: @js($archivedTooltip), theme: $store.theme }">
        <x-filament::icon icon="heroicon-m-archive-box" class="h-4 w-4 text-gray-400 dark:text-gray-500" />
        <span class="fi-sr-only">{{ $archivedTooltip }}</span>
    </span>
    <span>{{ $name }}</span>
</span>

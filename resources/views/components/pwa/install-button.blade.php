{{--
    "Install app" control. Stays hidden until the install script (x-pwa.install,
    included by both layouts) reveals it, and hides again once the app is installed.

    <x-pwa.install-button class="block" />   full-width button (login page)
    <x-pwa.install-button class="sm" />      compact button (dashboard heading)
    <x-pwa.install-button variant="menu" />  row for the user dropdown
--}}
@props(['variant' => 'button'])

@php
    $icon = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true">'
        . '<path d="M12 3v12m0 0 4-4m-4 4-4-4" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>'
        . '<path opacity=".6" d="M4 17v1a3 3 0 0 0 3 3h10a3 3 0 0 0 3-3v-1" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>'
        . '</svg>';
@endphp

@if ($variant === 'menu')
    <li data-pwa-install style="display:none" class="border-t border-white-light dark:border-white-light/10">
        <a href="javascript:;" class="flex items-center gap-2 px-4 py-3 hover:text-primary">
            {!! $icon !!}
            Install app
        </a>
    </li>
@else
    <button type="button" data-pwa-install style="display:none" {{ $attributes->merge(['class' => 'pwa-btn']) }}>
        {!! $icon !!}
        <span>Install app</span>
    </button>
@endif

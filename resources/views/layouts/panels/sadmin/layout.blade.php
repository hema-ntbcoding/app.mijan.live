@props(['userRole', 'pageTitle'])

<x-dashboard-shell>

    <x-slot:sidebarLogo>
        @include('layouts.panels.shared._sidebarLogo', ['userRole' => $userRole])
    </x-slot:sidebarLogo>

    <x-slot:sidebarMenu>
        @include('layouts.panels.' . $userRole . '._sidebarMenu', ['userRole' => $userRole])
    </x-slot:sidebarMenu>

    <x-slot:sidebarFooter>
        @include('layouts.panels.shared._sidebarFooter', ['userRole' => $userRole])
    </x-slot:sidebarFooter>

    <x-slot:header>
        @include('layouts.panels.shared._header', ['userRole' => $userRole, 'pageTitle' => $pageTitle])
    </x-slot:header>

    <div class="w-full relative">
        <div id="dropdown-portal" class="absolute inset-0 z-950 pointer-events-none"></div>
        {{ $slot }}

        {{-- Profile drawers will be wired here after the auth step --}}
    </div>

</x-dashboard-shell>

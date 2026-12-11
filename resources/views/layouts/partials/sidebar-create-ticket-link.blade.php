<a
    href="{{ route('tickets.create') }}"
    class="sidebar-link"
    @if(request()->routeIs('tickets.create')) aria-current="page" @endif
    :class="{ 'lg:justify-center lg:px-0': $store.sidebar.collapsed }"
    :title="$store.sidebar.collapsed ? 'Buat Tiket Baru' : ''"
>
    <div class="sidebar-link-icon" aria-hidden="true">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
        </svg>
    </div>
    <span class="whitespace-nowrap transition-opacity duration-200" x-show="!$store.sidebar.collapsed || $store.sidebar.mobileOpen" x-transition>
        Buat Tiket Baru
    </span>
</a>

<x-app-layout>
    <x-slot name="header">
        <h1 class="text-base font-bold tracking-tight text-slate-900 sm:text-xl">Notifikasi</h1>
    </x-slot>

    <div data-ajax-poll="notifications-list" class="mx-auto max-w-3xl space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <nav aria-label="Filter notifikasi" class="flex items-center gap-0.5 rounded-xl border border-slate-200 bg-white p-1">
                <a href="{{ route('notifications.index') }}" @if($filter === 'all') aria-current="page" @endif class="inline-flex min-h-9 items-center rounded-lg px-2.5 text-xs font-semibold focus-visible:outline focus-visible:outline-2 focus-visible:outline-[#1E40AF] {{ $filter === 'all' ? 'bg-blue-100/70 text-[#1E40AF]' : 'text-slate-600 hover:bg-slate-50' }}">Semua</a>
                <a href="{{ route('notifications.index', ['filter' => 'unread']) }}" @if($filter === 'unread') aria-current="page" @endif class="inline-flex min-h-9 items-center gap-1.5 rounded-lg px-2.5 text-xs font-semibold focus-visible:outline focus-visible:outline-2 focus-visible:outline-[#1E40AF] {{ $filter === 'unread' ? 'bg-blue-100/70 text-[#1E40AF]' : 'text-slate-600 hover:bg-slate-50' }}">
                    Belum dibaca
                    @if($unreadCount > 0)
                        <span class="min-w-5 rounded-full bg-white px-1.5 py-0.5 text-center text-[10px] leading-tight text-[#1E40AF] ring-1 ring-blue-100 tabular-nums">{{ $unreadCount > 99 ? '99+' : $unreadCount }}</span>
                    @endif
                </a>
            </nav>

            @if($unreadCount > 0)
                <form method="POST" action="{{ route('notifications.read-all') }}">
                    @csrf
                    <button type="submit" class="inline-flex min-h-11 items-center gap-1.5 rounded-lg px-2 text-xs font-semibold text-[#1E40AF] transition-colors hover:bg-blue-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-[#1E40AF]">
                        <svg class="size-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m3 12 4 4 9-9m-3 8 2 2 6-7" />
                        </svg>
                        <span>Tandai semua<span class="sr-only sm:not-sr-only"> dibaca</span></span>
                    </button>
                </form>
            @endif
        </div>

        <div class="divide-y divide-slate-100 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
            @forelse($notifications as $notification)
                @php
                    $unread = $notification->read_at === null;
                    $iconPath = match ($notification->data['event'] ?? null) {
                        'discussion_added' => 'M8 10h8m-8 4h5m8-3a8 8 0 01-8 8H9l-5 2v-5a8 8 0 118 3',
                        'progress_added' => 'M4 20h16M7 16v-4m5 4V8m5 8V4',
                        'approval_delegated' => 'M5 8h14m-4-4 4 4-4 4m4 4H5m4-4-4 4 4 4',
                        'meeting_invited' => 'M7 3v4m10-4v4M4 9h16M5 5h14a1 1 0 011 1v13a1 1 0 01-1 1H5a1 1 0 01-1-1V6a1 1 0 011-1z',
                        default => 'M9 17h6m-6 0H4l1.5-1.5A2 2 0 006 14V10a6 6 0 0112 0v4a2 2 0 00.5 1.5L20 17h-5m-6 0v1a3 3 0 006 0v-1',
                    };
                @endphp

                <form method="POST" action="{{ route('notifications.read', $notification) }}">
                    @csrf
                    <button type="submit" class="group flex w-full items-start gap-2.5 px-3 py-3 text-left transition-colors hover:bg-blue-50 focus-visible:outline focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-[#1E40AF] sm:gap-3 sm:px-4 {{ $unread ? 'bg-blue-50/70' : 'bg-white' }}">
                        <span class="relative flex size-8 shrink-0 items-center justify-center rounded-lg {{ $unread ? 'bg-blue-100 text-[#1E40AF]' : 'bg-slate-100 text-slate-600' }}">
                            <svg class="size-[17px]" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="{{ $iconPath }}" />
                            </svg>
                            @if($unread)
                                <span class="absolute -right-0.5 -top-0.5 size-2 rounded-full bg-[#1E40AF] ring-2 ring-white" aria-hidden="true"></span>
                                <span class="sr-only">Belum dibaca.</span>
                            @endif
                        </span>

                        <span class="min-w-0 flex-1">
                            <span class="flex flex-col items-start gap-y-0.5 sm:flex-row sm:flex-wrap sm:items-baseline sm:justify-between sm:gap-x-2">
                                <span class="min-w-0 break-words text-sm leading-snug {{ $unread ? 'font-semibold text-slate-950' : 'font-medium text-slate-800' }}">{{ $notification->data['title'] ?? 'Pembaruan tiket' }}</span>
                                <time class="shrink-0 text-[11px] leading-tight text-slate-500" datetime="{{ $notification->created_at->toIso8601String() }}">{{ $notification->created_at->locale('id')->diffForHumans() }}</time>
                            </span>
                            @if(filled($notification->data['message'] ?? null))
                                <span class="mt-0.5 line-clamp-2 break-words text-xs leading-relaxed text-slate-600">{{ $notification->data['message'] }}</span>
                            @endif
                            @if(filled($notification->data['ticket_number'] ?? null))
                                <span class="mt-1 block truncate text-[11px] text-slate-500 tabular-nums">{{ $notification->data['ticket_number'] }}@if(filled($notification->data['ticket_title'] ?? null)) &middot; {{ $notification->data['ticket_title'] }}@endif</span>
                            @endif
                        </span>

                        <svg class="mt-2 size-3.5 shrink-0 text-slate-400 group-hover:text-[#1E40AF]" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="m9 5 7 7-7 7" />
                        </svg>
                    </button>
                </form>
            @empty
                <div class="flex min-h-24 items-center gap-3 px-4 py-5 sm:px-5">
                    <span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-slate-100 text-slate-600">
                        <svg class="size-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M9 18h6m-6 0H4l1.5-1.5A2 2 0 006 15v-4a6 6 0 1112 0v4a2 2 0 00.5 1.5L20 18h-5m-6 0v1a3 3 0 006 0v-1" />
                        </svg>
                    </span>
                    <p class="text-sm font-medium text-slate-700">{{ $filter === 'unread' ? 'Semua notifikasi sudah dibaca' : 'Belum ada notifikasi' }}</p>
                </div>
            @endforelse

            @if($notifications->hasPages())
                <div class="bg-slate-50/50 px-3.5 py-3 sm:px-4">
                    {{ $notifications->links() }}
                </div>
            @endif
        </div>
    </div>
</x-app-layout>

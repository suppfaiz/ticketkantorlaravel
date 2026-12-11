@props(['tickets', 'count', 'overdue' => 0])

@php $firstTicket = $count > 0 ? $tickets->first() : null; @endphp

<div data-ajax-poll="dashboard-actions">
    @if($firstTicket || $overdue > 0)
        <section class="mb-4 grid overflow-hidden rounded-2xl border border-red-200/80 bg-white shadow-sm lg:grid-cols-[17rem_minmax(0,1fr)]" aria-labelledby="dashboard-actions-title">
            <div class="flex min-w-0 items-center justify-between gap-2.5 border-b border-red-100 bg-linear-to-br from-red-100/70 to-red-50/40 px-3 py-3 sm:px-4 lg:border-r lg:border-b-0">
                <div class="flex min-w-0 items-center gap-2.5">
                    <span class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-red-700 text-white shadow-xs">
                        <svg class="size-4.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                        </svg>
                    </span>
                    <div class="min-w-0">
                        <h2 id="dashboard-actions-title" class="text-sm font-semibold leading-snug text-red-950">Perlu tindakan Anda</h2>
                        @if($firstTicket)
                            <p class="mt-0.5 text-xs font-medium leading-tight text-red-800 tabular-nums">{{ $count }} menunggu</p>
                        @endif
                    </div>
                </div>

                @if($firstTicket && $count > 1)
                    <a href="{{ route('tickets.index') }}" class="inline-flex min-h-9 shrink-0 items-center rounded-md whitespace-nowrap text-xs font-semibold text-red-800 underline-offset-4 hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-red-700">
                        Daftar tiket
                    </a>
                @endif
            </div>

            <div class="flex min-w-0 flex-col divide-y divide-red-100">
                @if($overdue > 0)
                    <a href="{{ route('tickets.index', ['overdue' => 1]) }}" class="group flex min-h-14 flex-1 items-center gap-2.5 px-3.5 py-2 transition-colors hover:bg-red-50/60 focus-visible:outline focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-red-700 sm:px-4">
                        <span class="flex size-7 shrink-0 items-center justify-center rounded-lg bg-red-50 text-red-700">
                            <svg class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 9v3.75m0 3.75h.008v.008H12v-.008zm8.485-.75l-6.928-12a1.8 1.8 0 00-3.114 0l-6.928 12A1.8 1.8 0 005.072 19.5h13.856a1.8 1.8 0 001.557-2.7z" />
                            </svg>
                        </span>
                        <span class="min-w-0 flex-1 text-sm font-medium leading-snug text-red-900">{{ $overdue }} tiket melewati target</span>
                        <span class="sr-only text-xs font-semibold text-red-800 sm:not-sr-only">Tinjau tiket</span>
                        <svg class="size-4 shrink-0 text-red-600 group-hover:text-red-800" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 5l7 7-7 7" />
                        </svg>
                    </a>
                @endif

                @foreach($tickets as $ticket)
                    <a href="{{ route('tickets.show', $ticket) }}" class="group flex min-h-16 flex-1 items-center gap-3 px-3.5 py-2.5 transition-colors hover:bg-red-50/60 focus-visible:outline focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-red-700 sm:px-4">
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-sm font-semibold leading-snug text-slate-900 group-hover:text-red-900" title="{{ $ticket->title }}">{{ $ticket->title }}</span>
                            <span class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-[11px] leading-snug text-slate-600">
                                <span class="font-medium tabular-nums">{{ $ticket->ticket_number }}</span>
                                <span class="rounded-md bg-red-50 px-1.5 py-0.5 font-medium text-red-800">{{ $ticket->status }}</span>
                            </span>
                        </span>
                        <span class="inline-flex size-9 shrink-0 items-center justify-center gap-1.5 rounded-lg bg-red-50 text-xs font-semibold text-red-800 ring-1 ring-red-100 transition-colors group-hover:bg-red-100 sm:w-auto sm:px-3">
                            <span class="sr-only sm:not-sr-only">Buka tiket</span>
                            <svg class="size-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M5 12h14m-6-6 6 6-6 6" />
                            </svg>
                        </span>
                    </a>
                @endforeach
            </div>
        </section>
    @endif
</div>

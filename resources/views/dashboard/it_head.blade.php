<x-app-layout>
    <x-slot name="header">
        <h1 class="text-base font-bold tracking-tight text-slate-900 sm:text-xl">
            <span class="sm:hidden">Dashboard IT</span>
            <span class="hidden sm:inline">{{ auth()->user()->isAdmin() ? 'Dashboard Admin IT' : 'Dashboard Kepala Bagian IT' }}</span>
        </h1>
    </x-slot>

    <x-action-queue :tickets="$actionTickets" :count="$actionCount" :overdue="$counts['overdue'] ?? 0" />

    <div data-ajax-poll="dashboard-list">
        @if($actionableTickets->isNotEmpty())
            <section class="mb-4 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs" aria-labelledby="it-review-title">
                <div class="flex min-h-11 items-center gap-2 px-3.5 sm:px-4">
                    <h2 id="it-review-title" class="text-sm font-semibold text-slate-900">Antrean peninjauan</h2>
                    <span class="min-w-5 rounded-full bg-blue-50 px-1.5 py-0.5 text-center text-[11px] font-semibold leading-tight text-[#1E40AF] tabular-nums">{{ $actionableTickets->total() }}</span>
                </div>

                <div class="divide-y divide-slate-100 border-t border-slate-100 lg:hidden">
                    @foreach($actionableTickets as $ticket)
                        <x-mobile-ticket-card :ticket="$ticket" :embedded="true" />
                    @endforeach
                </div>

                <div class="hidden overflow-x-auto border-t border-slate-100 lg:block">
                    <table class="min-w-full divide-y divide-slate-100">
                        <thead class="bg-slate-50 text-slate-600">
                            <tr>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-semibold">Tiket</th>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-semibold">Pemohon &amp; atasan</th>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-semibold">Prioritas</th>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-semibold">Status</th>
                                <th scope="col" class="px-6 py-3 text-right text-xs font-semibold">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-slate-100">
                            @foreach($actionableTickets as $ticket)
                                <tr class="hover:bg-slate-50/80 transition-colors">
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="flex items-center gap-3.5">
                                            <div class="w-7 h-7 rounded-lg bg-slate-100 border border-slate-200 text-slate-700 inline-flex items-center justify-center tabular-nums text-xs font-semibold shrink-0">
                                                {{ $actionableTickets->total() - (($actionableTickets->firstItem() ?? 1) - 1) - $loop->index }}
                                            </div>
                                            <div class="min-w-0">
                                                <a href="{{ route('tickets.show', $ticket) }}" class="text-sm font-semibold text-slate-900 hover:text-[#1E40AF] transition-colors block max-w-xs truncate leading-snug">
                                                    {{ $ticket->title }}
                                                </a>
                                                <span class="text-xs tabular-nums text-slate-500 block mt-0.5">
                                                    {{ $ticket->ticket_number }}
                                                </span>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-xs text-slate-600">
                                        <div class="font-semibold text-slate-800">{{ $ticket->requesterDisplayName() }}</div>
                                        <div class="text-xs text-slate-400">Atasan: {{ $ticket->supervisor?->name ?? '-' }}</div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <x-ticket-priority-badge :priority="$ticket->priority" />
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <x-ticket-status-badge :status="$ticket->status" />
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-right text-xs">
                                        <a href="{{ route('tickets.show', $ticket) }}" class="inline-flex items-center gap-1 font-semibold text-white bg-[#1E40AF] hover:bg-[#1D4ED8] px-3 py-1.5 rounded-lg shadow-xs transition-colors">
                                            @if($ticket->status === \App\Models\Ticket::STATUS_WAITING_MAJOR_MEETING)
                                                <span>Setting Rapat</span>
                                            @elseif($ticket->status === \App\Models\Ticket::STATUS_WAITING_MINUTES_APPROVAL)
                                                <span>Verifikasi Notulensi</span>
                                            @else
                                                <span>Proses</span>
                                            @endif
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                                            </svg>
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if($actionableTickets->hasPages())
                    <div class="px-6 py-3 border-t border-slate-100 bg-slate-50/50">
                        {{ $actionableTickets->links() }}
                    </div>
                @endif
            </section>
        @endif
    </div>

    <section data-ajax-poll="dashboard-kpis" class="mb-3 grid grid-cols-2 divide-x divide-slate-100 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs" aria-label="Ringkasan tiket">
        <div class="flex min-h-12 items-center gap-2 px-3 py-2 sm:px-4">
            <span class="text-lg font-bold leading-none text-[#1E40AF] tabular-nums">{{ $counts['active_development'] }}</span>
            <span class="text-xs font-medium leading-tight text-slate-600">Dalam pengerjaan</span>
        </div>
        <a href="{{ route('tickets.index', ['status' => \App\Models\Ticket::STATUS_COMPLETED]) }}" class="group flex min-h-12 items-center gap-2 px-3 py-2 transition-colors hover:bg-blue-50 focus-visible:outline focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-[#1E40AF] sm:px-4">
            <span class="text-lg font-bold leading-none text-[#1E40AF] tabular-nums">{{ $counts['completed'] }}</span>
            <span class="text-xs font-medium text-slate-600">Selesai</span>
            <svg class="ml-auto size-3.5 shrink-0 text-slate-400 group-hover:text-[#1E40AF]" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 5l7 7-7 7" />
            </svg>
        </a>
    </section>

    <details class="group/statistics overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
        <summary class="flex min-h-12 cursor-pointer list-none items-center justify-between gap-2 px-3.5 py-2 text-xs font-semibold text-[#1E40AF] hover:bg-slate-50 focus-visible:outline focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-[#1E40AF] sm:px-4 [&::-webkit-details-marker]:hidden">
            Lihat statistik tiket
            <svg class="size-4 shrink-0 transition-transform group-open/statistics:rotate-180" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m6 9 6 6 6-6" />
            </svg>
        </summary>
        <div data-ajax-poll="dashboard-statistics" class="space-y-3 border-t border-slate-100 bg-slate-50/60 p-3.5 sm:p-4">
            <div class="flex flex-wrap gap-x-5 gap-y-2 text-xs text-slate-600">
                <a href="{{ route('tickets.index', ['status' => \App\Models\Ticket::STATUS_WAITING_IT_HEAD]) }}" class="font-medium text-[#1E40AF] hover:underline">Perlu klasifikasi ({{ $counts['waiting_it_head'] }})</a>
                <span>Rapat Major ({{ $counts['waiting_meeting'] }})</span>
            </div>

            @php
                $totalCatTickets = max(1, ($categoryStats ?? collect())->sum('total'));
                $totalDeptTickets = max(1, ($departmentStats ?? collect())->sum('tickets_count'));
            @endphp
            <div class="grid grid-cols-1 gap-3 lg:grid-cols-3 lg:gap-4">
                <!-- Card 1: Distribusi per Kategori Request -->
                <div class="rounded-xl border border-slate-200 bg-white p-3.5 shadow-xs sm:p-4">
                    <div class="mb-3 flex items-center justify-between gap-2">
                        <h2 class="text-sm font-semibold text-slate-900">Tiket per kategori</h2>
                        <span class="shrink-0 text-xs tabular-nums text-slate-500">{{ ($categoryStats ?? collect())->sum('total') }} tiket</span>
                    </div>
                    <div class="space-y-3 text-xs">
                        @forelse(($categoryStats ?? []) as $stat)
                            @php
                                $pct = round(($stat->total / $totalCatTickets) * 100);
                            @endphp
                            <div>
                                <div class="flex items-center justify-between mb-1">
                                    <a href="{{ route('tickets.index', ['category' => $stat->category]) }}" class="font-semibold text-slate-800 hover:text-[#1E40AF]">
                                        {{ $stat->category }}
                                    </a>
                                    <span class="tabular-nums font-bold text-slate-700">{{ $stat->total }} <span class="text-slate-400 font-normal">({{ $pct }}%)</span></span>
                                </div>
                                <div class="w-full h-1.5 bg-slate-100 rounded-full overflow-hidden">
                                    <div class="h-full bg-[#1E40AF] rounded-full" style="width: {{ max(4, $pct) }}%"></div>
                                </div>
                            </div>
                        @empty
                            <div class="text-slate-400 py-4 text-center">Belum ada data kategori tiket.</div>
                        @endforelse
                    </div>
                </div>

                <!-- Card 2: Distribusi per Divisi Pemohon -->
                <div class="rounded-xl border border-slate-200 bg-white p-3.5 shadow-xs sm:p-4">
                    <div class="mb-3 flex items-center justify-between gap-2">
                        <h2 class="text-sm font-semibold text-slate-900">Tiket per divisi</h2>
                        <span class="shrink-0 text-xs tabular-nums text-slate-500">{{ ($departmentStats ?? collect())->count() }} divisi</span>
                    </div>
                    <div class="space-y-3 text-xs">
                        @forelse(($departmentStats ?? []) as $dept)
                            @php
                                $pct = round(($dept->tickets_count / $totalDeptTickets) * 100);
                            @endphp
                            <div>
                                <div class="flex items-center justify-between mb-1">
                                    <span class="font-semibold text-slate-800 truncate pr-2">{{ $dept->name }}</span>
                                    <span class="tabular-nums font-bold text-slate-700 shrink-0">{{ $dept->tickets_count }} tiket</span>
                                </div>
                                <div class="w-full h-1.5 bg-slate-100 rounded-full overflow-hidden">
                                    <div class="h-full rounded-full bg-[#1E40AF]" style="width: {{ $dept->tickets_count > 0 ? max(4, $pct) : 0 }}%"></div>
                                </div>
                            </div>
                        @empty
                            <div class="text-slate-400 py-4 text-center">Belum ada data divisi.</div>
                        @endforelse
                    </div>
                </div>

                <!-- Card 3: Beban Kerja Teknisi IT -->
                <div class="rounded-xl border border-slate-200 bg-white p-3.5 shadow-xs sm:p-4">
                    <div class="mb-3 flex items-center justify-between gap-2">
                        <h2 class="text-sm font-semibold text-slate-900">Beban kerja teknisi</h2>
                        <span class="shrink-0 text-xs tabular-nums text-slate-500">{{ ($developerWorkloads ?? collect())->count() }} teknisi</span>
                    </div>
                    <div class="divide-y divide-slate-100 text-xs">
                        @forelse(($developerWorkloads ?? []) as $dev)
                            <div class="py-2.5 first:pt-0 last:pb-0 flex items-center justify-between gap-2">
                                <div class="min-w-0">
                                    <div class="font-semibold text-slate-900 truncate">{{ $dev->name }}</div>
                                    <div class="text-[11px] text-slate-400 truncate">{{ $dev->email }}</div>
                                </div>
                                <div class="flex items-center gap-2 shrink-0 tabular-nums">
                                    @php($activeWork = $dev->active_count + $dev->active_collaboration_count)
                                    <span class="px-2 py-0.5 rounded-md font-semibold {{ $activeWork > 0 ? 'bg-amber-50 text-amber-800 border border-amber-200/70' : 'bg-slate-100 text-slate-500' }}">
                                        {{ $activeWork }} aktif
                                    </span>
                                    <span class="px-2 py-0.5 rounded-md font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200/70">
                                        {{ $dev->completed_count + $dev->completed_collaboration_count }} selesai
                                    </span>
                                </div>
                            </div>
                        @empty
                            <div class="text-slate-400 py-4 text-center">Belum ada teknisi IT terdaftar.</div>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>
    </details>
</x-app-layout>

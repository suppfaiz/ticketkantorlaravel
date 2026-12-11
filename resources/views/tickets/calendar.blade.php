<x-app-layout>
    @php
        $viewMode = request('view') === 'gantt' ? 'gantt' : 'calendar';
        $calendarQuery = array_merge(request()->query(), ['month' => $currentMonth->format('Y-m'), 'view' => $viewMode]);
        $prevMonth = $currentMonth->copy()->subMonth()->format('Y-m');
        $nextMonth = $currentMonth->copy()->addMonth()->format('Y-m');
        $thisMonth = now()->format('Y-m');

        $monthNames = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];
        $dayShortNames = [
            1 => 'Sen', 2 => 'Sel', 3 => 'Rab', 4 => 'Kam',
            5 => 'Jum', 6 => 'Sab', 0 => 'Min',
        ];

        $monthTitle = ($monthNames[(int) $currentMonth->format('n')] ?? $currentMonth->format('F')) . ' ' . $currentMonth->format('Y');
        $daysInMonth = $currentMonth->daysInMonth;
        $startOfMonth = $currentMonth->copy()->startOfMonth();
        $endOfMonth = $currentMonth->copy()->endOfMonth();

        // Build 7-column monthly calendar grid (Monday .. Sunday)
        $firstDayOfGrid = $startOfMonth->copy()->startOfWeek(\Carbon\Carbon::MONDAY);
        $lastDayOfGrid = $endOfMonth->copy()->endOfWeek(\Carbon\Carbon::SUNDAY);

        $calendarDays = [];
        $cursor = $firstDayOfGrid->copy();
        while ($cursor->lte($lastDayOfGrid)) {
            $calendarDays[] = $cursor->copy();
            $cursor->addDay();
        }

        // Build array of days 1..N for the Gantt Chart header
        $monthDays = [];
        for ($d = 1; $d <= $daysInMonth; $d++) {
            $monthDays[$d] = $currentMonth->copy()->day($d);
        }

        $totalCount = $ganttTickets->count();
        $overdueCount = $ganttTickets->where('state', 'overdue')->count();
        $canManageTimeline = auth()->user()->isItHead() || auth()->user()->isAdmin();
    @endphp

    <x-slot name="header">
        <div class="flex items-center justify-between gap-2 sm:gap-4 py-1">
            <div>
                <h1 class="text-base sm:text-xl font-bold text-slate-900 tracking-tight">Kalender tiket</h1>
            </div>
            <div class="flex items-center gap-2 shrink-0">
                <a href="{{ route('tickets.index') }}" class="btn-secondary text-xs py-1.5 px-3">
                    Daftar tiket
                </a>
            </div>
        </div>
    </x-slot>

    <div
        x-data="{
            editingTicket: {
                number: '',
                title: '',
                target_completion_at: '',
                assigned_to: '',
                actionUrl: ''
            },
            openTimelineModal(data) {
                this.editingTicket = data;
                $dispatch('open-modal', 'modal-calendar-set-timeline');
            }
        }"
        class="space-y-4 sm:space-y-5"
    >
        <div class="space-y-2.5 rounded-xl border border-slate-200 bg-white px-3 py-2.5 shadow-xs sm:px-4">
            <div class="flex flex-wrap items-center justify-between gap-2.5">
                <div class="flex min-w-0 items-center gap-1" aria-label="Pilih bulan">
                    <a
                        href="{{ route('tickets.calendar', array_merge($calendarQuery, ['month' => $prevMonth])) }}"
                        class="inline-flex size-10 shrink-0 items-center justify-center rounded-lg text-slate-600 transition-colors hover:bg-blue-50 hover:text-[#1E40AF] focus-visible:outline focus-visible:outline-2 focus-visible:outline-[#1E40AF]"
                        aria-label="Bulan sebelumnya"
                    >
                        <svg class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
                        </svg>
                    </a>
                    <span class="min-w-[8rem] text-center text-sm font-semibold text-slate-900">
                        {{ $monthTitle }}
                    </span>
                    <a
                        href="{{ route('tickets.calendar', array_merge($calendarQuery, ['month' => $nextMonth])) }}"
                        class="inline-flex size-10 shrink-0 items-center justify-center rounded-lg text-slate-600 transition-colors hover:bg-blue-50 hover:text-[#1E40AF] focus-visible:outline focus-visible:outline-2 focus-visible:outline-[#1E40AF]"
                        aria-label="Bulan berikutnya"
                    >
                        <svg class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                        </svg>
                    </a>
                </div>

                @if($currentMonth->format('Y-m') !== $thisMonth)
                    <a
                        href="{{ route('tickets.calendar', array_merge($calendarQuery, ['month' => $thisMonth])) }}"
                        class="inline-flex min-h-10 items-center rounded-lg px-2 text-xs font-semibold text-[#1E40AF] hover:bg-blue-50"
                    >
                        Bulan ini
                    </a>
                @endif

                <nav aria-label="Tampilan jadwal" class="inline-flex items-center gap-0.5 rounded-xl bg-slate-100 p-1">
                    @foreach(['calendar' => 'Kalender', 'gantt' => 'Linimasa'] as $mode => $label)
                        <a href="{{ route('tickets.calendar', array_merge($calendarQuery, ['view' => $mode])) }}" @if($viewMode === $mode) aria-current="page" @endif class="inline-flex min-h-9 items-center rounded-lg px-3 text-xs font-semibold focus-visible:outline focus-visible:outline-2 focus-visible:outline-[#1E40AF] {{ $viewMode === $mode ? 'bg-white text-[#1E40AF] shadow-xs' : 'text-slate-600 hover:text-slate-900' }}">
                            {{ $label }}
                        </a>
                    @endforeach
                </nav>
            </div>

            <form method="GET" action="{{ route('tickets.calendar') }}" class="flex flex-wrap items-center gap-2 border-t border-slate-100 pt-2.5">
                <input type="hidden" name="month" value="{{ $currentMonth->format('Y-m') }}">
                <input type="hidden" name="view" value="{{ $viewMode }}">
                @if(request()->filled('category'))
                    <input type="hidden" name="category" value="{{ request('category') }}">
                @endif

                <select name="event_type" aria-label="Filter jadwal tiket" onchange="this.form.submit()" class="min-h-10 max-w-full rounded-lg border-slate-200 bg-white py-1.5 text-xs text-slate-700 focus:border-blue-500 focus:ring-blue-500">
                    <option value="">Semua Tiket ({{ $totalCount }})</option>
                    <option value="target" {{ request('event_type') === 'target' ? 'selected' : '' }}>Sudah Ada Target</option>
                    <option value="overdue" {{ request('event_type') === 'overdue' ? 'selected' : '' }}>Melewati Target ({{ $overdueCount }})</option>
                </select>

                @if($canManageTimeline)
                    <select name="assigned_to" aria-label="Filter teknisi" onchange="this.form.submit()" class="min-h-10 max-w-full rounded-lg border-slate-200 bg-white py-1.5 text-xs text-slate-700 focus:border-blue-500 focus:ring-blue-500">
                        <option value="">Semua Teknisi</option>
                        @foreach($itDevelopers as $dev)
                            <option value="{{ $dev->id }}" {{ (string) request('assigned_to') === (string) $dev->id ? 'selected' : '' }}>
                                {{ $dev->name }}
                            </option>
                        @endforeach
                    </select>
                @endif

                @if(request()->filled('event_type') || request()->filled('assigned_to') || request()->filled('category'))
                    <a href="{{ route('tickets.calendar', ['month' => $currentMonth->format('Y-m'), 'view' => $viewMode]) }}" class="inline-flex min-h-10 items-center px-2 text-xs font-medium text-[#1E40AF] hover:underline">
                        Reset
                    </a>
                @endif
            </form>
        </div>

        @if($viewMode === 'gantt')
        <div class="bg-white rounded-xl border border-slate-200 shadow-2xs overflow-hidden">
            @if($ganttTickets->isEmpty())
                <div class="py-14 px-4 text-center">
                    <p class="text-sm font-semibold text-slate-700">Belum ada tiket pada periode {{ $monthTitle }}</p>
                    <p class="text-xs text-slate-400 mt-1">Pilih bulan lain menggunakan navigasi di atas.</p>
                </div>
            @else
                <!-- Desktop Gantt Table -->
                <div class="hidden sm:block overflow-x-auto">
                    <div class="min-w-[1100px]">
                        <!-- Header Row -->
                        <div class="flex border-b border-slate-200 bg-slate-50/70">
                            <div class="w-72 shrink-0 px-4 py-2.5 border-r border-slate-200 flex items-center justify-between text-[11px] font-semibold text-slate-500 uppercase tracking-wider bg-slate-50 sticky left-0 z-10">
                                <span>Tiket</span>
                                <span>Target</span>
                            </div>

                            <div class="flex-1 grid" style="grid-template-columns: repeat({{ $daysInMonth }}, minmax(28px, 1fr));">
                                @foreach($monthDays as $dayNum => $dayCarbon)
                                    @php
                                        $isToday = $dayCarbon->isToday();
                                        $isWeekend = $dayCarbon->isWeekend();
                                    @endphp
                                    <div class="py-2 text-center border-r border-slate-100 last:border-r-0 {{ $isToday ? 'bg-slate-900 text-white' : ($isWeekend ? 'bg-slate-50 text-slate-400' : 'text-slate-500') }}">
                                        <div class="text-[9px] uppercase leading-none {{ $isToday ? 'text-slate-300' : 'text-slate-400' }}">
                                            {{ $dayShortNames[$dayCarbon->dayOfWeek] ?? '' }}
                                        </div>
                                        <div class="text-[11px] font-semibold tabular-nums mt-0.5 leading-none">
                                            {{ $dayNum }}
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>

                        <!-- Ticket Rows -->
                        <div class="divide-y divide-slate-100">
                            @foreach($ganttTickets as $row)
                                @php
                                    /** @var \App\Models\Ticket $t */
                                    $t = $row['ticket'];
                                    $state = $row['state'];
                                    $spanStart = $row['span_start'];
                                    $spanEnd = $row['span_end'];

                                    $clampedStart = $spanStart->lt($startOfMonth) ? $startOfMonth->copy() : $spanStart->copy();
                                    $clampedEnd = $spanEnd->gt($endOfMonth) ? $endOfMonth->copy() : $spanEnd->copy();

                                    $startDayIdx = max(1, (int) $clampedStart->day);
                                    $endDayIdx = max($startDayIdx, (int) $clampedEnd->day);
                                    $spanDays = ($endDayIdx - $startDayIdx) + 1;

                                    $leftPct = (($startDayIdx - 1) / $daysInMonth) * 100;
                                    $widthPct = ($spanDays / $daysInMonth) * 100;

                                    // Calm, minimalist bar styling (only 3 clean states: active blue, completed slate, overdue rose)
                                    $barStyle = match($state) {
                                        'overdue'   => 'bg-rose-600 text-white',
                                        'completed' => 'bg-slate-200 text-slate-700',
                                        default     => 'bg-[#1E40AF] text-white',
                                    };
                                @endphp
                                <div class="flex items-stretch hover:bg-slate-50/60 transition-colors group">
                                    <!-- Left Sticky Info Column -->
                                    <div class="w-72 shrink-0 px-4 py-2.5 border-r border-slate-200 bg-white group-hover:bg-slate-50 sticky left-0 z-10 flex items-center justify-between gap-2">
                                        <div class="min-w-0 flex-1">
                                            <a href="{{ route('tickets.show', $t) }}" class="text-xs font-semibold text-slate-900 hover:text-[#1E40AF] truncate block" title="{{ $t->title }}">
                                                {{ $t->title }}
                                            </a>
                                            <div class="text-[11px] text-slate-400 truncate mt-0.5 tabular-nums">
                                                {{ $t->ticket_number }} &bull; {{ $t->assignedTo?->name ?? 'Pool' }}
                                            </div>
                                        </div>

                                        <div class="shrink-0">
                                            @if($canManageTimeline && !$t->isTerminal())
                                                <button
                                                    type="button"
                                                    @click="openTimelineModal(@js([
                                                        'number' => $t->ticket_number,
                                                        'title' => $t->title,
                                                        'target_completion_at' => $t->target_completion_at?->format('Y-m-d') ?? '',
                                                        'assigned_to' => $t->assigned_to ?? '',
                                                        'actionUrl' => route('tickets.assign-and-timeline', $t),
                                                    ]))"
                                                    class="px-2 py-0.5 rounded border text-[11px] font-medium tabular-nums transition-colors cursor-pointer {{ $t->target_completion_at ? ($t->isOverdue() ? 'border-rose-200 bg-rose-50 text-rose-700' : 'border-slate-200 bg-slate-50 text-slate-700 hover:border-slate-300') : 'border-dashed border-slate-300 text-slate-400 hover:text-slate-700' }}"
                                                    title="Atur Target Timeline"
                                                >
                                                    {{ $t->target_completion_at ? $t->target_completion_at->format('d M') : '+ Target' }}
                                                </button>
                                            @else
                                                <span class="text-[11px] tabular-nums {{ $t->isOverdue() ? 'text-rose-600 font-semibold' : 'text-slate-500' }}">
                                                    {{ $t->target_completion_at ? $t->target_completion_at->format('d M') : '-' }}
                                                </span>
                                            @endif
                                        </div>
                                    </div>

                                    <!-- Right Horizontal Bar Area -->
                                    <div class="flex-1 relative grid items-center" style="grid-template-columns: repeat({{ $daysInMonth }}, minmax(28px, 1fr));">
                                        @foreach($monthDays as $dayNum => $dayCarbon)
                                            @php
                                                $isToday = $dayCarbon->isToday();
                                                $isWeekend = $dayCarbon->isWeekend();
                                            @endphp
                                            <div class="h-full border-r border-slate-100/80 last:border-r-0 {{ $isToday ? 'bg-slate-100/70' : ($isWeekend ? 'bg-slate-50/40' : '') }}"></div>
                                        @endforeach

                                        <div
                                            class="absolute inset-y-0 flex items-center px-1 pointer-events-none"
                                            style="left: {{ $leftPct }}%; width: {{ $widthPct }}%;"
                                        >
                                            <a
                                                href="{{ route('tickets.show', $t) }}"
                                                class="pointer-events-auto w-full h-6 rounded-md px-2 flex items-center justify-between gap-1 text-[11px] font-medium truncate transition-opacity hover:opacity-90 {{ $barStyle }}"
                                                title="{{ $t->ticket_number }} — {{ $t->title }} ({{ $spanStart->format('d/m/Y') }} - {{ $spanEnd->format('d/m/Y') }})"
                                            >
                                                <span class="truncate tabular-nums">{{ $spanStart->format('d/m') }} &ndash; {{ $spanEnd->format('d/m') }}</span>
                                                @if($state === 'completed')
                                                    <span class="shrink-0 text-[10px]">Selesai</span>
                                                @endif
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>

                        <!-- Minimal Footer Legend -->
                        <div class="px-4 py-2.5 bg-slate-50/70 border-t border-slate-200 flex flex-wrap items-center justify-between gap-3 text-[11px] text-slate-500">
                            <div class="flex items-center gap-4">
                                <span class="inline-flex items-center gap-1.5">
                                    <span class="w-2.5 h-2.5 rounded-xs bg-[#1E40AF]"></span>
                                    <span>Aktif / Dalam Proses</span>
                                </span>
                                <span class="inline-flex items-center gap-1.5">
                                    <span class="w-2.5 h-2.5 rounded-xs bg-slate-300"></span>
                                    <span>Selesai</span>
                                </span>
                                <span class="inline-flex items-center gap-1.5">
                                    <span class="w-2.5 h-2.5 rounded-xs bg-rose-600"></span>
                                    <span>Melewati Target</span>
                                </span>
                            </div>
                            @if($canManageTimeline)
                                <span>Klik tanggal pada kolom <strong>Target</strong> untuk mengubah batas waktu.</span>
                            @endif
                        </div>
                    </div>
                </div>

                <!-- Mobile Simple List View -->
                <div class="sm:hidden divide-y divide-slate-100">
                    @foreach($ganttTickets as $row)
                        @php
                            $t = $row['ticket'];
                            $state = $row['state'];
                            $spanStart = $row['span_start'];
                            $spanEnd = $row['span_end'];
                        @endphp
                        <div class="p-3.5 flex items-center justify-between gap-3">
                            <div class="min-w-0 flex-1">
                                <a href="{{ route('tickets.show', $t) }}" class="text-xs font-semibold text-slate-900 truncate block">
                                    {{ $t->title }}
                                </a>
                                <div class="text-[11px] text-slate-400 mt-0.5 tabular-nums">
                                    {{ $t->ticket_number }} &bull; {{ $spanStart->format('d/m') }}–{{ $spanEnd->format('d/m') }}
                                </div>
                            </div>
                            <span class="px-2 py-0.5 rounded text-[11px] font-medium shrink-0 {{ $state === 'completed' ? 'bg-slate-100 text-slate-600' : ($state === 'overdue' ? 'bg-rose-50 text-rose-700' : 'bg-blue-50 text-[#1E40AF]') }}">
                                {{ $state === 'completed' ? 'Selesai' : ($t->target_completion_at ? $t->target_completion_at->format('d M') : 'Aktif') }}
                            </span>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        @else
            @php
                $scheduledDates = array_keys($eventsByDate);
                $selectedDate = $currentMonth->isCurrentMonth()
                    ? now()->toDateString()
                    : ($scheduledDates ? min($scheduledDates) : $startOfMonth->toDateString());
                $selectedLabel = \Carbon\Carbon::parse($selectedDate)->locale('id')->translatedFormat('l, j F Y');
            @endphp

            <div x-data="{ selectedDate: @js($selectedDate), selectedLabel: @js($selectedLabel), scheduledDates: @js($scheduledDates) }"
                class="grid items-start gap-3 lg:grid-cols-[minmax(0,1.25fr)_minmax(0,1fr)]">
                <section aria-label="Kalender {{ $monthTitle }}" class="overflow-hidden rounded-xl border border-slate-200 bg-white p-2 shadow-xs sm:p-3">
                    <div class="grid grid-cols-7 border-b border-slate-100 pb-1 text-center text-[11px] font-semibold text-slate-500" aria-hidden="true">
                        @foreach([1, 2, 3, 4, 5, 6, 0] as $dayNumber)
                            <span class="py-2">{{ $dayShortNames[$dayNumber] }}</span>
                        @endforeach
                    </div>

                    <div class="mt-1 grid grid-cols-7 gap-px">
                        @foreach($calendarDays as $day)
                            @php
                                $dateKey = $day->toDateString();
                                $isToday = $day->isToday();
                                $dayEvents = $eventsByDate[$dateKey] ?? [];
                                $hasOverdue = in_array('overdue', array_column($dayEvents, 'state'), true);
                                $dayLabel = $day->locale('id')->translatedFormat('l, j F Y');
                            @endphp

                            @if($day->month !== $currentMonth->month)
                                <span class="flex min-h-11 items-center justify-center text-xs text-slate-400 tabular-nums sm:min-h-12" aria-hidden="true">{{ $day->day }}</span>
                            @else
                                <button
                                    type="button"
                                    aria-label="{{ $dayLabel }}{{ $dayEvents ? ', '.count($dayEvents).' agenda' : '' }}"
                                    @if($isToday) aria-current="date" @endif
                                    aria-pressed="{{ $dateKey === $selectedDate ? 'true' : 'false' }}"
                                    :aria-pressed="selectedDate === @js($dateKey)"
                                    @click="selectedDate = @js($dateKey); selectedLabel = @js($dayLabel)"
                                    class="relative flex min-h-11 w-full items-center justify-center rounded-lg text-sm font-medium text-slate-700 tabular-nums transition-colors hover:bg-slate-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-[#1E40AF] aria-pressed:bg-blue-50 aria-pressed:font-semibold aria-pressed:text-[#1E40AF] sm:min-h-12"
                                >
                                    <span @class(['flex size-7 items-center justify-center rounded-full', 'bg-[#1E40AF] font-semibold text-white' => $isToday])>{{ $day->day }}</span>
                                    @if($dayEvents)
                                        <span class="absolute bottom-1 left-1/2 size-1 -translate-x-1/2 rounded-full {{ $hasOverdue ? 'bg-rose-600' : 'bg-[#1E40AF]' }}" aria-hidden="true"></span>
                                    @endif
                                </button>
                            @endif
                        @endforeach
                    </div>
                </section>

                <section aria-labelledby="calendar-agenda-title" class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
                    <div class="border-b border-slate-100 px-3.5 py-3 sm:px-4">
                        <h2 id="calendar-agenda-title" class="text-sm font-semibold text-slate-900">Agenda</h2>
                        <p class="mt-0.5 text-xs text-slate-500" aria-live="polite" x-text="selectedLabel">{{ $selectedLabel }}</p>
                    </div>
                    <p x-show="!scheduledDates.includes(selectedDate)" @if(isset($eventsByDate[$selectedDate])) style="display: none;" @endif class="px-3.5 py-4 text-sm text-slate-600 sm:px-4">Tidak ada agenda pada tanggal ini.</p>

                    @foreach($eventsByDate as $dateKey => $dayEvents)
                        <ul x-show="selectedDate === @js($dateKey)" @if($dateKey !== $selectedDate) style="display: none;" @endif class="divide-y divide-slate-100">
                            @foreach($dayEvents as $event)
                                <li>
                                    <a href="{{ route('tickets.show', $event['ticket']) }}" class="group flex min-h-12 items-center gap-2.5 px-3.5 py-2.5 hover:bg-slate-50 focus-visible:outline focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-[#1E40AF] sm:px-4">
                                        <span class="size-1.5 shrink-0 rounded-full {{ $event['state'] === 'overdue' ? 'bg-rose-600' : 'bg-[#1E40AF]' }}" aria-hidden="true"></span>
                                        <span class="min-w-0 flex-1">
                                            <span class="block truncate text-sm font-medium text-slate-900" title="{{ $event['ticket']->title }}">{{ $event['ticket']->title }}</span>
                                            <span class="flex flex-wrap gap-x-2 text-[11px] leading-snug text-slate-500">
                                                <span class="tabular-nums">{{ $event['ticket']->ticket_number }}</span>
                                                <span class="{{ $event['state'] === 'overdue' ? 'font-medium text-rose-700' : '' }}">{{ $event['state'] === 'overdue' ? 'Melewati target' : $event['badge'] }}</span>
                                            </span>
                                        </span>
                                        <svg class="size-3.5 shrink-0 text-slate-400 group-hover:text-[#1E40AF]" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m9 5 7 7-7 7" />
                                        </svg>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    @endforeach
                </section>
            </div>
        @endif

        <!-- Quick Modal for Kabag IT / Admin to Set Target Timeline & Technician directly from Calendar -->
        @if($canManageTimeline)
            <x-modal name="modal-calendar-set-timeline" focusable>
                <form method="POST" :action="editingTicket.actionUrl" class="p-6">
                    @csrf
                    <div class="flex items-center gap-2 mb-1">
                        <span class="text-xs font-bold px-2 py-0.5 rounded bg-blue-50 text-[#1E40AF] tabular-nums" x-text="editingTicket.number"></span>
                        <h3 class="text-base font-bold text-slate-900">Atur Target Timeline &amp; Teknisi</h3>
                    </div>
                    <p class="text-xs text-slate-500 mb-4 truncate" x-text="editingTicket.title"></p>

                    <div class="space-y-4 mb-5 text-xs">
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Target Timeline Penyelesaian (Kabag IT)</label>
                            <input
                                type="date"
                                name="target_completion_at"
                                x-model="editingTicket.target_completion_at"
                                class="w-full text-xs rounded-lg border-slate-300 focus:border-[#1E40AF] focus:ring-[#1E40AF] bg-white"
                            >
                        </div>

                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Teknisi IT Pelaksana</label>
                            <select name="assigned_to" x-model="editingTicket.assigned_to" class="w-full text-xs rounded-lg border-slate-300 focus:border-[#1E40AF] focus:ring-[#1E40AF] bg-white">
                                <option value="">-- Belum Ditugaskan (Antrean Pool) --</option>
                                @foreach($itDevelopers as $dev)
                                    <option value="{{ $dev->id }}">{{ $dev->name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Catatan (Opsional)</label>
                            <input
                                type="text"
                                name="notes"
                                placeholder="Catatan penetapan timeline..."
                                class="w-full text-xs rounded-lg border-slate-300 focus:border-[#1E40AF] focus:ring-[#1E40AF] bg-white"
                            >
                        </div>
                    </div>

                    <div class="flex justify-end gap-2.5 pt-3 border-t border-slate-100">
                        <button type="button" x-on:click="$dispatch('close')" class="btn-secondary text-xs">Batal</button>
                        <button type="submit" class="btn-primary text-xs cursor-pointer">Simpan Timeline</button>
                    </div>
                </form>
            </x-modal>
        @endif
    </div>
</x-app-layout>

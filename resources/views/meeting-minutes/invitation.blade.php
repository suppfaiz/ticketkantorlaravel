<x-app-layout>
    <x-slot name="header">
        <h1 class="text-base font-bold tracking-tight text-slate-900 sm:text-xl">Undangan rapat</h1>
    </x-slot>

    @php
        $meetingLink = $meeting->meetingLink();
        $participantNames = $meeting->participants->pluck('name')->sort()->values();
        $hasParticipantList = $participantNames->isNotEmpty()
            && (blank($meeting->attendees_summary) || $participantNames->implode(', ') === $meeting->attendees_summary);
    @endphp

    <article aria-labelledby="meeting-title" class="mx-auto max-w-5xl overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <header class="bg-[#183574] px-5 py-6 text-white sm:px-8 sm:py-8">
            <p class="mb-2 text-xs font-semibold tracking-wide text-blue-100">{{ $meeting->ticket->ticket_number }}</p>
            <h2 id="meeting-title" class="max-w-3xl break-words text-xl font-bold leading-snug tracking-tight sm:text-2xl">{{ $meeting->ticket->title }}</h2>
        </header>

        <div class="grid md:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
            <div class="min-w-0 space-y-5 px-5 py-5 sm:px-8 sm:py-6">
                <dl class="rounded-xl border border-blue-100 bg-blue-50 px-4 py-3.5 sm:px-5">
                    <dt class="text-xs font-semibold text-[#1E40AF]">Jadwal rapat</dt>
                    <dd class="mt-1 break-words text-base font-semibold text-slate-900 sm:text-lg">
                        @if ($meeting->meeting_date)
                            <time datetime="{{ $meeting->meeting_date->format('Y-m-d\TH:i:s') }}+07:00">{{ $meeting->formattedMeetingTime() }}</time>
                        @else
                            Belum dijadwalkan
                        @endif
                    </dd>
                </dl>

                @if ($meeting->meeting_location || $meeting->organizer)
                    <dl class="grid gap-4 border-b border-slate-100 pb-4 sm:grid-cols-2">
                        @if ($meeting->meeting_location)
                            <div class="min-w-0">
                                <dt class="text-xs font-medium text-slate-600">{{ $meetingLink ? 'Tautan rapat' : 'Lokasi rapat' }}</dt>
                                <dd class="mt-1.5 break-words font-medium text-slate-900">
                                    @if ($meetingLink)
                                        <a href="{{ $meetingLink }}" target="_blank" rel="noopener noreferrer"
                                            class="btn-primary inline-flex min-h-10 items-center justify-center text-sm">Gabung rapat</a>
                                    @else
                                        {{ $meeting->meeting_location }}
                                    @endif
                                </dd>
                            </div>
                        @endif
                        @if ($meeting->organizer)
                            <div class="min-w-0">
                                <dt class="text-xs font-medium text-slate-600">Penyelenggara</dt>
                                <dd class="mt-1.5 break-words font-medium text-slate-900">{{ $meeting->organizer->name }}</dd>
                            </div>
                        @endif
                    </dl>
                @endif

                @if ($meeting->meeting_agenda)
                    <section aria-labelledby="meeting-agenda-title">
                        <h3 id="meeting-agenda-title" class="text-sm font-semibold text-slate-900">Agenda rapat</h3>
                        <p class="mt-2 whitespace-pre-wrap break-words text-sm leading-relaxed text-slate-700">{{ $meeting->meeting_agenda }}</p>
                    </section>
                @endif
            </div>

            <section aria-labelledby="meeting-participants-title" class="min-w-0 border-t border-slate-200 bg-slate-50/70 px-5 py-5 sm:px-8 sm:py-6 md:border-l md:border-t-0">
                <header class="flex flex-wrap items-baseline justify-between gap-2">
                    <h3 id="meeting-participants-title" class="font-semibold text-slate-900">Peserta rapat</h3>
                    @if ($hasParticipantList)
                        <span class="text-xs tabular-nums text-slate-600">{{ $participantNames->count() }} peserta</span>
                    @endif
                </header>

                @if ($hasParticipantList)
                    <ul class="mt-3 divide-y divide-slate-200/80">
                        @foreach ($participantNames as $name)
                            <li class="flex items-baseline gap-2.5 py-2.5 text-sm text-slate-800">
                                <span aria-hidden="true" class="size-1.5 shrink-0 self-center rounded-full bg-blue-600"></span>
                                <span class="min-w-0 break-words">{{ $name }}</span>
                            </li>
                        @endforeach
                    </ul>
                @elseif (filled($meeting->attendees_summary))
                    <p class="mt-3 whitespace-pre-wrap break-words text-sm leading-relaxed text-slate-700">{{ $meeting->attendees_summary }}</p>
                @else
                    <p class="mt-3 text-sm text-slate-600">Peserta belum tercatat.</p>
                @endif
            </section>
        </div>

        @can('view', $meeting->ticket)
            <footer class="flex justify-end border-t border-slate-200 px-5 py-3.5 sm:px-8">
                <a href="{{ route('tickets.show', $meeting->ticket) }}#minutes" class="btn-secondary inline-flex min-h-10 w-full items-center justify-center text-sm sm:w-auto">Buka tiket</a>
            </footer>
        @endcan
    </article>
</x-app-layout>

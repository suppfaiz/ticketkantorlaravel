@if(in_array($ticket->status, [
    \App\Models\Ticket::STATUS_READY_FOR_WORK,
    \App\Models\Ticket::STATUS_IN_PROGRESS,
    \App\Models\Ticket::STATUS_WAITING_USER_REVIEW,
    \App\Models\Ticket::STATUS_REVISION_WORK,
    \App\Models\Ticket::STATUS_COMPLETED,
]) || $ticket->activityLogs->isNotEmpty())
    @php
        $activityLabels = [
            'work_completion' => ['label' => 'Hasil Dikirim ke Pemohon', 'dot' => 'bg-emerald-500'],
            'progress_note'   => ['label' => 'Update Progres', 'dot' => 'bg-slate-400'],
            'code_commit'     => ['label' => 'Perbaikan Sistem', 'dot' => 'bg-slate-400'],
            'test_result'     => ['label' => 'Hasil Pengujian', 'dot' => 'bg-slate-400'],
            'deployment'      => ['label' => 'Rilis ke Server', 'dot' => 'bg-emerald-500'],
            'release_to_pool' => ['label' => 'Dikembalikan ke Pool', 'dot' => 'bg-amber-500'],
        ];

        $timelineEvents = collect();

        if ($ticket->work_started_at) {
            $timelineEvents->push([
                'timestamp' => $ticket->work_started_at,
                'label'     => 'Mulai Dikerjakan',
                'actor'     => $ticket->assignedTo?->name ?? 'Teknisi IT',
                'content'   => null,
                'dot'       => 'bg-slate-400',
            ]);
        }

        foreach ($ticket->activityLogs->sortBy('id') as $act) {
            $meta = $activityLabels[$act->activity_type] ?? ['label' => 'Catatan Progres', 'dot' => 'bg-slate-400'];
            $timelineEvents->push([
                'timestamp' => $act->created_at,
                'label'     => $meta['label'],
                'actor'     => $act->user?->name ?? 'Teknisi IT',
                'content'   => trim((string) $act->content),
                'dot'       => $meta['dot'],
            ]);
        }

        foreach ($ticket->reviews->where('decision', \App\Models\TicketReview::DECISION_ACCEPT)->sortBy('id') as $review) {
            $timelineEvents->push([
                'timestamp' => $review->created_at,
                'label'     => 'Hasil Pekerjaan Disetujui',
                'actor'     => $review->reviewer?->name ?? 'Peninjau tidak tersedia',
                'content'   => $review->feedback === \App\Models\TicketReview::DEFAULT_ACCEPT_FEEDBACK ? null : trim((string) $review->feedback),
                'rating'    => $review->rating,
                'dot'       => 'bg-emerald-500',
            ]);
        }

        $timelineEvents = $timelineEvents->sortBy(fn ($event) => $event['timestamp']?->timestamp ?? 0)->reverse();
        $latestEvent = $timelineEvents->shift();
        $canReview = auth()->user()->can('reviewTicket', $ticket);
        [$workTitle, $workHint] = match ($ticket->status) {
            \App\Models\Ticket::STATUS_READY_FOR_WORK => ['Menunggu teknisi', 'Tiket sudah masuk antrean Tim IT.'],
            \App\Models\Ticket::STATUS_IN_PROGRESS => ['Sedang dikerjakan', 'Teknisi IT sedang menangani tiket ini.'],
            \App\Models\Ticket::STATUS_REVISION_WORK => ['Sedang direvisi', 'Teknisi IT sedang menindaklanjuti permintaan revisi.'],
            \App\Models\Ticket::STATUS_WAITING_USER_REVIEW => [
                'Hasil siap diperiksa',
                $canReview ? 'Periksa hasil pekerjaan, lalu pilih terima atau minta revisi.' : 'Hasil pekerjaan sedang menunggu konfirmasi pemohon.',
            ],
            \App\Models\Ticket::STATUS_COMPLETED => ['Tiket ditutup', 'Pengerjaan dan konfirmasi hasil sudah selesai.'],
            default => [$ticket->status, null],
        };
        $showTarget = $ticket->target_completion_at && in_array($ticket->status, [
            \App\Models\Ticket::STATUS_READY_FOR_WORK,
            \App\Models\Ticket::STATUS_IN_PROGRESS,
            \App\Models\Ticket::STATUS_REVISION_WORK,
        ], true);
        $formatWorkTime = fn ($date) => $date->copy()->timezone('Asia/Jakarta')->locale('id')->translatedFormat('j M Y, H:i').' WIB';

        $latestReview = $ticket->reviews->sortByDesc('id')->first();
        $revisionReview = in_array($latestReview?->decision, [\App\Models\TicketReview::DECISION_REVISE, 'Revise'], true) ? $latestReview : null;
        $showRevision = $ticket->status === \App\Models\Ticket::STATUS_REVISION_WORK
            || ($revisionReview && in_array($ticket->status, [\App\Models\Ticket::STATUS_READY_FOR_WORK, \App\Models\Ticket::STATUS_IN_PROGRESS], true));
        $revisionAudit = $showRevision && blank($revisionReview?->feedback)
            ? $ticket->auditLogs->whereIn('action', ['USER_REVIEW_REQUEST_REVISION', 'USER_REVIEW_REVISE', 'REQUESTER_REVIEWS_REVISE'])->sortByDesc('id')->first()
            : null;
        $revisionNote = filled($revisionReview?->feedback) ? $revisionReview->feedback : ($revisionAudit?->comments_or_reason ?: $revisionAudit?->remarks);
        $revisionAuthor = $revisionReview?->reviewer?->name ?? $revisionAudit?->actor?->name;
        $revisionAt = $revisionReview?->created_at ?? $revisionAudit?->created_at;
    @endphp

    <div class="p-4 sm:p-6">
        <section aria-labelledby="work-status-title" class="mb-4 rounded-xl border border-slate-200 bg-slate-50/70 p-4">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-xs font-medium text-slate-500">Status pengerjaan</p>
                    <h2 id="work-status-title" class="mt-1 text-base font-semibold text-slate-900">{{ $workTitle }}</h2>
                    @if ($workHint)
                        <p class="mt-1 text-sm text-slate-600">{{ $workHint }}</p>
                    @endif
                </div>
                @if ($canReview)
                    <button type="button" @click="setTab('review'); $nextTick(() => $refs.reviewPanel.focus())"
                        class="btn-primary min-h-10 shrink-0 cursor-pointer px-3 py-2 text-xs">
                        Konfirmasi hasil
                    </button>
                @endif
            </div>
            @if ($showTarget)
                <dl class="mt-3 border-t border-slate-200 pt-3 text-xs">
                    <dt class="text-slate-500">Target selesai</dt>
                    <dd class="mt-0.5 font-medium text-slate-900">
                        <time datetime="{{ $ticket->target_completion_at->toDateString() }}">{{ $ticket->target_completion_at->copy()->locale('id')->translatedFormat('j M Y') }}</time>
                    </dd>
                </dl>
            @endif
        </section>

        @if($showRevision)
            <section aria-labelledby="work-revision-title" class="mb-4 rounded-xl border border-amber-200 bg-amber-50 p-4">
                <h3 id="work-revision-title" class="text-sm font-semibold text-amber-900">Catatan revisi pemohon</h3>
                @if($revisionAuthor || $revisionAt)
                    <div class="mt-1 flex flex-wrap gap-x-3 gap-y-0.5 text-xs text-amber-800">
                        @if($revisionAuthor)
                            <span>{{ $revisionAuthor }}</span>
                        @endif
                        @if($revisionAt)
                            <time datetime="{{ $revisionAt->toIso8601String() }}">{{ $formatWorkTime($revisionAt) }}</time>
                        @endif
                    </div>
                @endif
                <p class="mt-2 whitespace-pre-wrap break-words text-sm leading-relaxed text-slate-800">{{ $revisionNote ?: 'Pemohon meminta perbaikan pada hasil pengerjaan tiket ini.' }}</p>
            </section>
        @endif

        <!-- Aksi pengerjaan teknisi -->
        @if(auth()->user()->can('addActivityLog', $ticket) || auth()->user()->can('releaseToPool', $ticket))
            <div class="mb-5 space-y-3">
                @can('completeWork', $ticket)
                    <form method="POST" action="{{ route('tickets.complete-work', $ticket) }}" enctype="multipart/form-data" class="space-y-3 rounded-xl border border-blue-200 bg-blue-50/40 p-4">
                        @csrf
                        <div>
                            <h3 class="text-sm font-semibold text-slate-900">Serahkan hasil pekerjaan</h3>
                            <p class="mt-0.5 text-xs text-slate-600">Pemohon akan menerima tiket untuk diperiksa.</p>
                        </div>

                        <details class="rounded-lg border border-slate-200 bg-white" @if($errors->getBag('completion')->any()) open @endif>
                            <summary class="cursor-pointer px-3 py-2.5 text-xs font-medium text-slate-700">
                                Tambah catatan atau bukti (opsional)
                            </summary>
                            <div class="space-y-2.5 border-t border-slate-100 p-3">
                                <label for="completion_notes" class="sr-only">Catatan penyelesaian untuk pemohon</label>
                                <textarea id="completion_notes" name="completion_notes" rows="3" maxlength="2000" placeholder="Catatan penyelesaian untuk pemohon..."
                                    class="w-full text-sm rounded-lg border-slate-300 focus:border-[#1E40AF] focus:ring-[#1E40AF]">{{ old('completion_notes') }}</textarea>
                                @error('completion_notes', 'completion')
                                    <p class="text-xs text-rose-600">{{ $message }}</p>
                                @enderror
                                <div x-data="{ fileName: '' }">
                                    <span class="block text-xs font-medium text-slate-600">Bukti hasil kerja <span class="font-normal text-slate-500">(maks. 5 MB)</span></span>
                                    <label class="mt-1 flex min-h-10 cursor-pointer items-center gap-2 rounded-lg border border-dashed border-slate-300 px-3 py-2 text-xs text-slate-600 hover:bg-blue-50/30">
                                        <input type="file" name="attachment" accept=".jpg,.jpeg,.png,.pdf,.doc,.docx,.xls,.xlsx" class="sr-only" @change="fileName = $event.target.files[0]?.name || ''">
                                        <svg class="h-4 w-4 shrink-0 text-[#1E40AF]" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656a6 6 0 00-8.486 8.486L6 9"/></svg>
                                        <span class="truncate" x-text="fileName || 'Pilih berkas hasil kerja'">Pilih berkas hasil kerja</span>
                                    </label>
                                    @error('attachment', 'completion')
                                        <p class="mt-1 text-xs text-rose-600">{{ $message }}</p>
                                    @enderror
                                </div>
                            </div>
                        </details>

                        <div class="flex justify-end">
                            <button type="submit" class="btn-primary w-full cursor-pointer text-xs sm:w-auto">
                                Kirim Hasil ke Pemohon
                            </button>
                        </div>
                    </form>
                @endcan

                @can('addActivityLog', $ticket)
                <form method="POST" action="{{ route('tickets.activities.store', $ticket) }}" enctype="multipart/form-data" class="p-4 bg-slate-50/70 border border-slate-200 rounded-xl flex flex-col gap-4">
                    @csrf
                    <div class="space-y-2.5">
                        <div class="flex items-center justify-between gap-2">
                            <label for="activity_type" class="text-sm font-bold text-slate-900">Catat progres</label>
                            <select id="activity_type" name="activity_type" class="text-xs rounded-lg border-slate-300 focus:border-[#1E40AF] focus:ring-[#1E40AF] bg-white py-1 pl-2.5 pr-7">
                                <option value="progress_note">Update Progres</option>
                                <option value="code_commit">Perbaikan Sistem</option>
                                <option value="test_result">Hasil Pengujian</option>
                                <option value="deployment">Rilis ke Server</option>
                            </select>
                        </div>
                        <label for="activity_content" class="sr-only">Catatan progres pengerjaan</label>
                        <textarea id="activity_content" name="content" rows="3" required placeholder="Tulis progres pengerjaan..."
                            class="w-full text-sm rounded-lg border-slate-300 focus:border-[#1E40AF] focus:ring-[#1E40AF] bg-white">{{ old('content') }}</textarea>
                        <div x-data="{ fileName: '' }">
                            <span class="block text-xs font-medium text-slate-600 mb-1.5">Bukti / screenshot <span class="font-normal text-slate-400">(opsional, maks. 5 MB)</span></span>
                            <label class="flex min-h-10 items-center gap-2 rounded-lg border border-dashed border-slate-300 bg-white px-3 py-2 text-xs text-slate-600 cursor-pointer hover:border-[#1E40AF] hover:bg-blue-50/30">
                                <input type="file" name="attachment" accept=".jpg,.jpeg,.png,.pdf,.doc,.docx,.xls,.xlsx" class="sr-only" @change="fileName = $event.target.files[0]?.name || ''">
                                <svg class="h-4 w-4 shrink-0 text-[#1E40AF]" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13" /></svg>
                                <span class="truncate" x-text="fileName || 'Pilih berkas pendukung'">Pilih berkas pendukung</span>
                            </label>
                        </div>
                        @error('content')
                            <p class="text-xs text-rose-600">{{ $message }}</p>
                        @enderror
                        @error('attachment')
                            <p class="text-xs text-rose-600">{{ $message }}</p>
                        @enderror
                    </div>
                    <button type="submit" class="btn-primary text-xs py-2 px-3.5 self-end cursor-pointer">
                        Simpan Progres
                    </button>
                </form>
                @endcan
            </div>

            @can('releaseToPool', $ticket)
                <div class="mb-6 flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-4 text-xs text-slate-500">
                    <span>Berhalangan menangani tiket ini?</span>
                    <button type="button" onclick="document.getElementById('modal-release-pool').classList.remove('hidden')" class="font-semibold text-slate-600 underline decoration-slate-300 underline-offset-4 hover:text-[#1E40AF] cursor-pointer">
                        Kembalikan ke pool
                    </button>
                </div>

                <!-- Modal Release to Pool -->
                <div id="modal-release-pool" class="hidden fixed inset-0 z-50 overflow-y-auto" role="dialog" aria-modal="true">
                    <div class="flex items-center justify-center min-h-screen px-4 py-6">
                        <div class="fixed inset-0 bg-slate-900/60 backdrop-blur-xs" onclick="document.getElementById('modal-release-pool').classList.add('hidden')"></div>
                        <div class="relative bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl border border-slate-100 z-10">
                            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                                <h3 class="text-base font-bold text-slate-900">Kembalikan Tiket ke Pool Antrean</h3>
                                <button type="button" onclick="document.getElementById('modal-release-pool').classList.add('hidden')" class="text-slate-400 hover:text-slate-600 cursor-pointer">&times;</button>
                            </div>
                            <form method="POST" action="{{ route('tickets.release-to-pool', $ticket) }}" class="mt-4 space-y-4">
                                @csrf
                                <p class="text-xs text-slate-600 leading-relaxed">
                                    Status tiket akan dikembalikan ke <strong>Siap Dikerjakan</strong> dan penugasan Anda dilepas agar teknisi IT lain atau Kabag IT dapat mengambil alih.
                                </p>
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">Alasan Pengembalian ke Pool <span class="text-rose-500">*</span></label>
                                    <textarea name="reason" rows="3" required minlength="5" placeholder="Contoh: Sedang menangani insiden darurat jaringan cabang / membutuhkan keahlian tim database..."
                                        class="w-full text-xs rounded-lg border-slate-300 focus:border-amber-500 focus:ring-amber-500"></textarea>
                                </div>
                                <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
                                    <button type="button" onclick="document.getElementById('modal-release-pool').classList.add('hidden')" class="btn-secondary text-xs py-2 px-3.5 cursor-pointer">Batal</button>
                                    <button type="submit" class="px-4 py-2 rounded-xl bg-amber-600 hover:bg-amber-700 text-white font-semibold text-xs shadow-xs cursor-pointer">Lepas &amp; Kembalikan ke Pool</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            @endcan
        @endif

        @if (! $latestEvent)
            <p class="py-3 text-sm text-slate-600">Belum ada aktivitas pengerjaan.</p>
        @else
            <section aria-labelledby="latest-work-update" class="rounded-xl border border-slate-200 bg-white">
                <div class="space-y-2 p-4">
                    <h3 id="latest-work-update" class="text-xs font-medium text-slate-500">Aktivitas terakhir</h3>
                    <div class="flex flex-wrap items-center gap-2">
                        <p class="flex items-center gap-2 text-sm font-semibold text-slate-900">
                            <span class="size-2 shrink-0 rounded-full {{ $latestEvent['dot'] }}" aria-hidden="true"></span>
                            {{ $latestEvent['label'] }}
                        </p>
                        @if (isset($latestEvent['rating']))
                            <x-rating-stars :rating="$latestEvent['rating']" class="text-sm" />
                        @endif
                    </div>
                    <div class="flex flex-wrap items-baseline gap-x-2 gap-y-1 text-xs text-slate-600">
                        <span>{{ $latestEvent['actor'] }}</span>
                        @if ($latestEvent['timestamp'])
                            <time datetime="{{ $latestEvent['timestamp']->toIso8601String() }}" class="tabular-nums">{{ $formatWorkTime($latestEvent['timestamp']) }}</time>
                        @endif
                    </div>
                    @if ($latestEvent['content'] !== null && $latestEvent['content'] !== '')
                        <p class="whitespace-pre-wrap break-words text-sm leading-relaxed text-slate-700">{{ $latestEvent['content'] }}</p>
                    @endif
                </div>

                @if ($timelineEvents->isNotEmpty())
                    <details class="group/history border-t border-slate-200">
                        <summary class="flex min-h-11 cursor-pointer list-none items-center justify-between gap-3 px-4 py-2 text-xs font-semibold text-[#1E40AF] hover:bg-slate-50 [&::-webkit-details-marker]:hidden">
                            Lihat {{ $timelineEvents->count() }} aktivitas sebelumnya
                            <svg class="size-4 shrink-0 transition-transform group-open/history:rotate-180" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m6 9 6 6 6-6"/></svg>
                        </summary>
                        <ol class="divide-y divide-slate-100 border-t border-slate-100 px-4">
                            @foreach ($timelineEvents as $event)
                                <li class="space-y-1 py-3 text-xs">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <p class="font-semibold text-slate-900">{{ $event['label'] }}</p>
                                        @if (isset($event['rating']))
                                            <x-rating-stars :rating="$event['rating']" />
                                        @endif
                                    </div>
                                    <div class="flex flex-wrap items-baseline gap-x-2 gap-y-1 text-slate-600">
                                        <span>{{ $event['actor'] }}</span>
                                        @if ($event['timestamp'])
                                            <time datetime="{{ $event['timestamp']->toIso8601String() }}" class="tabular-nums">{{ $formatWorkTime($event['timestamp']) }}</time>
                                        @endif
                                    </div>
                                    @if ($event['content'] !== null && $event['content'] !== '')
                                        <p class="whitespace-pre-wrap break-words leading-relaxed text-slate-700">{{ $event['content'] }}</p>
                                    @endif
                                </li>
                            @endforeach
                        </ol>
                    </details>
                @endif
            </section>
        @endif
    </div>
@endif

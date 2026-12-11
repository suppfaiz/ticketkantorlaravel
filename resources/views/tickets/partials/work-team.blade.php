@php
    $canManageTeam = auth()->user()->can('manageCollaborators', $ticket);
    $canJoinTeam = auth()->user()->can('joinWork', $ticket) && ! $ticket->isAssignedToTechnician(auth()->user());
    $availableTechnicians = $canManageTeam ? $itDevelopers
        ->where('id', '!=', $ticket->assigned_to)
        ->reject(fn ($technician) => $ticket->collaborators->contains($technician))
        : collect();
@endphp

@if ($ticket->assignedTo && ($canManageTeam || $canJoinTeam || $ticket->collaborators->isNotEmpty()))
    @php
        $team = collect([$ticket->assignedTo])->merge($ticket->collaborators)->unique('id');
    @endphp
    <section class="space-y-3 rounded-xl border border-slate-200 bg-white p-4 shadow-xs" aria-labelledby="work-team-title">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h3 id="work-team-title" class="text-sm font-semibold text-slate-900">Tim pengerjaan</h3>
            @if ($canJoinTeam)
                <form method="POST" action="{{ route('tickets.collaborators.join', $ticket) }}">
                    @csrf
                    <button type="submit" class="btn-primary min-h-10 cursor-pointer text-xs">Ikut kerjakan</button>
                </form>
            @endif
        </div>
        <ul class="divide-y divide-slate-100 text-sm text-slate-700">
            @foreach ($team as $technician)
                <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                    <div class="flex min-w-0 flex-wrap items-center gap-2">
                        <span>{{ $technician->name }}</span>
                        <span class="rounded-md bg-blue-50 px-2 py-0.5 text-xs font-medium text-[#1E40AF]">{{ $technician->divisionDisplayName() }}</span>
                    </div>
                    @if ($canManageTeam && $technician->id !== $ticket->assigned_to)
                        <form method="POST" action="{{ route('tickets.collaborators.destroy', [$ticket, $technician]) }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="min-h-9 cursor-pointer rounded-md px-2 text-xs font-semibold text-rose-700 hover:bg-rose-50" aria-label="Lepas {{ $technician->name }} dari tim">Lepas</button>
                        </form>
                    @endif
                </li>
            @endforeach
        </ul>
        @if ($canManageTeam && $availableTechnicians->isNotEmpty())
            <details class="border-t border-slate-100 pt-3" @if($errors->hasAny(['technician_ids', 'technician_ids.*'])) open @endif>
                <summary class="cursor-pointer text-sm font-semibold text-[#1E40AF]">Tambah teknisi</summary>
                <form method="POST" action="{{ route('tickets.collaborators.store', $ticket) }}" class="mt-3 space-y-3">
                    @csrf
                    @include('tickets.partials.technician-picker')
                    <button type="submit" class="btn-primary min-h-10 w-full cursor-pointer text-xs sm:w-auto">Tambahkan ke tim</button>
                </form>
            </details>
        @elseif ($canManageTeam && $ticket->collaborators->isEmpty())
            <p class="text-xs text-slate-600">Belum ada teknisi lain yang aktif.</p>
        @endif
    </section>
@endif

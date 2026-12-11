<fieldset class="space-y-2"
    x-data="{
        people: @js($meetingCandidates),
        selected: @js(collect((array) old('participant_ids', []))->filter(fn ($id) => is_int($id) || is_string($id))->map(fn ($id) => (string) $id)->values()),
        query: '',
        get matches() {
            const search = this.query.trim().toLocaleLowerCase('id');
            return this.people.filter(person => (person.name + ' ' + (person.division || '')).toLocaleLowerCase('id').includes(search));
        },
        get selectedPeople() {
            return this.people.filter(person => this.selected.includes(person.id));
        }
    }">
    <legend class="font-semibold text-slate-700">Peserta rapat <span class="text-rose-600">*</span></legend>
    <input type="search" x-model="query" aria-label="Cari nama atau divisi peserta" placeholder="Cari nama atau divisi"
        class="w-full rounded-lg border-slate-300 bg-white text-xs focus:border-[#1E40AF] focus:ring-[#1E40AF]">

    <div class="max-h-40 divide-y divide-slate-100 overflow-y-auto rounded-lg border border-slate-200">
        <template x-for="person in matches" :key="person.id">
            <label class="flex min-h-10 cursor-pointer items-center gap-2.5 px-3 py-2 hover:bg-slate-50">
                <input type="checkbox" x-model="selected" :value="person.id" class="rounded border-slate-300 text-[#1E40AF]">
                <span class="min-w-0">
                    <span class="block font-medium text-slate-900" x-text="person.name"></span>
                    <span class="block text-slate-500" x-show="person.division" x-text="person.division"></span>
                </span>
            </label>
        </template>
        <p class="px-3 py-2.5 text-slate-500" x-show="matches.length === 0">Pengguna tidak ditemukan.</p>
    </div>

    <div class="flex max-h-20 flex-wrap gap-1.5 overflow-y-auto" x-show="selectedPeople.length > 0">
        <template x-for="person in selectedPeople" :key="person.id">
            <span class="inline-flex items-center gap-1 rounded-full bg-blue-50 py-0.5 pl-2.5 pr-1 font-medium text-[#1E40AF]">
                <span x-text="person.name"></span>
                <button type="button" @click="selected = selected.filter(id => id !== person.id)" :aria-label="'Lepas ' + person.name"
                    class="inline-flex size-6 cursor-pointer items-center justify-center rounded-full hover:bg-blue-100">
                    <span aria-hidden="true">&times;</span>
                </button>
            </span>
        </template>
    </div>
    <template x-for="person in selectedPeople" :key="person.id">
        <input type="hidden" name="participant_ids[]" :value="person.id">
    </template>
</fieldset>

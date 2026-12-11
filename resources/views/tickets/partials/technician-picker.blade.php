<fieldset class="grid max-h-48 gap-1 overflow-y-auto rounded-lg border border-slate-200 bg-white p-2 sm:grid-cols-2">
    <legend class="sr-only">Pilih rekan teknisi</legend>
    @foreach ($availableTechnicians as $technician)
        <label class="flex min-h-10 cursor-pointer items-center gap-2 rounded-md px-2 text-sm text-slate-700 hover:bg-slate-50">
            <input type="checkbox" name="technician_ids[]" value="{{ $technician->id }}" @checked(in_array($technician->id, (array) old('technician_ids', []))) class="rounded border-slate-300 text-[#1E40AF]">
            {{ $technician->name }}
        </label>
    @endforeach
</fieldset>

@foreach (collect($errors->get('technician_ids.*'))->flatten()->prepend($errors->first('technician_ids'))->filter()->unique() as $message)
    <p role="alert" class="mt-1 text-xs text-rose-700">{{ $message }}</p>
@endforeach

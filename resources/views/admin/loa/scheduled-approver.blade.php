<div>
    <input type="hidden" name="reviewer_mode" value="role" x-bind:disabled="stage === @js($spvLevelId)">
    <p x-show="stage !== @js($spvLevelId)" class="text-sm font-semibold text-slate-700">Peninjau otomatis berdasarkan role tahap</p>
    <label x-show="stage === @js($spvLevelId)" style="display: none" class="{{ $labelClass }}">Peninjau SPV
        <select name="reviewer_mode" disabled x-bind:disabled="stage !== @js($spvLevelId)" class="{{ $inputClass }}">
            <option value="role" @selected($selectedMode === 'role')>Otomatis dari role SPV Divisi</option>
            <option value="skip" @selected($selectedMode === 'skip')>Lewati SPV (langsung ke Kabag Divisi)</option>
        </select>
    </label>
</div>

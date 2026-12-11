<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ScheduleMeetingRequest extends FormRequest
{
    protected $errorBag = 'scheduleMeeting';

    public function authorize(): bool
    {
        $ticket = $this->route('ticket');

        return $ticket && $this->user() && $this->user()->can('scheduleMeeting', $ticket);
    }

    public function rules(): array
    {
        return [
            'meeting_date' => 'required|date',
            'participant_ids' => ['required_without:attendees_summary', 'array', 'list', 'min:1'],
            'participant_ids.*' => [
                'bail', 'required', 'integer', 'distinct',
                Rule::exists('users', 'id')->where('is_active', true),
            ],
            'attendees_summary' => 'nullable|string|min:2',
            'meeting_location' => ['nullable', 'string', 'max:500'],
            'notes' => 'nullable|string',
        ];
    }

    public function messages(): array
    {
        return [
            'participant_ids.required_without' => 'Pilih minimal satu peserta rapat.',
            'participant_ids.*.exists' => 'Ada peserta yang sudah tidak aktif. Perbarui pilihan peserta.',
        ];
    }
}

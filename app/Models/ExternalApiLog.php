<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ExternalApiLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'service',
        'operation',
        'method',
        'endpoint_path',
        'http_status',
        'outcome',
        'external_user_id',
        'ticket_id',
        'request_id',
        'duration_ms',
        'response_payload',
    ];

    protected function casts(): array
    {
        return [
            'response_payload' => 'array',
        ];
    }
}

<?php

namespace App\Services;

use App\Models\ExternalApiLog;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Log;

class ExternalApiAuditService
{
    public function recordResponse(
        string $service,
        string $operation,
        string $method,
        string $url,
        Response $response,
        float $startedAt,
        ?string $externalUserId = null,
        ?int $ticketId = null,
    ): void {
        $json = $response->json();
        $payload = is_array($json)
            ? $this->redact($json)
            : ['_format' => 'non_json', '_bytes' => strlen($response->body())];

        $this->write([
            'service' => $service,
            'operation' => $operation,
            'method' => strtoupper($method),
            'endpoint_path' => $this->path($url),
            'http_status' => $response->status(),
            'outcome' => $response->successful() ? 'success' : 'http_error',
            'external_user_id' => $externalUserId,
            'ticket_id' => $ticketId,
            'request_id' => substr((string) ($response->header('X-Request-Id') ?: $response->header('X-Kong-Request-Id')), 0, 191),
            'duration_ms' => $this->duration($startedAt),
            'response_payload' => $payload,
        ]);
    }

    public function recordConnectionError(
        string $service,
        string $operation,
        string $method,
        string $url,
        float $startedAt,
        ?string $externalUserId = null,
        ?int $ticketId = null,
    ): void {
        $this->write([
            'service' => $service,
            'operation' => $operation,
            'method' => strtoupper($method),
            'endpoint_path' => $this->path($url),
            'http_status' => null,
            'outcome' => 'connection_error',
            'external_user_id' => $externalUserId,
            'ticket_id' => $ticketId,
            'request_id' => null,
            'duration_ms' => $this->duration($startedAt),
            'response_payload' => null,
        ]);
    }

    private function write(array $attributes): void
    {
        try {
            ExternalApiLog::create($attributes);
        } catch (\Throwable) {
            Log::warning('Gagal menyimpan audit panggilan API eksternal.');
        }
    }

    private function path(string $url): string
    {
        return substr((string) parse_url($url, PHP_URL_PATH), 0, 255);
    }

    private function duration(float $startedAt): int
    {
        return max(0, (int) round((microtime(true) - $startedAt) * 1000));
    }

    private function redact(array $data, int $depth = 0): array
    {
        if ($depth >= 8) {
            return ['_truncated' => true];
        }

        $result = [];
        foreach (array_slice($data, 0, 100, true) as $key => $value) {
            $normalized = preg_replace('/[^a-z0-9]/', '', strtolower((string) $key));
            if (in_array($normalized, [
                'password', 'passwd', 'token', 'accesstoken', 'refreshtoken', 'refresh',
                'authorization', 'accesscontrol', 'secret', 'clientsecret', 'apikey',
                'idencrypt', 'notelp', 'phonenumber',
            ], true)) {
                $result[$key] = '[REDACTED]';
            } elseif (is_array($value)) {
                $result[$key] = $this->redact($value, $depth + 1);
            } elseif (is_string($value)) {
                $result[$key] = preg_replace(
                    '/\beyJ[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\b/',
                    '[REDACTED]',
                    mb_substr($value, 0, 2000),
                );
            } else {
                $result[$key] = $value;
            }
        }

        if (count($data) > 100) {
            $result['_truncated_fields'] = true;
        }

        return $result;
    }
}

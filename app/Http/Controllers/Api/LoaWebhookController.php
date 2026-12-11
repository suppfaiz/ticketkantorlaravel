<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ExternalLoaTransaction;
use App\Services\Contracts\LoaServiceInterface;
use App\Services\LoaDecisionProcessor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LoaWebhookController extends Controller
{
    public function handle(
        Request $request,
        LoaServiceInterface $loaService,
        LoaDecisionProcessor $processor,
    ): JsonResponse {
        $signature = $request->header('X-Signature-SHA256') ?? $request->header('X-Signature') ?? '';
        $result = $loaService->processWebhook($request->all(), $signature);

        if (! $result['valid']) {
            return response()->json([
                'status' => 'error',
                'message' => $result['error'] ?? 'Keputusan LOA tidak valid.',
            ], 400);
        }

        /** @var ExternalLoaTransaction $transaction */
        $transaction = $result['transaction'];
        $processor->apply($transaction, $result['decision'], $request->input('notes'));

        return response()->json([
            'status' => 'success',
            'ticket_id' => $transaction->ticket_id,
            'new_status' => $transaction->ticket->fresh()->status,
        ]);
    }
}

<?php

namespace App\Http\Controllers\Webhooks;

use App\Actions\Webhooks\ProcessResendWebhook;
use App\Http\Controllers\Controller;
use App\Models\MailSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Resend\Exceptions\WebhookSignatureVerificationException;
use Resend\WebhookSignature;

class ResendWebhookController extends Controller
{
    public function __invoke(Request $request, ProcessResendWebhook $process): JsonResponse
    {
        $secret = MailSetting::current()->webhook_secret;

        if (blank($secret)) {
            return response()->json(['message' => 'Webhook secret not configured.'], 503);
        }

        $headers = [
            'svix-id' => (string) $request->header('svix-id'),
            'svix-timestamp' => (string) $request->header('svix-timestamp'),
            'svix-signature' => (string) $request->header('svix-signature'),
        ];

        try {
            // Svix HMAC-SHA256 signature + 5 minute timestamp tolerance (replay protection).
            WebhookSignature::verify($request->getContent(), $headers, (string) $secret);
        } catch (WebhookSignatureVerificationException) {
            return response()->json(['message' => 'Invalid signature.'], 401);
        }

        $payload = json_decode($request->getContent(), true);

        if (! is_array($payload)) {
            return response()->json(['message' => 'Invalid payload.'], 400);
        }

        return response()->json(['status' => $process->handle($headers['svix-id'], $payload)]);
    }
}

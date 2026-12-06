<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use OpenApi\Attributes as OA;
use Stripe\Exception\ApiErrorException;
use Stripe\StripeClient;

class PaymentController extends Controller
{
    #[OA\Post(
        path: "/api/payments/create-intent",
        summary: "Crear PaymentIntent en Stripe para una orden propia",
        tags: ["Pagos"],
        security: [["bearerAuth" => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ["order_id"],
                properties: [
                    new OA\Property(property: "order_id", type: "integer", example: 1),
                    new OA\Property(property: "currency", type: "string", example: "usd")
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: "PaymentIntent creado correctamente"),
            new OA\Response(response: 401, description: "No autorizado"),
            new OA\Response(response: 404, description: "Orden no encontrada o no pertenece al usuario autenticado"),
            new OA\Response(response: 409, description: "Esta orden ya fue pagada"),
            new OA\Response(response: 422, description: "Error de validación o error de Stripe"),
            new OA\Response(response: 500, description: "Falta configurar STRIPE_SECRET en el archivo .env")
        ]
    )]
    public function createIntent(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'order_id' => ['required', 'integer', 'exists:orders,id'],
            'currency' => ['nullable', 'string', 'size:3'],
        ]);

        $order = Order::query()
            ->with('payment')
            ->where('id', $validated['order_id'])
            ->where('user_id', auth('api')->id())
            ->first();

        if (! $order) {
            return response()->json([
                'message' => 'Orden no encontrada o no pertenece al usuario autenticado',
            ], 404);
        }

        if ($order->status === 'paid') {
            return response()->json([
                'message' => 'Esta orden ya fue pagada',
            ], 409);
        }

        $secretKey = config('services.stripe.secret') ?? env('STRIPE_SECRET');

        if (! $secretKey) {
            return response()->json([
                'message' => 'Falta configurar STRIPE_SECRET en el archivo .env',
            ], 500);
        }

        $currency = strtolower($validated['currency'] ?? 'usd');
        $amountInCents = (int) round(((float) $order->total) * 100);

        try {
            $stripe = new StripeClient($secretKey);

            $intent = $stripe->paymentIntents->create([
                'amount' => $amountInCents,
                'currency' => $currency,
                'metadata' => [
                    'order_id' => (string) $order->id,
                    'user_id' => (string) auth('api')->id(),
                ],
                'automatic_payment_methods' => [
                    'enabled' => true,
                    'allow_redirects' => 'never',
                ],
            ]);

            $payment = Payment::updateOrCreate(
                ['order_id' => $order->id],
                [
                    'stripe_payment_intent_id' => $intent->id,
                    'amount' => $order->total,
                    'currency' => $currency,
                    'status' => $intent->status,
                ]
            );

            return response()->json([
                'message' => 'PaymentIntent creado correctamente',
                'client_secret' => $intent->client_secret,
                'payment_intent_id' => $intent->id,
                'payment' => $payment,
            ], 201);
        } catch (ApiErrorException $e) {
            return response()->json([
                'message' => 'Error de Stripe al crear el intento de pago',
                'error' => $e->getMessage(),
            ], 422);
        }
    }

    #[OA\Post(
        path: "/api/payments/confirm",
        summary: "Confirmar PaymentIntent en Stripe y actualizar estado de la orden",
        tags: ["Pagos"],
        security: [["bearerAuth" => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ["payment_intent_id"],
                properties: [
                    new OA\Property(property: "payment_intent_id", type: "string", example: "pi_3Qx..."),
                    new OA\Property(property: "payment_method", type: "string", nullable: true, example: "pm_card_visa")
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: "Estado de pago actualizado"),
            new OA\Response(response: 401, description: "No autorizado"),
            new OA\Response(response: 404, description: "Intento de pago no encontrado o no autorizado"),
            new OA\Response(response: 422, description: "Error de validación o error de Stripe"),
            new OA\Response(response: 500, description: "Falta configurar STRIPE_SECRET en el archivo .env")
        ]
    )]
    public function confirm(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'payment_intent_id' => ['required', 'string'],
            'payment_method' => ['nullable', 'string'],
        ]);

        $payment = Payment::query()
            ->with('order')
            ->where('stripe_payment_intent_id', $validated['payment_intent_id'])
            ->first();

        if (! $payment || ! $payment->order || $payment->order->user_id !== auth('api')->id()) {
            return response()->json([
                'message' => 'Intento de pago no encontrado o no autorizado',
            ], 404);
        }

        $secretKey = config('services.stripe.secret') ?? env('STRIPE_SECRET');

        if (! $secretKey) {
            return response()->json([
                'message' => 'Falta configurar STRIPE_SECRET en el archivo .env',
            ], 500);
        }

        try {
            $stripe = new StripeClient($secretKey);

            $params = [];
            if (! empty($validated['payment_method'])) {
                $params['payment_method'] = $validated['payment_method'];
            }

            $intent = $stripe->paymentIntents->confirm($validated['payment_intent_id'], $params);

            DB::transaction(function () use ($payment, $intent) {
                $payment->update([
                    'status' => $intent->status,
                ]);

                if ($intent->status === 'succeeded') {
                    $payment->order->update([
                        'status' => 'paid',
                    ]);
                }
            });

            return response()->json([
                'message' => 'Estado de pago actualizado',
                'payment_intent_status' => $intent->status,
                'payment' => $payment->fresh(),
                'order' => $payment->order->fresh(),
            ]);
        } catch (ApiErrorException $e) {
            return response()->json([
                'message' => 'Error de Stripe al confirmar el pago',
                'error' => $e->getMessage(),
            ], 422);
        }
    }
}
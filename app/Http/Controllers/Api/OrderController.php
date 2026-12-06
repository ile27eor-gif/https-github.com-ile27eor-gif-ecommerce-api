<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use OpenApi\Attributes as OA;

class OrderController extends Controller
{
    #[OA\Get(
        path: "/api/orders",
        summary: "Consultar historial de compras del usuario autenticado",
        tags: ["Órdenes"],
        security: [["bearerAuth" => []]],
        responses: [
            new OA\Response(response: 200, description: "Historial de órdenes del usuario"),
            new OA\Response(response: 401, description: "No autorizado")
        ]
    )]
    public function index(): JsonResponse
    {
        $orders = Order::query()
            ->with(['items.product', 'payment'])
            ->where('user_id', auth('api')->id())
            ->latest()
            ->get();

        return response()->json([
            'data' => $orders,
        ]);
    }

    #[OA\Post(
        path: "/api/orders",
        summary: "Crear nueva orden de compra",
        tags: ["Órdenes"],
        security: [["bearerAuth" => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ["items"],
                properties: [
                    new OA\Property(
                        property: "items",
                        type: "array",
                        minItems: 1,
                        items: new OA\Items(
                            required: ["product_id", "quantity"],
                            properties: [
                                new OA\Property(property: "product_id", type: "integer", example: 1),
                                new OA\Property(property: "quantity", type: "integer", example: 2)
                            ]
                        )
                    )
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: "Orden creada correctamente"),
            new OA\Response(response: 401, description: "No autorizado"),
            new OA\Response(response: 422, description: "Error de validación o stock insuficiente")
        ]
    )]
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
        ]);

        try {
            $order = DB::transaction(function () use ($validated) {
                $total = 0;
                $preparedItems = [];

                foreach ($validated['items'] as $item) {
                    $product = Product::query()
                        ->lockForUpdate()
                        ->findOrFail($item['product_id']);

                    if (! $product->is_active) {
                        throw new \RuntimeException("El producto '{$product->name}' no está disponible.");
                    }

                    if ($product->stock < $item['quantity']) {
                        throw new \RuntimeException("Stock insuficiente para '{$product->name}'. Disponible: {$product->stock}.");
                    }

                    $unitPrice = (float) $product->price;
                    $lineTotal = $unitPrice * $item['quantity'];
                    $total += $lineTotal;

                    $preparedItems[] = [
                        'product' => $product,
                        'quantity' => $item['quantity'],
                        'unit_price' => $unitPrice,
                    ];
                }

                $order = Order::create([
                    'user_id' => auth('api')->id(),
                    'total' => round($total, 2),
                    'status' => 'pending',
                ]);

                foreach ($preparedItems as $entry) {
                    OrderItem::create([
                        'order_id' => $order->id,
                        'product_id' => $entry['product']->id,
                        'quantity' => $entry['quantity'],
                        'unit_price' => $entry['unit_price'],
                    ]);

                    $entry['product']->decrement('stock', $entry['quantity']);
                }

                return $order->load(['items.product', 'payment']);
            });

            return response()->json([
                'message' => 'Orden creada correctamente',
                'data' => $order,
            ], 201);
        } catch (\RuntimeException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    #[OA\Get(
        path: "/api/orders/{order}",
        summary: "Obtener detalle de una orden propia",
        tags: ["Órdenes"],
        security: [["bearerAuth" => []]],
        parameters: [
            new OA\Parameter(
                name: "order",
                in: "path",
                required: true,
                schema: new OA\Schema(type: "integer", example: 1)
            )
        ],
        responses: [
            new OA\Response(response: 200, description: "Detalle de la orden"),
            new OA\Response(response: 401, description: "No autorizado"),
            new OA\Response(response: 403, description: "No autorizado para ver esta orden"),
            new OA\Response(response: 404, description: "Orden no encontrada")
        ]
    )]
    public function show(Order $order): JsonResponse
    {
        if ($order->user_id !== auth('api')->id()) {
            return response()->json([
                'message' => 'No autorizado para ver esta orden',
            ], 403);
        }

        $order->load(['items.product', 'payment']);

        return response()->json([
            'data' => $order,
        ]);
    }
}
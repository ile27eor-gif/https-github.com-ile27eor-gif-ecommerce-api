<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use OpenApi\Attributes as OA;

class ProductController extends Controller
{
    #[OA\Get(
        path: "/api/products",
        summary: "Listar catálogo público de productos activos",
        tags: ["Productos"],
        responses: [
            new OA\Response(response: 200, description: "Listado de productos activos")
        ]
    )]
    public function index(): JsonResponse
    {
        $products = Product::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->get();

        return response()->json([
            'data' => $products,
        ]);
    }

    #[OA\Post(
        path: "/api/products",
        summary: "Crear nuevo producto",
        tags: ["Productos"],
        security: [["bearerAuth" => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ["name", "price", "stock"],
                properties: [
                    new OA\Property(property: "name", type: "string", example: "Teclado Mecánico 75%"),
                    new OA\Property(property: "description", type: "string", nullable: true, example: "Switch táctil y conexión USB-C"),
                    new OA\Property(property: "price", type: "number", format: "float", example: 89.99),
                    new OA\Property(property: "stock", type: "integer", example: 15),
                    new OA\Property(property: "is_active", type: "boolean", nullable: true, example: true)
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: "Producto creado correctamente"),
            new OA\Response(response: 401, description: "No autorizado"),
            new OA\Response(response: 422, description: "Error de validación")
        ]
    )]
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'price' => ['required', 'numeric', 'min:0.01'],
            'stock' => ['required', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $slugBase = Str::slug($validated['name']);
        $slug = $slugBase;
        $counter = 1;

        while (Product::where('slug', $slug)->exists()) {
            $slug = "{$slugBase}-{$counter}";
            $counter++;
        }

        $product = Product::create([
            'name' => $validated['name'],
            'slug' => $slug,
            'description' => $validated['description'] ?? null,
            'price' => $validated['price'],
            'stock' => $validated['stock'],
            'is_active' => $validated['is_active'] ?? true,
        ]);

        return response()->json([
            'message' => 'Producto creado correctamente',
            'data' => $product,
        ], 201);
    }

    #[OA\Get(
        path: "/api/products/{product}",
        summary: "Obtener detalle de un producto",
        tags: ["Productos"],
        parameters: [
            new OA\Parameter(
                name: "product",
                in: "path",
                required: true,
                schema: new OA\Schema(type: "integer", example: 1)
            )
        ],
        responses: [
            new OA\Response(response: 200, description: "Detalle del producto"),
            new OA\Response(response: 404, description: "Producto no encontrado")
        ]
    )]
    public function show(Product $product): JsonResponse
    {
        return response()->json([
            'data' => $product,
        ]);
    }

    #[OA\Put(
        path: "/api/products/{product}",
        summary: "Actualizar producto existente",
        tags: ["Productos"],
        security: [["bearerAuth" => []]],
        parameters: [
            new OA\Parameter(
                name: "product",
                in: "path",
                required: true,
                schema: new OA\Schema(type: "integer", example: 1)
            )
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: "name", type: "string", example: "Teclado Mecánico 75% Pro"),
                    new OA\Property(property: "description", type: "string", nullable: true, example: "Actualización de descripción"),
                    new OA\Property(property: "price", type: "number", format: "float", example: 99.99),
                    new OA\Property(property: "stock", type: "integer", example: 20),
                    new OA\Property(property: "is_active", type: "boolean", nullable: true, example: true)
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: "Producto actualizado correctamente"),
            new OA\Response(response: 401, description: "No autorizado"),
            new OA\Response(response: 404, description: "Producto no encontrado"),
            new OA\Response(response: 422, description: "Error de validación")
        ]
    )]
    public function update(Request $request, Product $product): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'price' => ['sometimes', 'required', 'numeric', 'min:0.01'],
            'stock' => ['sometimes', 'required', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        if (isset($validated['name']) && $validated['name'] !== $product->name) {
            $slugBase = Str::slug($validated['name']);
            $slug = $slugBase;
            $counter = 1;

            while (Product::where('slug', $slug)->where('id', '!=', $product->id)->exists()) {
                $slug = "{$slugBase}-{$counter}";
                $counter++;
            }

            $validated['slug'] = $slug;
        }

        $product->update($validated);

        return response()->json([
            'message' => 'Producto actualizado correctamente',
            'data' => $product->fresh(),
        ]);
    }

    #[OA\Delete(
        path: "/api/products/{product}",
        summary: "Eliminar producto",
        tags: ["Productos"],
        security: [["bearerAuth" => []]],
        parameters: [
            new OA\Parameter(
                name: "product",
                in: "path",
                required: true,
                schema: new OA\Schema(type: "integer", example: 1)
            )
        ],
        responses: [
            new OA\Response(response: 200, description: "Producto eliminado correctamente"),
            new OA\Response(response: 401, description: "No autorizado"),
            new OA\Response(response: 404, description: "Producto no encontrado")
        ]
    )]
    public function destroy(Product $product): JsonResponse
    {
        $product->delete();

        return response()->json([
            'message' => 'Producto eliminado correctamente',
        ]);
    }
}
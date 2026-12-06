<?php

namespace App\Http\Controllers;

use OpenApi\Attributes as OA;

#[OA\Info(
version: "1.0.0",
title: "API de E-commerce Segura",
description: "Documentación OpenAPI para autenticación JWT, gestión de productos, órdenes y pagos con Stripe."
)]
#[OA\Server(
url: "http://127.0.0.1:8000",
description: "Servidor de desarrollo local"
)]
#[OA\SecurityScheme(
securityScheme: "bearerAuth",
type: "http",
scheme: "bearer",
bearerFormat: "JWT"
)]
abstract class Controller
{
//
}
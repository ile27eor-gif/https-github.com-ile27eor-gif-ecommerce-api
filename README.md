# E-Commerce REST API (Laravel 12)

API RESTful para gestion de catalogo de productos, ordenes de compra transaccionales, pagos con Stripe y autenticacion mediante JWT, documentada con OpenAPI / Swagger (l5-swagger).

## Stack tecnologico
- Laravel 12, PHP 8.3, MySQL (ecommerce_api)
- Autenticacion JWT (HS256)
- Stripe (stripe/stripe-php - PaymentIntents)
- Documentacion OpenAPI 3 (darkaonline/l5-swagger)

## Instalacion y pruebas
1. Instalar dependencias con composer install.
2. Copiar .env.example a .env, generar APP_KEY y configurar DB, JWT y STRIPE.
3. Ejecutar migraciones y seeders, generar Swagger y abrir /api/documentation.

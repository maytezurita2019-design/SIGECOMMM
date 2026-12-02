<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## SIGECOM

Consulta la [guía funcional y técnica de SIGECOM](docs/guia-sigecom.md) para conocer los módulos, los roles y la instalación local.

Sistema institucional de control de vehículos, vales y consumo de combustible.

No ejecutar migraciones ni scripts de preparación contra la base institucional sin revisar su destino y contar con un despliegue autorizado.

### Migraciones de base de datos

En una base PostgreSQL nueva y vacía, incluye las rutas de retiro para instalar el esquema actual.

```powershell
php artisan migrate --force --path=database/migrations --path=database/migrations/retirar_vista --path=database/migrations/retirar_series_legacy --path=database/migrations/retirar_documento_respaldo
```

Para actualizar una base SIGECOM existente, primero crea y verifica una copia de seguridad y configura `DB_DATABASE` para apuntar a la base correcta. Ejecuta:

```powershell
php artisan sigecom:baseline-existing-schema
php artisan migrate --force
```

El comando de baseline solo registra en `migrations` las tablas y restricciones ya existentes; aborta si no reconoce el esquema completo. Después, Laravel aplica las migraciones de normalización pendientes. No uses `migrate:fresh` ni `migrate:reset` con datos institucionales.

En una base existente, el retiro de las series antiguas se ejecuta por separado, después de retirar la vista `public.vales_combustible`. Antes de aplicarlo, exporta `series_vales`, verifica que ningún vale o lote apunte a esas series y confirma el despliegue.

```powershell
php artisan migrate --force --path=database/migrations/retirar_series_legacy
```

El retiro de `vales_emision.documento_respaldo` se autoriza por separado. Su migración se detiene si encuentra valores guardados o funciones que usan la columna.

### Pruebas locales

Con las dependencias de Composer instaladas, ejecuta desde la carpeta del proyecto en PowerShell:

```powershell
php artisan test --testsuite=Unit
php artisan test tests/Feature/FlujoSolicitudesGamsTest.php
node --test tests/JavaScript/cargas-listado.test.cjs
```

La configuración de PHPUnit usa SQLite en memoria y requiere la extensión `pdo_sqlite` de PHP. Su archivo de arranque bloquea las conexiones PostgreSQL de Laravel antes de abrirlas. Los ensayos específicos de PostgreSQL quedan fuera de estas suites y requieren su propio entorno aislado. Las pruebas de navegador tienen su propia [guía de Selenium](tests/Selenium/README.md) y requieren un servidor aislado.

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework. You can also check out [Laravel Learn](https://laravel.com/learn), where you will be guided through building a modern Laravel application.

If you don't feel like reading, [Laracasts](https://laracasts.com) can help. Laracasts contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

## Laravel Sponsors

We would like to extend our thanks to the following sponsors for funding Laravel development. If you are interested in becoming a sponsor, please visit the [Laravel Partners program](https://partners.laravel.com).

### Premium Partners

- **[Vehikl](https://vehikl.com)**
- **[Tighten Co.](https://tighten.co)**
- **[Kirschbaum Development Group](https://kirschbaumdevelopment.com)**
- **[64 Robots](https://64robots.com)**
- **[Curotec](https://www.curotec.com/services/technologies/laravel)**
- **[DevSquad](https://devsquad.com/hire-laravel-developers)**
- **[Redberry](https://redberry.international/laravel-development)**
- **[Active Logic](https://activelogic.com)**

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).

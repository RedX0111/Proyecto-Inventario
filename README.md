# Sistema Web Local de Inventario Patrimonial — ITEL UNJBG

Plataforma web de despliegue en red local (LAN) para la gestión del inventario, trazabilidad histórica anual, identificación mediante códigos QR (ISO/IEC 18004) y auditoría inmutable de activos tecnológicos del **Instituto de Informática y Telecomunicaciones (ITEL)** de la **Universidad Nacional Jorge Basadre Grohmann (UNJBG)**.

## Características principales

- **Autenticación y control de acceso por roles (`ADMINISTRADOR`, `OPERADOR`)**: Inicio de sesión con DNI o correo institucional y contraseñas cifradas con Bcrypt.
- **Ingesta ETL idempotente**: Sincronización desde Google Sheets (Apps Script) o carga CSV hacia tabla temporal de tránsito (`bd_staging_censo`) con saneamiento de fechas, validación de formatos, huella criptográfica **SHA-256** y cláusula `ON CONFLICT DO NOTHING`.
- **Trazabilidad anual y congelamiento fiscal**: Apertura y cierre de períodos fiscales con bloqueo de modificaciones por política de aplicación (HTTP 403) y disparadores (*triggers*) en PostgreSQL.
- **Bitácora de auditoría inmutable**: Tabla `aud_bitacora_trazabilidad` protegida mediante *trigger* SQL que rechaza sentencias `UPDATE` y `DELETE`.
- **Identificación mediante códigos QR**: Generación vectorial local de etiquetas QR imprimibles/PDF, ficha técnica móvil responsiva y lector QR integrado para red local.
- **Operación 100 % autónoma en LAN**: Recursos visuales y scripts (`Tailwind CSS`, `Alpine.js`, `Chart.js`, `jsQR`) compilados localmente en `public/assets/`, sin dependencia de CDNs externos, con exportación directa a **PDF** y **Microsoft Excel (`.xlsx`)**.

## Documentación

Consulta el manual completo paso a paso en [GUIA_INSTALACION.md](GUIA_INSTALACION.md).

## Inicio rápido

```bash
composer install --no-dev --optimize-autoloader
cp .env.example .env
php artisan key:generate
php artisan migrate --seed --force
php artisan serve --host=0.0.0.0 --port=8000
```

# Guía de Instalación y Despliegue del Sistema

**Proyecto:** Sistema Web Local para la Gestión de Inventario, Trazabilidad Anual y Control del Estado Operativo de Activos Tecnológicos  
**Institución:** Instituto de Informática y Telecomunicaciones (ITEL — UNJBG)  
**Arquitectura:** Cliente-Servidor en Red de Área Local (LAN) — Laravel 12 (PHP 8.2+) + PostgreSQL 15/16

---

## 1. Requisitos Previos

### 1.1. Requisitos de Hardware (Servidor Local LAN)
| Componente | Mínimo | Recomendado |
| :--- | :--- | :--- |
| **Procesador** | Dual-Core 2.0 GHz (x64) | Quad-Core 2.4 GHz o superior |
| **Memoria RAM** | 4 GB | 8 GB |
| **Almacenamiento** | 10 GB libres (SSD) | 30 GB libres (SSD, incluye respaldos) |
| **Red** | Interfaz Ethernet 100 Mbps en LAN | Gigabit Ethernet + Punto de acceso Wi-Fi institucional |

### 1.2. Requisitos de Software
- **Sistema Operativo:** Linux (Ubuntu Server 22.04/24.04 LTS o Debian 12 — entorno LAPP) o Windows 10/11/Server con XAMPP 8.2+.
- **PHP:** Versión **8.2** o superior con las siguientes extensiones habilitadas en `php.ini`:
  - `pdo_pgsql` y `pgsql` *(conexión con PostgreSQL)*
  - `zip` y `xml` / `xmlwriter` *(generación nativa de reportes Excel `.xlsx`)*
  - `dom` y `mbstring` *(renderizado de reportes y etiquetas PDF con DomPDF)*
  - `openssl`, `curl`, `fileinfo`, `ctype`, `tokenizer`
- **Motor de Base de Datos:** **PostgreSQL 15** o **PostgreSQL 16** (codificación `UTF8`).
- **Servidor HTTP:** Apache 2.4 (`mod_rewrite` habilitado) o Nginx + `php-fpm`.
- **Gestor de dependencias PHP:** Composer 2.6+.
- **Node.js (Opcional):** Node.js 20+ y NPM *(solo necesario si se desea modificar y recompilar estilos o scripts, ya que el proyecto incluye los artefactos listos para producción offline en `public/assets/`)*.

---

## 2. Preparación de la Base de Datos en PostgreSQL

1. Accede a la consola de PostgreSQL (`psql`) o a **pgAdmin 4** con el superusuario `postgres`:
   ```bash
   psql -U postgres
   ```
2. Crea un usuario dedicado para la aplicación y la base de datos institucional en UTF-8:
   ```sql
   CREATE USER itel_app WITH PASSWORD 'CambiarPorClaveSegura_2026!';
   CREATE DATABASE inventario_patrimonial
       WITH OWNER = itel_app
       ENCODING = 'UTF8'
       TEMPLATE = template0;
   GRANT ALL PRIVILEGES ON DATABASE inventario_patrimonial TO itel_app;
   \c inventario_patrimonial
   GRANT ALL ON SCHEMA public TO itel_app;
   ```
3. **Endurecimiento de acceso (`pg_hba.conf`)**: Verifica que en el archivo `pg_hba.conf` de PostgreSQL las conexiones locales exijan autenticación cifrada `scram-sha-256`:
   ```text
   # TYPE  DATABASE                 USER       ADDRESS         METHOD
   host    inventario_patrimonial   itel_app   127.0.0.1/32    scram-sha-256
   ```
   Si realizas cambios en `pg_hba.conf`, recarga el servicio de PostgreSQL.

---

## 3. Instalación de la Aplicación

### Escenario A: Instalación en Windows (XAMPP)

1. **Habilitar PostgreSQL y ZIP en PHP de XAMPP**:
   - Abre `C:\xampp\php\php.ini` en un editor de texto.
   - Quita el punto y coma (`;`) inicial de las siguientes líneas:
     ```ini
     extension=pdo_pgsql
     extension=pgsql
     extension=zip
     ```
   - Guarda el archivo y reinicia **Apache** desde el Panel de Control de XAMPP.

2. **Ubicar el código fuente e instalar dependencias**:
   - Coloca el proyecto en `C:\xampp\htdocs\inventario-patrimonial`.
   - Abre PowerShell o CMD en dicha carpeta y ejecuta:
     ```powershell
     cd C:\xampp\htdocs\inventario-patrimonial
     composer install --optimize-autoloader
     Copy-Item .env.example .env
     php artisan key:generate
     ```

### Escenario B: Instalación en Servidor Linux LAPP (Ubuntu / Debian)

1. **Instalar paquetes del entorno LAPP**:
   ```bash
   sudo apt update
   sudo apt install -y apache2 postgresql postgresql-contrib \
       php8.2 php8.2-cli php8.2-fpm php8.2-pgsql php8.2-mbstring \
       php8.2-xml php8.2-zip php8.2-curl unzip git composer
   sudo a2enmod rewrite
   ```

2. **Desplegar el proyecto y asignar permisos**:
   ```bash
   cd /var/www
   sudo mkdir -p inventario-patrimonial
   # Copiar o clonar los archivos del proyecto dentro de /var/www/inventario-patrimonial
   cd /var/www/inventario-patrimonial
   composer install --no-dev --optimize-autoloader
   cp .env.example .env
   php artisan key:generate
   sudo chown -R www-data:www-data storage bootstrap/cache
   sudo chmod -R 775 storage bootstrap/cache
   ```

---

## 4. Configuración de Variables de Entorno (`.env`)

Edita el archivo `.env` en la raíz del proyecto con la IP local del servidor del ITEL y las credenciales de PostgreSQL creadas en el Paso 2:

```ini
APP_NAME="Inventario Patrimonial ITEL"
APP_ENV=production
APP_DEBUG=false
APP_TIMEZONE=America/Lima
# Reemplazar por la IP fija del servidor en la red LAN del ITEL:
APP_URL=http://192.168.1.10

DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=inventario_patrimonial
DB_USERNAME=itel_app
DB_PASSWORD=CambiarPorClaveSegura_2026!

# URL del Web App publicado en Google Apps Script (opcional; solo se usa al sincronizar)
GOOGLE_SHEETS_WEBAPP_URL=https://script.google.com/macros/s/TU_ID_IMPLEMENTACION/exec
```

> **Importante sobre `APP_URL`:** Define aquí la dirección IP fija o dominio interno del servidor en la LAN (por ejemplo `http://192.168.1.10` o `http://192.168.1.10:8000`), ya que las etiquetas con códigos QR codifican automáticamente la ruta hacia la ficha técnica del activo usando esta base.

---

## 5. Creación del Esquema, Triggers y Datos Iniciales

Ejecuta las migraciones y sembradores (*seeders*) desde la terminal en la raíz del proyecto:

```bash
php artisan migrate --seed --force
php artisan optimize
```

Este comando configura de manera automática:
1. Las **tablas normalizadas (3FN)**: catálogos (`mar_marcas`, `mod_modelos`, `col_colores`, `sla_clasificadores`, `bd_estados_fisicos`, `bd_ubicaciones`), seguridad (`bd_roles`, `bd_usuarios`), padrón (`bd_activos_maestro`), trazabilidad anual (`bd_periodos_fiscales`, `cen_censos`, `bd_censo_campo`), tránsito (`bd_staging_censo`) y auditoría (`aud_bitacora_trazabilidad`).
2. Las vistas `v_bd_tabla_master` y `cla_clasificadores`, más los índices de búsqueda y el índice único `ux_bd_staging_censo_hash`.
3. Los **triggers en PostgreSQL**:
   - `trg_bitacora_inmutable`: bloquea cualquier `UPDATE` o `DELETE` sobre `aud_bitacora_trazabilidad`.
   - `trg_periodo_cerrado_censo`: bloquea modificaciones sobre registros asociados a períodos con `per_cerrado = 1`.
4. Las **cuentas iniciales de acceso**:

| Rol | DNI | Correo Institucional | Contraseña Inicial |
| :--- | :--- | :--- | :--- |
| **ADMINISTRADOR** | `12345678` | `admin@admin.com` | `admin123` |
| **OPERADOR** | `87654321` | `operador@itel.unjbg.edu.pe` | `operador123` |

> **Seguridad:** Inmediatamente después del primer inicio de sesión, ingresa a **Gestión de Usuarios** (`/dashboard/usuarios`) y actualiza las contraseñas por defecto.

---

## 6. Publicación en la Red de Área Local (LAN)

### Opción 1: VirtualHost en Apache (Recomendado para Producción)

Crea una configuración de sitio apuntando directamente a la carpeta `public`:

```apache
<VirtualHost *:80>
    ServerName inventario.itel.local
    DocumentRoot "/var/www/inventario-patrimonial/public"

    <Directory "/var/www/inventario-patrimonial/public">
        AllowOverride All
        Require all granted
    </Directory>

    ErrorLog ${APACHE_LOG_DIR}/inventario_itel_error.log
    CustomLog ${APACHE_LOG_DIR}/inventario_itel_access.log combined
</VirtualHost>
```
*(En Windows con XAMPP, coloca el mismo bloque en `C:\xampp\apache\conf\extra\httpd-vhosts.conf` reemplazando `DocumentRoot` y `<Directory>` por `"C:/xampp/htdocs/inventario-patrimonial/public"`).*

### Opción 2: Ejecución directa en LAN para pruebas o demostraciones

Si deseas levantar el servidor de inmediato en toda la red local (incluyendo acceso Wi-Fi para celulares que escaneen etiquetas QR):

```bash
php artisan serve --host=0.0.0.0 --port=8000
```
- Asegúrate de permitir el puerto `80` (Apache) u `8000` en el Firewall del servidor (`ufw allow 80/tcp` en Linux o Regla de entrada TCP en el Firewall de Windows).
- Cualquier computadora o teléfono conectado al Wi-Fi del ITEL podrá ingresar desde su navegador a `http://<IP_DEL_SERVIDOR>:8000` **sin requerir salida a internet**.

---

## 7. Integración con Google Sheets y Tareas Automáticas (Opcional)

### 7.1. Publicación del Endpoint en Google Apps Script
Si los operadores registran levantamientos previos en una hoja de Google Sheets:
1. En la hoja de cálculo, abre **Extensiones → Apps Script**.
2. Publica una función `doGet()` que retorne las filas en JSON (`ContentService.createTextOutput(JSON.stringify({ data: filas })).setMimeType(ContentService.MimeType.JSON)`).
3. Implementa como **Aplicación web** y copia la URL generada en `GOOGLE_SHEETS_WEBAPP_URL` dentro de `.env`, luego ejecuta `php artisan config:clear`.

### 7.2. Sincronización Programada (`Scheduler`) y Respaldos (`pg_dump`)
- **Sincronización manual por consola:**
  ```bash
  php artisan censo:sync
  ```
- **Tarea programada en Linux (`crontab -e`)** para ejecutar el planificador horario de Laravel y un respaldo diario comprimido de PostgreSQL a las 23:00 h:
  ```cron
  * * * * * cd /var/www/inventario-patrimonial && php artisan schedule:run >> /dev/null 2>&1
  0 23 * * * PGPASSWORD="CambiarPorClaveSegura_2026!" pg_dump -U itel_app -h 127.0.0.1 -Fc inventario_patrimonial > /var/backups/itel_inventario_$(date +\%F).dump
  ```

---

## 8. Recompilación de Recursos Frontend (Solo en caso de cambios de código UI)

El sistema ya incluye los paquetes compilados localmente en `public/assets/app.css` y `public/assets/app.js`. Solo si en el futuro se modifica `resources/css/app.css`, `resources/js/app.js` o clases de las vistas Blade, ejecuta:

```bash
npm install
npm run build
php artisan view:clear
```

---

## 9. Verificación Post-Instalación y Solución de Problemas

### 9.1. Verificación automatizada de los 10 casos de prueba (`CP-01` a `CP-10`)
En un entorno de desarrollo (con dependencias `require-dev` instaladas y extensión `pdo_sqlite` activa), ejecuta:

```bash
php artisan test
```
Todos los casos de prueba funcionales, de seguridad, QR, reportes PDF/Excel, cierre fiscal e inmutabilidad deben mostrarse en estado **`PASS`**.

### 9.2. Problemas comunes y solución rápida

| Síntoma | Causa | Solución |
| :--- | :--- | :--- |
| `could not find driver (Connection: pgsql)` | Extensión PostgreSQL deshabilitada en PHP | Descomentar `extension=pdo_pgsql` y `extension=pgsql` en `php.ini` y reiniciar Apache. |
| Error `500` al abrir la página tras copiar archivos | Falta `APP_KEY` o permisos en `storage/` | Ejecutar `php artisan key:generate`, `php artisan optimize:clear` y dar permisos de escritura a `storage/` y `bootstrap/cache/`. |
| No abre la cámara en vivo desde el celular por IP `http://192.168.x.x` | Los navegadores móviles restringen WebRTC en vivo sobre HTTP sin certificado TLS | Usar el botón verde **📸 Capturar Foto de QR (Móvil LAN)** incluido en el modal de escaneo (opera sobre HTTP estándar), o habilitar HTTPS interno en Apache/Nginx. |
| No se reflejan cambios en `.env` | Configuración cacheada en producción | Ejecutar `php artisan config:clear` y `php artisan config:cache`. |

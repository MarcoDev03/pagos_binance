# Binance Ops Admin — Sistema Administrativo Privado (Laravel 13 + MySQL)

Aplicación administrativa privada desarrollada en **Laravel 13**, **PHP 8.3+**, **MySQL 8.0+**, **Bootstrap 5** y **Chart.js** para conectar, consultar, almacenar, sincronizar, analizar y auditar operaciones financieras procedentes de las API oficiales de Binance.

> **Importante:** Este sistema es exclusivamente un panel administrativo privado con autenticación, control por roles/permisos y consultas de solo lectura hacia Binance. No incluye sitio web público ni habilita retiros, transferencias u órdenes de trading desde la interfaz.

---

## 1. Requisitos del sistema

- **PHP:** `>= 8.3` (extensiones: `bcmath`, `ctype`, `curl`, `dom`, `fileinfo`, `intl`, `mbstring`, `openssl`, `pdo_mysql`, `tokenizer`, `xml`, `zip`)
- **Composer:** `>= 2.6`
- **MySQL:** `>= 8.0` (motor InnoDB, charset `utf8mb4`)
- **Laragon / Servidor Web:** Apache o Nginx apuntando a `public/` (o `php artisan serve` en local)

---

## 2. Instalación

```bash
# 1. Instalar dependencias PHP
composer install

# 2. Copiar archivo de entorno si no existe
cp .env.example .env

# 3. Generar clave de cifrado de la aplicación (imprescindible para cifrar API Keys/Secrets)
php artisan key:generate
```

*(En Windows/Laragon con múltiples versiones de PHP, asegúrate de ejecutar `php` con PHP 8.3+, por ejemplo `C:\laragon\bin\php\php-8.3.13-nts-Win32-vs16-x64\php.exe`.)*

---

## 3. Configuración de `.env`

Edita `.env` con tus credenciales de MySQL y el usuario administrador inicial:

```env
APP_NAME="Binance Admin"
APP_ENV=local
APP_URL=http://localhost:8000
APP_LOCALE=es
APP_FALLBACK_LOCALE=es

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=binance_admin
DB_USERNAME=root
DB_PASSWORD=

QUEUE_CONNECTION=database
SESSION_DRIVER=database
CACHE_STORE=database

ADMIN_NAME="Administrador Principal"
ADMIN_EMAIL=admin@binanceadmin.local
ADMIN_PASSWORD=TuPasswordSeguro123!

BINANCE_DEFAULT_ENV=production
BINANCE_RECV_WINDOW=5000
BINANCE_REQUEST_TIMEOUT=20
```

---

## 4. Creación de la base de datos

Puedes crear la base de datos desde MySQL o phpMyAdmin:

```sql
CREATE DATABASE IF NOT EXISTS `binance_admin`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
```

Tienes **dos métodos equivalentes y coherentes** para crear las tablas:

### Opción A: Mediante migraciones Laravel (recomendado en desarrollo)

```bash
php artisan migrate
```

### Opción B: Importación SQL independiente (`database/binance_admin.sql`)

El archivo [`database/binance_admin.sql`](database/binance_admin.sql) contiene el esquema completo (ordenado por dependencias de llaves foráneas, tipos `DECIMAL(24,8)` para montos monetarios, índices y restricciones `UNIQUE`) listo para importarse desde **phpMyAdmin** (pestaña *Importar*) o mediante CLI:

```bash
mysql -u root -p < database/binance_admin.sql
```

---

## 5. Creación del usuario administrador inicial, roles y catálogo base

Ejecuta el seeder principal (lee `ADMIN_NAME`, `ADMIN_EMAIL` y `ADMIN_PASSWORD` desde `.env`):

```bash
php artisan db:seed
```

Esto crea:
- Roles (`super_admin`, `operator`, `auditor`) y sus 19 permisos granulares.
- El usuario administrador inicial vinculado a `super_admin`.
- El catálogo base de activos (`USDT`, `USDC`, `FDUSD`, `BTC`, `ETH`, `BNB`, `SOL`, `XRP`, `TRX`).
- La conexión inicial de Binance en estado `unconfigured`.
- Las configuraciones por defecto en la tabla `settings`.

---

## 6. Configuración de Binance API y permisos necesarios

1. Inicia sesión en `/login` con el usuario creado en el seeder.
2. Dirígete a **Configuración API** (`/admin/binance/configuration`).
3. En tu cuenta de Binance (API Management), crea una API Key con estas recomendaciones obligatorias de seguridad:
   - **Enable Reading:** ACTIVADO (único permiso requerido).
   - **Enable Spot & Margin Trading:** DESACTIVADO.
   - **Enable Withdrawals:** DESACTIVADO.
   - **Restrict access to trusted IPs only:** ACTIVADO con la IP pública de tu servidor.
4. Ingresa `API Key` y `API Secret` (se almacenan cifrados mediante Laravel `Crypt` en MySQL).
5. *(Opcional)* Si utilizas **Binance Pay Merchant OpenAPI** para consultar órdenes puntuales (`POST /binancepay/openapi/v2/order/query`), ingresa también `Binance Pay Certificate-SN` y `Pay Secret Key` (firma HMAC-SHA512).
6. Selecciona los módulos habilitados (`pay`, `p2p`, `spot`, `wallet`) y el entorno (`production` o `testnet`), guarda y presiona **Probar conexión**.

### Endpoints oficiales utilizados y limitaciones documentadas

- **Spot (`BinanceSpotService`)**:
  - `GET /api/v3/ping`, `GET /api/v3/time`, `GET /api/v3/account`
  - `GET /api/v3/allOrders`, `GET /api/v3/myTrades`
  - *Limitación oficial de Binance:* `/api/v3/allOrders` y `/api/v3/myTrades` exigen el parámetro `symbol` por petición. Los pares consultados se configuran en **Ajustes generales** (`spot_symbols`).
- **P2P / C2C (`BinanceP2PService`)**:
  - `GET /sapi/v1/c2c/orderMatch/listUserOrderHistory` (`BUY` y `SELL`)
  - *Limitación oficial de Binance:* Solo disponible en `production` (no soportado en Spot Testnet), máximo 30 días por ventana y 6 meses de histórico. El servicio segmenta automáticamente rangos mayores en bloques de 29 días.
- **Binance Pay (`BinancePayService`)**:
  - Historial personal/cuenta: `GET /sapi/v1/pay/transactions` (HMAC-SHA256, `production`).
  - Consulta de orden Merchant: `POST /binancepay/openapi/v2/order/query` (HMAC-SHA512 con cabeceras `BinancePay-Timestamp`, `BinancePay-Nonce`, `BinancePay-Certificate-SN`, `BinancePay-Signature`).
- **Billetera (`BinanceWalletService`)**:
  - Depósitos: `GET /sapi/v1/capital/deposit/hisrec` (bloques máx. 90 días).
  - Retiros: `GET /sapi/v1/capital/withdraw/history` (bloques máx. 90 días).
  - Transferencias universales: `GET /sapi/v1/asset/transfer` (por cada `type` configurado en `config/binance.php`).

---

## 7. Comandos de sincronización manual

```bash
php artisan binance:sync-balances
php artisan binance:sync-pay
php artisan binance:sync-p2p
php artisan binance:sync-spot
php artisan binance:sync-wallet
```

Opciones soportadas en todos los comandos:
- `--connection=1` (ID específico de conexión)
- `--from=2026-01-01 --to=2026-01-31` (rango de fechas cuando el endpoint lo admite)

---

## 8. Configuración de Colas y Laravel Scheduler

### Worker de colas (para sincronizaciones en segundo plano desde la UI)

```bash
php artisan queue:work --tries=3 --timeout=240
```

### Scheduler (sincronización automática programada en `routes/console.php`)

Configura un Cron (Linux) o Programador de Tareas (Windows) ejecutando cada minuto:

```bash
* * * * * cd /ruta/al/proyecto && php artisan schedule:run >> /dev/null 2>&1
```

En Windows (desarrollo local) puedes probar el planificador con:

```bash
php artisan schedule:work
```

---

## 9. Pruebas automatizadas

Configura la base de datos de pruebas `binance_admin_test` (definida en `phpunit.xml`) y ejecuta:

```bash
php artisan test
```

---

## 10. Solución de errores comunes

- **`Timestamp for this request is outside of the recvWindow` (código `-1021`):** Desfase horario del servidor respecto a Binance. El cliente calcula automáticamente el `serverTime` offset contra `/api/v3/time`, pero se recomienda mantener sincronizado el reloj NTP del sistema operativo.
- **`El endpoint /sapi/* solo está disponible en entorno Production`:** Spot Testnet (`testnet.binance.vision`) no expone endpoints `/sapi/v1/*` (Wallet, C2C, Pay SAPI). Cambia el entorno a `production` para esos módulos.
- **`Invalid API-key, IP, or permissions for action` (código `-2015`):** Verifica que la API Key esté activa, tenga *Enable Reading* habilitado y la IP pública del servidor esté autorizada en la lista blanca de Binance.
- **Error `1022` Signature for this request is not valid:** Verifica que no haya espacios adicionales en el API Secret y vuelve a guardarlo en **Configuración API**.
- **Las sincronizaciones en cola quedan pendientes:** Asegúrate de mantener ejecutándose `php artisan queue:work`, o selecciona el modo *Ejecución inmediata (Síncrona)* en el módulo **Sincronización**.

# Cómo consumir la API de cillatfiles

Guía, endpoint por endpoint, para los sistemas que guardan archivos en cillatfiles y para pruebas desde Postman. Cada endpoint trae su **Request** (cabeceras, campos o parámetros) y su **Response**. El contrato interno de facturación está más detallado en [BILLING_FILES_API.md](BILLING_FILES_API.md).

## Reglas generales

| Tema | Regla |
|---|---|
| URL base | `http://127.0.0.1:8001` en local. Todas las rutas empiezan con `/api/v1`. |
| Autenticación | `Authorization: Bearer <STORAGE_API_KEY>`, el valor definido en el `.env` de cillatfiles. Es el mismo token para todos los sistemas, incluido fact_cillat (que lo guarda en `STORAGE_SERVICE_TOKEN`). |
| Sin token | Solo `GET /api/v1/status` y las **lecturas** de archivos públicos (exists, info, preview, download). |
| Formato de envío | Las subidas van en `multipart/form-data` porque llevan archivos. Las consultas y eliminaciones van con parámetros en la URL (`?path=…`). Ningún endpoint recibe body JSON. |
| Archivo | `path` es la ruta relativa que devuelve la subida (ej. `clientes/documentos/0f1e….pdf`). Se usa en todas las demás operaciones. |
| Límites | Tamaño por archivo según `STORAGE_MAX_FILE_SIZE` (en KB; 204800 = 200 MB) y 10 archivos por subida múltiple (`STORAGE_MAX_FILES`). En facturación, 10 MB por archivo. |

Cabeceras de las peticiones con token:

```http
Authorization: Bearer valor-de-STORAGE_API_KEY
Accept: application/json
```

### Formato de respuesta

| Código | Cuándo |
|---|---|
| 200 / 201 | Correcto / archivo creado |
| 401 | Token ausente o incorrecto |
| 404 | El archivo no existe |
| 403 | Carpeta `billing`, reservada para facturación |
| 409 | Ya existe algo en ese destino, o la carpeta no está vacía |
| 415 | Vista previa de un formato que no se muestra en el navegador |
| 422 | Validación |
| 429 | Más de 60 lecturas públicas por minuto desde la misma IP, sin token |

**401**

```json
{ "success": false, "message": "Acceso no autorizado." }
```

**422**

```json
{ "message": "El directorio no es válido.", "errors": { "directory": ["El directorio no es válido."] } }
```

---

## 1. Estado del servicio

**Request**

```http
GET /api/v1/status
```

Sin token y sin parámetros.

**Response 200**

```json
{ "success": true, "service": "Storage Service", "version": "1.0.0", "status": "running" }
```

---

## 2. Archivos privados (`storage/app/private`)

Todas las operaciones exigen token. El archivo se guarda con un **nombre UUID** y su extensión original, salvo que se envíe `name`. Se acepta cualquier tipo de archivo.

### 2.1 Subir un archivo

**Request**

```http
POST /api/v1/files/private/upload
Authorization: Bearer valor-de-STORAGE_API_KEY
Accept: application/json
Content-Type: multipart/form-data
```

| Campo (form-data) | Tipo | Ejemplo | Regla |
|---|---|---|---|
| `file` | File | `contrato.pdf` | obligatorio, máx. `STORAGE_MAX_FILE_SIZE` |
| `directory` | Text | `clientes/documentos` | obligatorio, letras, números, `-`, `_` separados por `/`, máx. 200 |
| `name` | Text | `contrato-125.pdf` | opcional, nombre final con extensión. Sin `name` se usa un UUID |
| `overwrite` | Text | `1` | opcional. Sin esto, si `name` ya existe responde 409 |

**Response 201**

```json
{
  "success": true,
  "message": "Archivo almacenado correctamente.",
  "data": {
    "original_name": "contrato.pdf",
    "stored_name": "0f1e2d3c-4b5a-4968-8776-655443322110.pdf",
    "directory": "clientes/documentos",
    "path": "clientes/documentos/0f1e2d3c-4b5a-4968-8776-655443322110.pdf",
    "extension": "pdf",
    "mime_type": "application/pdf",
    "size": 182344,
    "visibility": "private"
  }
}
```

Guarda `data.path` en tu sistema.

### 2.2 Subir varios archivos

**Request**

```http
POST /api/v1/files/private/upload-multiple
Authorization: Bearer valor-de-STORAGE_API_KEY
Accept: application/json
Content-Type: multipart/form-data
```

| Campo (form-data) | Tipo | Ejemplo |
|---|---|---|
| `files[]` | File | `foto1.jpg` |
| `files[]` | File | `foto2.jpg` |
| `directory` | Text | `productos/125` |

Se repite `files[]` por cada archivo, hasta 10. Si uno falla, no queda ninguno guardado.

**Response 201**

```json
{
  "success": true,
  "message": "Archivos almacenados correctamente.",
  "data": [
    {
      "original_name": "foto1.jpg",
      "stored_name": "6a7b8c9d-….jpg",
      "directory": "productos/125",
      "path": "productos/125/6a7b8c9d-….jpg",
      "extension": "jpg",
      "mime_type": "image/jpeg",
      "size": 245781,
      "visibility": "private"
    },
    {
      "original_name": "foto2.jpg",
      "stored_name": "1d2e3f4a-….jpg",
      "directory": "productos/125",
      "path": "productos/125/1d2e3f4a-….jpg",
      "extension": "jpg",
      "mime_type": "image/jpeg",
      "size": 198034,
      "visibility": "private"
    }
  ]
}
```

### 2.3 Saber si existe

**Request**

```http
GET /api/v1/files/private/exists?path=clientes/documentos/0f1e2d3c-4b5a-4968-8776-655443322110.pdf
```

| Parámetro (URL) | Regla |
|---|---|
| `path` | obligatorio, al menos una carpeta (`carpeta/archivo.ext`), solo letras, números, `-`, `_`, `/`, máx. 500 |

**Response 200**

```json
{ "success": true, "data": { "exists": true } }
```

### 2.4 Información del archivo

**Request**

```http
GET /api/v1/files/private/info?path=clientes/documentos/0f1e2d3c-4b5a-4968-8776-655443322110.pdf
```

**Response 200**

```json
{
  "success": true,
  "data": {
    "stored_name": "0f1e2d3c-4b5a-4968-8776-655443322110.pdf",
    "directory": "clientes/documentos",
    "path": "clientes/documentos/0f1e2d3c-4b5a-4968-8776-655443322110.pdf",
    "extension": "pdf",
    "mime_type": "application/pdf",
    "size": 182344,
    "visibility": "private",
    "last_modified": "2026-12-18T10:30:00-05:00"
  }
}
```

**Response 404:** el archivo no existe.

### 2.5 Vista previa

**Request**

```http
GET /api/v1/files/private/preview?path=clientes/documentos/0f1e2d3c-4b5a-4968-8776-655443322110.pdf
```

**Response 200:** el archivo en línea (binario), para mostrar en el navegador. Funciona con imágenes, PDF, video, audio y texto; con otro formato responde **415**.

### 2.6 Descargar

**Request**

```http
GET /api/v1/files/private/download?path=clientes/documentos/0f1e2d3c-4b5a-4968-8776-655443322110.pdf
```

**Response 200:** el archivo como descarga (binario). En Postman usa **Send and Download**.

### 2.7 Eliminar

**Request**

```http
DELETE /api/v1/files/private?path=clientes/documentos/0f1e2d3c-4b5a-4968-8776-655443322110.pdf
```

**Response 200**

```json
{ "success": true, "message": "Archivo eliminado correctamente." }
```

---

## 3. Archivos públicos (`storage/app/public`)

Mismas peticiones que en privados (2.1 a 2.7), cambiando `/files/private` por `/files/public`. Hay tres diferencias:

| Operación | Token |
|---|---|
| `POST /api/v1/files/public/upload` | sí |
| `POST /api/v1/files/public/upload-multiple` | sí |
| `DELETE /api/v1/files/public?path=…` | sí |
| `GET /api/v1/files/public/exists?path=…` | **no** (60 por minuto por IP) |
| `GET /api/v1/files/public/info?path=…` | **no** |
| `GET /api/v1/files/public/preview?path=…` | **no** |
| `GET /api/v1/files/public/download?path=…` | **no** |

La subida devuelve además `url`, un enlace directo y público al archivo:

**Request**

```http
POST /api/v1/files/public/upload
Authorization: Bearer valor-de-STORAGE_API_KEY
Accept: application/json
Content-Type: multipart/form-data
```

| Campo (form-data) | Tipo | Ejemplo |
|---|---|---|
| `file` | File | `logo.png` |
| `directory` | Text | `empresas/logos` |

**Response 201**

```json
{
  "success": true,
  "message": "Archivo almacenado correctamente.",
  "data": {
    "original_name": "logo.png",
    "stored_name": "5e6f7a8b-….png",
    "directory": "empresas/logos",
    "path": "empresas/logos/5e6f7a8b-….png",
    "extension": "png",
    "mime_type": "image/png",
    "size": 20480,
    "visibility": "public",
    "url": "http://127.0.0.1:8001/storage/empresas/logos/5e6f7a8b-….png"
  }
}
```

En público no se aceptan archivos ejecutables ni páginas (`php`, `sh`, `html`...; lista en `config/storage.php`): responden 422.

Usa público solo para lo que cualquiera puede ver, como imágenes de productos o logos. Contratos y documentos van en privado.

---

## 4. Rutas antiguas (compatibilidad)

Mismas peticiones y respuestas que en privados (sección 2), sin `/private` en la URL:

```http
POST   /api/v1/files/upload                     (form-data: file, directory)
POST   /api/v1/files/upload-multiple            (form-data: files[], directory)
GET    /api/v1/files/exists?path=…
GET    /api/v1/files/info?path=…
GET    /api/v1/files/preview?path=…
GET    /api/v1/files/download?path=…
DELETE /api/v1/files?path=…
```

Exigen token. Se mantienen para los sistemas que ya las usan; en integraciones nuevas usa `/files/private`.

---

## 5. Facturación electrónica (`/api/v1/billing/files`)

La usa **fact_cillat** de forma automática para archivar XML, ZIP, CDR y PDF de cada comprobante. Es distinta a las anteriores:

- **Nombre del archivo:** no se usan nombres UUID. El archivo conserva su nombre oficial (`20XXXXXXXXX-01-F001-1.xml`).
- **Ruta:** no se envía. El servidor la arma con los metadatos:
  `billing/{ruc}/{sistema}/{entorno_sunat}/{año}/{mes}/{día}/{tipo}/{serie-correlativo}/{xml|zip|cdr|pdf}/{archivo}`.
- **Dónde queda:** en `storage/app/public/billing/`. Se abre sin token en `{APP_URL}/storage/billing/...`. Los demás endpoints no pueden subir, mover ni borrar ahí: responden 403.
- **Repeticiones:** subir dos veces el mismo archivo devuelve 200. Si llega uno distinto al mismo destino, responde 409 y el original no se toca.

### Metadatos (en las tres operaciones)

| Campo | Ejemplo | Regla |
|---|---|---|
| `ruc` | `20XXXXXXXXX` | 11 dígitos |
| `sistema` | `festycenter` | código del sistema emisor |
| `entorno_sunat` | `beta` | `beta` o `produccion` |
| `fecha_emision` | `2026-12-18` | fecha del comprobante (define la carpeta) |
| `tipo_comprobante` | `01` | `01`, `03`, `07`, `08`, `09`, `31`, `20`, `40`, `RC`, `RA` |
| `identificador` | `F001-1` | `SERIE-CORRELATIVO` (RC/RA: `RC-20261218-1`) |
| `tipo_archivo` | `xml` | `xml`, `zip`, `cdr_zip`, `cdr_xml`, `qr`, `pdf_a4` |

**Nombre que debe tener el archivo**, según `tipo_archivo`:

| `tipo_archivo` | Nombre |
|---|---|
| `xml` / `zip` | `20XXXXXXXXX-01-F001-1.xml` / `.zip` |
| `cdr_xml` / `cdr_zip` | `R-20XXXXXXXXX-01-F001-1.xml` / `.zip` |
| `qr` | `20XXXXXXXXX-01-F001-1-QR.png` |
| `pdf_a4` | `20XXXXXXXXX-01-F001-1-A4.pdf` |

### 5.1 Subir

**Request**

```http
POST /api/v1/billing/files/upload
Authorization: Bearer valor-de-STORAGE_API_KEY
Accept: application/json
Content-Type: multipart/form-data
```

| Campo (form-data) | Tipo | Ejemplo |
|---|---|---|
| `file` | File | `20XXXXXXXXX-01-F001-1.xml` |
| `checksum` | Text | `3a7bd3e2360a3d29eea436fcfb7e44c735d117c42d1c1835420b6b9942dd4f1b` |
| `ruc` | Text | `20XXXXXXXXX` |
| `sistema` | Text | `festycenter` |
| `entorno_sunat` | Text | `beta` |
| `fecha_emision` | Text | `2026-12-18` |
| `tipo_comprobante` | Text | `01` |
| `identificador` | Text | `F001-1` |
| `tipo_archivo` | Text | `xml` |

- `checksum`: SHA-256 del archivo, en hexadecimal **minúscula**.
- El contenido debe corresponder al tipo: XML empieza con `<`, ZIP con `PK` y PDF con `%PDF-`.

**Response 201** (nuevo) / **200** (ya estaba con el mismo contenido)

```json
{
  "success": true,
  "message": "Archivo almacenado correctamente.",
  "data": {
    "original_name": "20XXXXXXXXX-01-F001-1.xml",
    "stored_name": "20XXXXXXXXX-01-F001-1.xml",
    "directory": "billing/20XXXXXXXXX/festycenter/beta/2026/12/18/facturas/F001-1/xml",
    "path": "billing/20XXXXXXXXX/festycenter/beta/2026/12/18/facturas/F001-1/xml/20XXXXXXXXX-01-F001-1.xml",
    "size": 4123,
    "checksum": "3a7bd3e2360a3d29eea436fcfb7e44c735d117c42d1c1835420b6b9942dd4f1b",
    "mime_type": "application/xml",
    "visibility": "public"
  }
}
```

**Response 409:** hay otro contenido en ese destino y no se modificó. **Response 422:** el nombre, el checksum, los metadatos o el contenido son inválidos.

### 5.2 Verificar

**Request**

```http
GET /api/v1/billing/files/verify?ruc=20XXXXXXXXX&sistema=festycenter&entorno_sunat=beta&fecha_emision=2026-12-18&tipo_comprobante=01&identificador=F001-1&tipo_archivo=xml
Authorization: Bearer valor-de-STORAGE_API_KEY
Accept: application/json
```

| Parámetro (URL) | Ejemplo |
|---|---|
| `ruc` | `20XXXXXXXXX` |
| `sistema` | `festycenter` |
| `entorno_sunat` | `beta` |
| `fecha_emision` | `2026-12-18` |
| `tipo_comprobante` | `01` |
| `identificador` | `F001-1` |
| `tipo_archivo` | `xml` |

**Response 200** (existe)

```json
{
  "success": true,
  "message": "Archivo verificado.",
  "data": {
    "exists": true,
    "original_name": "20XXXXXXXXX-01-F001-1.xml",
    "stored_name": "20XXXXXXXXX-01-F001-1.xml",
    "directory": "billing/20XXXXXXXXX/festycenter/beta/2026/12/18/facturas/F001-1/xml",
    "path": "billing/20XXXXXXXXX/festycenter/beta/2026/12/18/facturas/F001-1/xml/20XXXXXXXXX-01-F001-1.xml",
    "size": 4123,
    "checksum": "3a7bd3e2360a3d29eea436fcfb7e44c735d117c42d1c1835420b6b9942dd4f1b",
    "mime_type": "application/xml",
    "visibility": "public"
  }
}
```

**Response 200** (no existe)

```json
{
  "success": true,
  "message": "El archivo no existe.",
  "data": {
    "exists": false,
    "stored_name": "20XXXXXXXXX-01-F001-1.xml",
    "directory": "billing/20XXXXXXXXX/festycenter/beta/2026/12/18/facturas/F001-1/xml",
    "path": "billing/20XXXXXXXXX/festycenter/beta/2026/12/18/facturas/F001-1/xml/20XXXXXXXXX-01-F001-1.xml",
    "size": null,
    "checksum": null,
    "mime_type": null,
    "visibility": "public"
  }
}
```

El checksum se recalcula leyendo el archivo guardado. Compáralo con el tuyo para confirmar que está íntegro.

### 5.3 Descargar

**Request**

```http
GET /api/v1/billing/files/download?ruc=20XXXXXXXXX&sistema=festycenter&entorno_sunat=beta&fecha_emision=2026-12-18&tipo_comprobante=01&identificador=F001-1&tipo_archivo=xml
Authorization: Bearer valor-de-STORAGE_API_KEY
```

Mismos parámetros que 5.2.

**Response 200:** el archivo binario con la cabecera `X-Checksum-Sha256`. **Response 404:** no existe.

---

## 6. Consumir desde otro sistema Laravel

```php
use Illuminate\Support\Facades\Http;

$cillat = Http::baseUrl(config('services.cillatfiles.url'))
    ->withToken(config('services.cillatfiles.token'))
    ->acceptJson()
    ->timeout(30);

// Subir a privado (form-data: file + directory)
$respuesta = $cillat
    ->attach('file', file_get_contents($ruta), 'contrato.pdf')
    ->post('/api/v1/files/private/upload', ['directory' => 'clientes/documentos']);

$path = $respuesta->json('data.path');              // guardar en tu base de datos

// Información
$info = $cillat->get('/api/v1/files/private/info', ['path' => $path])->json('data');

// Descargar
$contenido = $cillat->get('/api/v1/files/private/download', ['path' => $path])->body();

// Eliminar
$cillat->delete('/api/v1/files/private?path='.urlencode($path));
```

- **Token:** guárdalo en el `.env` del sistema cliente, nunca en el código.
- **Mostrar archivos privados:** no expongas la URL de cillatfiles al navegador del usuario. Tu sistema descarga el archivo con el token y se lo entrega.
- **Archivos públicos:** se pueden enlazar directamente con `data.url`.

---

## 7. Administrar archivos y carpetas

Para públicos y privados: `{v}` es `public` o `private`. **Todas exigen token.**

| Petición | Parámetros | Qué hace |
|---|---|---|
| `GET /api/v1/files/{v}/list` | `directory`, `recursive`? | Lista los archivos de una carpeta |
| `PATCH /api/v1/files/{v}/move` | `path`, `new_path` | Mueve o renombra un archivo |
| `GET /api/v1/files/{v}/folders` | `directory`, `recursive`? | Lista las subcarpetas |
| `POST /api/v1/files/{v}/folders` | `path` | Crea una carpeta |
| `PATCH /api/v1/files/{v}/folders` | `path`, `new_path` | Mueve o renombra una carpeta |
| `DELETE /api/v1/files/{v}/folders` | `path`, `force`? | Elimina una carpeta; con contenido exige `force=1` |

- `?` = opcional. Los parámetros van en la URL (`?directory=carpinteria/images&recursive=1`). En `POST` y `PATCH` también pueden ir en JSON.
- `directory` es obligatorio: no se lista la raíz, donde están las carpetas de todos los proyectos.
- La carpeta principal de un proyecto (`carpinteria`) no se puede eliminar.
- Una carpeta devuelve `name`, `path`, `parent`, `files_count`, `folders_count` y `last_modified`.

## 8. Una carpeta por proyecto

Todos los proyectos usan el mismo token, así que cada uno debe trabajar dentro de su carpeta:

```
storage/app/
├── public/
│   ├── billing/                          facturación (solo /billing/files escribe aquí)
│   └── carpinteria/{images,videos,profile-photos}/
└── private/
    └── carpinteria/proformas/{año}/{mes}/
```

El token va solo en los backends. Los fronts leen lo público con el enlace directo (`{APP_URL}/storage/carpinteria/...`) y piden lo privado a su propio backend.

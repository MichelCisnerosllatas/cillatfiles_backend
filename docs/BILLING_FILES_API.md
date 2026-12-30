# Contrato `/api/v1/billing/files`: archivo de facturación electrónica

Este contrato es para uso interno entre servicios (fact_cillat → cillatfiles). No modifica los endpoints existentes (`files/private`, `files/public`, `files`), que conservan sus nombres UUID y sus respuestas.

- **Autenticación:** `Authorization: Bearer <STORAGE_API_KEY>`, el mismo token de los demás endpoints de cillatfiles. En fact_cillat ese valor va en `STORAGE_SERVICE_TOKEN`.
- **Disco:** `billing` → `storage/app/public/billing/`. Los demás endpoints no pueden subir, mover ni borrar ahí: responden 403 con cualquier ruta que empiece en `billing`.
- **Lectura pública:** el archivo se abre sin token en `{APP_URL}/storage/{path}`, donde `path` es el que devuelve `/upload`. Requiere haber corrido una vez `php artisan storage:link`. Cualquiera que conozca o deduzca la ruta puede abrirlo.
- **Ruta:** la construye el servidor; no se acepta ninguna ruta del cliente:

```
billing/{ruc}/{sistema}/{entorno_sunat}/{YYYY}/{MM}/{DD}/{tipo}/{identificador}/{categoria}/{archivo}
billing/20614448408/festycenter/produccion/2026/12/16/facturas/F001-2733/xml/20614448408-01-F001-2733.xml
```

## Metadatos (todos obligatorios)

| Campo | Regla |
|---|---|
| `ruc` | 11 dígitos |
| `sistema` | `[a-z0-9][a-z0-9_-]{0,78}[a-z0-9]` (código estable del sistema consumidor) |
| `entorno_sunat` | `beta` \| `produccion` |
| `fecha_emision` | `Y-m-d`, fecha válida (fecha de emisión, no de subida) |
| `tipo_comprobante` | `01` facturas, `03` boletas, `07` notas_credito, `08` notas_debito, `09` guias_remision, `31` guias_remision_transportista, `20` retenciones, `40` percepciones, `RC` resumenes_diarios, `RA` comunicaciones_baja |
| `identificador` | `SERIE-CORRELATIVO` (`F001-2733`), o para RC/RA `RC-YYYYMMDD-N` |
| `tipo_archivo` | `xml`, `zip`, `cdr_zip`, `cdr_xml`, `qr`, `pdf_a4`, `pdf_ticket_80`, `pdf_ticket_58` |

**Nombre esperado:** `RUC-TIPO-IDENT.xml|.zip`, `R-RUC-TIPO-IDENT.zip|.xml` y `RUC-TIPO-IDENT-A4.pdf`. Para RC/RA es `RUC-IDENT.*`.

## POST `/upload` (multipart)

Envía `file`, `checksum` (SHA-256 en hexadecimal minúscula) y los metadatos.

**Validaciones:**
- El nombre original debe coincidir con el nombre esperado.
- Los primeros bytes deben corresponder al tipo: `<` para XML, `PK\x03\x04` para ZIP, `%PDF-` para PDF.
- El SHA-256 se calcula sobre los bytes reales.
- Se rechazan los enlaces simbólicos en el destino y la traversal de rutas.

**Escritura:** se escribe primero un temporal en el mismo directorio y luego se publica con `link()`, que no sobrescribe. Todo ocurre bajo un bloqueo por destino. Con varias instancias, `STORAGE_BILLING_LOCK_STORE` debe apuntar a un store compartido.

| Código | Significado |
|---|---|
| 201 | Archivo nuevo almacenado |
| 200 | Ya existía con el mismo hash (idempotente) |
| 409 | Existe un archivo distinto en el destino; no se modifica |
| 422 | Validación (nombre, checksum, metadatos, contenido) |
| 401 | Token inválido |
| 503 | Destino bloqueado o almacenamiento no disponible; reintentar |

**Respuesta:**

```json
{"success":true,"message":"...","data":{"original_name":"...","stored_name":"...","directory":"billing/...","path":"billing/.../archivo.xml","size":123,"checksum":"...","mime_type":"application/xml","visibility":"public"}}
```

## GET `/verify?{metadatos}`

Devuelve 200 con `data.exists`, `size` y `checksum` (SHA-256 recalculado sobre el archivo almacenado). Las respuestas de error son 422 y 401.

## GET `/download?{metadatos}`

- **200:** descarga binaria interna, con la cabecera `X-Checksum-Sha256`.
- **404:** no existe.
- **422 / 401:** validación o token.

fact_cillat convierte esta descarga a JSON Base64. El front no la necesita: abre el archivo directo con la lectura pública.

**Límite:** `STORAGE_BILLING_MAX_FILE_SIZE` (KB, por defecto 10240).

## Colección de Postman (todos los endpoints de cillatfiles)

Copia el JSON del final de esta sección y en Postman ve a **Import → Raw text**, pega y presiona **Import**. Se crea la colección **cillatfiles API v1**. Incluye los endpoints existentes (privados, públicos y rutas antiguas) y los de facturación.

### Variables de la colección

| Variable | Para qué | Valor inicial |
|---|---|---|
| `base_url` | URL de cillatfiles | `http://127.0.0.1:8001` |
| `storage_token` | Valor de `STORAGE_API_KEY` del `.env` de cillatfiles; va como `Authorization: Bearer` | `valor-de-STORAGE_API_KEY` |
| `directorio` | Carpeta para las subidas privadas y públicas | `pruebas/postman` |
| `path_privado`, `path_publico` | Se llenan solas con el `data.path` que devuelve cada subida | vacío |
| `ruc`, `sistema`, `entorno_sunat`, `fecha_emision`, `tipo_comprobante`, `identificador` | Metadatos del comprobante para los endpoints de facturación | `20100000009`, `festycenter`, `beta`, `2026-12-18`, `01`, `F001-1` |
| `checksum` | SHA-256 del archivo a subir por `billing/files/upload` | vacío |

El token está definido una sola vez en la colección y las peticiones lo heredan. Las lecturas de archivos públicos y `status` van sin token.

### Contenido

| Carpeta | Peticiones |
|---|---|
| (raíz) | Estado del servicio (`GET /api/v1/status`, sin token) |
| 1. Archivos privados | Subir · Subir varios · Existe · Información · Vista previa · Descargar · Eliminar |
| 2. Archivos públicos | Igual que privados. Existe, información, vista previa y descarga son sin token |
| 3. Rutas antiguas | Las mismas siete operaciones en `/api/v1/files` (compatibilidad) |
| 4. Facturación electrónica | Subir archivo de comprobante · Verificar · Descargar |

### Probar los endpoints de facturación a mano

Normalmente los usa solo fact_cillat. Para probarlos desde Postman:

1. Ajusta los metadatos en las variables y `tipo_archivo` en cada petición (`xml`, `zip`, `cdr_zip`, `cdr_xml`, `qr`, `pdf_a4`).
2. El archivo debe llamarse como el nombre esperado; con los valores iniciales es `20100000009-01-F001-1.xml`. Su primer byte debe ser `<` (XML), `PK` (ZIP) o `%PDF-` (PDF).
3. `checksum` es el SHA-256 del archivo en **minúsculas**. Postman no puede calcularlo de un archivo adjunto. Obtén el valor con cualquier calculadora SHA-256 de archivos, o en PowerShell con `(Get-FileHash archivo.xml -Algorithm SHA256).Hash.ToLower()`.
4. **Verificar** y **Descargar** usan los mismos metadatos, en la URL.

Las respuestas binarias (vista previa y descargas) se guardan con **Send and Download**.

### JSON de la colección (Postman v2.1)

```json
{
    "info": {
        "name": "cillatfiles API v1",
        "description": "Servicio de almacenamiento. Autenticación Bearer con STORAGE_API_KEY (variable storage_token). Ver docs/BILLING_FILES_API.md.",
        "schema": "https://schema.getpostman.com/json/collection/v2.1.0/collection.json"
    },
    "auth": {
        "type": "bearer",
        "bearer": [
            {
                "key": "token",
                "value": "{{storage_token}}",
                "type": "string"
            }
        ]
    },
    "variable": [
        {
            "key": "base_url",
            "value": "http://127.0.0.1:8001"
        },
        {
            "key": "storage_token",
            "value": "valor-de-STORAGE_API_KEY"
        },
        {
            "key": "directorio",
            "value": "pruebas/postman"
        },
        {
            "key": "path_privado",
            "value": ""
        },
        {
            "key": "path_publico",
            "value": ""
        },
        {
            "key": "ruc",
            "value": "20100000009"
        },
        {
            "key": "sistema",
            "value": "festycenter"
        },
        {
            "key": "entorno_sunat",
            "value": "beta"
        },
        {
            "key": "fecha_emision",
            "value": "2026-12-18"
        },
        {
            "key": "tipo_comprobante",
            "value": "01"
        },
        {
            "key": "identificador",
            "value": "F001-1"
        },
        {
            "key": "checksum",
            "value": ""
        }
    ],
    "item": [
        {
            "name": "Estado del servicio",
            "request": {
                "method": "GET",
                "header": [
                    {
                        "key": "Accept",
                        "value": "application/json"
                    }
                ],
                "url": {
                    "raw": "{{base_url}}/api/v1/status",
                    "host": [
                        "{{base_url}}"
                    ],
                    "path": [
                        "api",
                        "v1",
                        "status"
                    ]
                },
                "description": "Sin token.",
                "auth": {
                    "type": "noauth"
                }
            }
        },
        {
            "name": "1. Archivos privados (con token)",
            "item": [
                {
                    "name": "Subir archivo",
                    "request": {
                        "method": "POST",
                        "header": [
                            {
                                "key": "Accept",
                                "value": "application/json"
                            }
                        ],
                        "url": {
                            "raw": "{{base_url}}/api/v1/files/private/upload",
                            "host": [
                                "{{base_url}}"
                            ],
                            "path": [
                                "api",
                                "v1",
                                "files",
                                "private",
                                "upload"
                            ]
                        },
                        "description": "Devuelve data.path (nombre UUID); se guarda en la variable path_privado.",
                        "body": {
                            "mode": "formdata",
                            "formdata": [
                                {
                                    "key": "file",
                                    "type": "file",
                                    "src": []
                                },
                                {
                                    "key": "directory",
                                    "value": "{{directorio}}",
                                    "type": "text"
                                }
                            ]
                        }
                    },
                    "event": [
                        {
                            "listen": "test",
                            "script": {
                                "type": "text/javascript",
                                "exec": [
                                    "const body = pm.response.json();",
                                    "const data = Array.isArray(body.data) ? body.data[0] : body.data;",
                                    "if (body.success && data && data.path) { pm.collectionVariables.set('path_privado', data.path); }"
                                ]
                            }
                        }
                    ]
                },
                {
                    "name": "Subir varios archivos",
                    "request": {
                        "method": "POST",
                        "header": [
                            {
                                "key": "Accept",
                                "value": "application/json"
                            }
                        ],
                        "url": {
                            "raw": "{{base_url}}/api/v1/files/private/upload-multiple",
                            "host": [
                                "{{base_url}}"
                            ],
                            "path": [
                                "api",
                                "v1",
                                "files",
                                "private",
                                "upload-multiple"
                            ]
                        },
                        "description": "Agregue más filas files[] para más archivos.",
                        "body": {
                            "mode": "formdata",
                            "formdata": [
                                {
                                    "key": "files[]",
                                    "type": "file",
                                    "src": []
                                },
                                {
                                    "key": "files[]",
                                    "type": "file",
                                    "src": []
                                },
                                {
                                    "key": "directory",
                                    "value": "{{directorio}}",
                                    "type": "text"
                                }
                            ]
                        }
                    },
                    "event": [
                        {
                            "listen": "test",
                            "script": {
                                "type": "text/javascript",
                                "exec": [
                                    "const body = pm.response.json();",
                                    "const data = Array.isArray(body.data) ? body.data[0] : body.data;",
                                    "if (body.success && data && data.path) { pm.collectionVariables.set('path_privado', data.path); }"
                                ]
                            }
                        }
                    ]
                },
                {
                    "name": "Existe",
                    "request": {
                        "method": "GET",
                        "header": [
                            {
                                "key": "Accept",
                                "value": "application/json"
                            }
                        ],
                        "url": {
                            "raw": "{{base_url}}/api/v1/files/private/exists?path={{path_privado}}",
                            "host": [
                                "{{base_url}}"
                            ],
                            "path": [
                                "api",
                                "v1",
                                "files",
                                "private",
                                "exists"
                            ],
                            "query": [
                                {
                                    "key": "path",
                                    "value": "{{path_privado}}"
                                }
                            ]
                        }
                    }
                },
                {
                    "name": "Información",
                    "request": {
                        "method": "GET",
                        "header": [
                            {
                                "key": "Accept",
                                "value": "application/json"
                            }
                        ],
                        "url": {
                            "raw": "{{base_url}}/api/v1/files/private/info?path={{path_privado}}",
                            "host": [
                                "{{base_url}}"
                            ],
                            "path": [
                                "api",
                                "v1",
                                "files",
                                "private",
                                "info"
                            ],
                            "query": [
                                {
                                    "key": "path",
                                    "value": "{{path_privado}}"
                                }
                            ]
                        }
                    }
                },
                {
                    "name": "Vista previa (binario)",
                    "request": {
                        "method": "GET",
                        "header": [
                            {
                                "key": "Accept",
                                "value": "application/json"
                            }
                        ],
                        "url": {
                            "raw": "{{base_url}}/api/v1/files/private/preview?path={{path_privado}}",
                            "host": [
                                "{{base_url}}"
                            ],
                            "path": [
                                "api",
                                "v1",
                                "files",
                                "private",
                                "preview"
                            ],
                            "query": [
                                {
                                    "key": "path",
                                    "value": "{{path_privado}}"
                                }
                            ]
                        },
                        "description": "Respuesta binaria: use \"Send and Download\"."
                    }
                },
                {
                    "name": "Descargar (binario)",
                    "request": {
                        "method": "GET",
                        "header": [
                            {
                                "key": "Accept",
                                "value": "application/json"
                            }
                        ],
                        "url": {
                            "raw": "{{base_url}}/api/v1/files/private/download?path={{path_privado}}",
                            "host": [
                                "{{base_url}}"
                            ],
                            "path": [
                                "api",
                                "v1",
                                "files",
                                "private",
                                "download"
                            ],
                            "query": [
                                {
                                    "key": "path",
                                    "value": "{{path_privado}}"
                                }
                            ]
                        },
                        "description": "Respuesta binaria: use \"Send and Download\"."
                    }
                },
                {
                    "name": "Eliminar",
                    "request": {
                        "method": "DELETE",
                        "header": [
                            {
                                "key": "Accept",
                                "value": "application/json"
                            }
                        ],
                        "url": {
                            "raw": "{{base_url}}/api/v1/files/private?path={{path_privado}}",
                            "host": [
                                "{{base_url}}"
                            ],
                            "path": [
                                "api",
                                "v1",
                                "files",
                                "private"
                            ],
                            "query": [
                                {
                                    "key": "path",
                                    "value": "{{path_privado}}"
                                }
                            ]
                        }
                    }
                }
            ]
        },
        {
            "name": "2. Archivos públicos",
            "item": [
                {
                    "name": "Subir archivo",
                    "request": {
                        "method": "POST",
                        "header": [
                            {
                                "key": "Accept",
                                "value": "application/json"
                            }
                        ],
                        "url": {
                            "raw": "{{base_url}}/api/v1/files/public/upload",
                            "host": [
                                "{{base_url}}"
                            ],
                            "path": [
                                "api",
                                "v1",
                                "files",
                                "public",
                                "upload"
                            ]
                        },
                        "description": "Devuelve data.path (nombre UUID); se guarda en la variable path_publico.",
                        "body": {
                            "mode": "formdata",
                            "formdata": [
                                {
                                    "key": "file",
                                    "type": "file",
                                    "src": []
                                },
                                {
                                    "key": "directory",
                                    "value": "{{directorio}}",
                                    "type": "text"
                                }
                            ]
                        }
                    },
                    "event": [
                        {
                            "listen": "test",
                            "script": {
                                "type": "text/javascript",
                                "exec": [
                                    "const body = pm.response.json();",
                                    "const data = Array.isArray(body.data) ? body.data[0] : body.data;",
                                    "if (body.success && data && data.path) { pm.collectionVariables.set('path_publico', data.path); }"
                                ]
                            }
                        }
                    ]
                },
                {
                    "name": "Subir varios archivos",
                    "request": {
                        "method": "POST",
                        "header": [
                            {
                                "key": "Accept",
                                "value": "application/json"
                            }
                        ],
                        "url": {
                            "raw": "{{base_url}}/api/v1/files/public/upload-multiple",
                            "host": [
                                "{{base_url}}"
                            ],
                            "path": [
                                "api",
                                "v1",
                                "files",
                                "public",
                                "upload-multiple"
                            ]
                        },
                        "description": "Agregue más filas files[] para más archivos.",
                        "body": {
                            "mode": "formdata",
                            "formdata": [
                                {
                                    "key": "files[]",
                                    "type": "file",
                                    "src": []
                                },
                                {
                                    "key": "files[]",
                                    "type": "file",
                                    "src": []
                                },
                                {
                                    "key": "directory",
                                    "value": "{{directorio}}",
                                    "type": "text"
                                }
                            ]
                        }
                    },
                    "event": [
                        {
                            "listen": "test",
                            "script": {
                                "type": "text/javascript",
                                "exec": [
                                    "const body = pm.response.json();",
                                    "const data = Array.isArray(body.data) ? body.data[0] : body.data;",
                                    "if (body.success && data && data.path) { pm.collectionVariables.set('path_publico', data.path); }"
                                ]
                            }
                        }
                    ]
                },
                {
                    "name": "Existe",
                    "request": {
                        "method": "GET",
                        "header": [
                            {
                                "key": "Accept",
                                "value": "application/json"
                            }
                        ],
                        "url": {
                            "raw": "{{base_url}}/api/v1/files/public/exists?path={{path_publico}}",
                            "host": [
                                "{{base_url}}"
                            ],
                            "path": [
                                "api",
                                "v1",
                                "files",
                                "public",
                                "exists"
                            ],
                            "query": [
                                {
                                    "key": "path",
                                    "value": "{{path_publico}}"
                                }
                            ]
                        },
                        "auth": {
                            "type": "noauth"
                        }
                    }
                },
                {
                    "name": "Información",
                    "request": {
                        "method": "GET",
                        "header": [
                            {
                                "key": "Accept",
                                "value": "application/json"
                            }
                        ],
                        "url": {
                            "raw": "{{base_url}}/api/v1/files/public/info?path={{path_publico}}",
                            "host": [
                                "{{base_url}}"
                            ],
                            "path": [
                                "api",
                                "v1",
                                "files",
                                "public",
                                "info"
                            ],
                            "query": [
                                {
                                    "key": "path",
                                    "value": "{{path_publico}}"
                                }
                            ]
                        },
                        "auth": {
                            "type": "noauth"
                        }
                    }
                },
                {
                    "name": "Vista previa (binario)",
                    "request": {
                        "method": "GET",
                        "header": [
                            {
                                "key": "Accept",
                                "value": "application/json"
                            }
                        ],
                        "url": {
                            "raw": "{{base_url}}/api/v1/files/public/preview?path={{path_publico}}",
                            "host": [
                                "{{base_url}}"
                            ],
                            "path": [
                                "api",
                                "v1",
                                "files",
                                "public",
                                "preview"
                            ],
                            "query": [
                                {
                                    "key": "path",
                                    "value": "{{path_publico}}"
                                }
                            ]
                        },
                        "description": "Respuesta binaria: use \"Send and Download\".",
                        "auth": {
                            "type": "noauth"
                        }
                    }
                },
                {
                    "name": "Descargar (binario)",
                    "request": {
                        "method": "GET",
                        "header": [
                            {
                                "key": "Accept",
                                "value": "application/json"
                            }
                        ],
                        "url": {
                            "raw": "{{base_url}}/api/v1/files/public/download?path={{path_publico}}",
                            "host": [
                                "{{base_url}}"
                            ],
                            "path": [
                                "api",
                                "v1",
                                "files",
                                "public",
                                "download"
                            ],
                            "query": [
                                {
                                    "key": "path",
                                    "value": "{{path_publico}}"
                                }
                            ]
                        },
                        "description": "Respuesta binaria: use \"Send and Download\".",
                        "auth": {
                            "type": "noauth"
                        }
                    }
                },
                {
                    "name": "Eliminar",
                    "request": {
                        "method": "DELETE",
                        "header": [
                            {
                                "key": "Accept",
                                "value": "application/json"
                            }
                        ],
                        "url": {
                            "raw": "{{base_url}}/api/v1/files/public?path={{path_publico}}",
                            "host": [
                                "{{base_url}}"
                            ],
                            "path": [
                                "api",
                                "v1",
                                "files",
                                "public"
                            ],
                            "query": [
                                {
                                    "key": "path",
                                    "value": "{{path_publico}}"
                                }
                            ]
                        }
                    }
                }
            ],
            "description": "Subir y eliminar exigen token; existe, información, vista previa y descarga son públicos (60 peticiones/minuto por IP)."
        },
        {
            "name": "3. Rutas antiguas (compatibilidad, privado)",
            "item": [
                {
                    "name": "Subir archivo",
                    "request": {
                        "method": "POST",
                        "header": [
                            {
                                "key": "Accept",
                                "value": "application/json"
                            }
                        ],
                        "url": {
                            "raw": "{{base_url}}/api/v1/files/upload",
                            "host": [
                                "{{base_url}}"
                            ],
                            "path": [
                                "api",
                                "v1",
                                "files",
                                "upload"
                            ]
                        },
                        "description": "Devuelve data.path (nombre UUID); se guarda en la variable path_privado.",
                        "body": {
                            "mode": "formdata",
                            "formdata": [
                                {
                                    "key": "file",
                                    "type": "file",
                                    "src": []
                                },
                                {
                                    "key": "directory",
                                    "value": "{{directorio}}",
                                    "type": "text"
                                }
                            ]
                        }
                    },
                    "event": [
                        {
                            "listen": "test",
                            "script": {
                                "type": "text/javascript",
                                "exec": [
                                    "const body = pm.response.json();",
                                    "const data = Array.isArray(body.data) ? body.data[0] : body.data;",
                                    "if (body.success && data && data.path) { pm.collectionVariables.set('path_privado', data.path); }"
                                ]
                            }
                        }
                    ]
                },
                {
                    "name": "Subir varios archivos",
                    "request": {
                        "method": "POST",
                        "header": [
                            {
                                "key": "Accept",
                                "value": "application/json"
                            }
                        ],
                        "url": {
                            "raw": "{{base_url}}/api/v1/files/upload-multiple",
                            "host": [
                                "{{base_url}}"
                            ],
                            "path": [
                                "api",
                                "v1",
                                "files",
                                "upload-multiple"
                            ]
                        },
                        "description": "Agregue más filas files[] para más archivos.",
                        "body": {
                            "mode": "formdata",
                            "formdata": [
                                {
                                    "key": "files[]",
                                    "type": "file",
                                    "src": []
                                },
                                {
                                    "key": "files[]",
                                    "type": "file",
                                    "src": []
                                },
                                {
                                    "key": "directory",
                                    "value": "{{directorio}}",
                                    "type": "text"
                                }
                            ]
                        }
                    },
                    "event": [
                        {
                            "listen": "test",
                            "script": {
                                "type": "text/javascript",
                                "exec": [
                                    "const body = pm.response.json();",
                                    "const data = Array.isArray(body.data) ? body.data[0] : body.data;",
                                    "if (body.success && data && data.path) { pm.collectionVariables.set('path_privado', data.path); }"
                                ]
                            }
                        }
                    ]
                },
                {
                    "name": "Existe",
                    "request": {
                        "method": "GET",
                        "header": [
                            {
                                "key": "Accept",
                                "value": "application/json"
                            }
                        ],
                        "url": {
                            "raw": "{{base_url}}/api/v1/files/exists?path={{path_privado}}",
                            "host": [
                                "{{base_url}}"
                            ],
                            "path": [
                                "api",
                                "v1",
                                "files",
                                "exists"
                            ],
                            "query": [
                                {
                                    "key": "path",
                                    "value": "{{path_privado}}"
                                }
                            ]
                        }
                    }
                },
                {
                    "name": "Información",
                    "request": {
                        "method": "GET",
                        "header": [
                            {
                                "key": "Accept",
                                "value": "application/json"
                            }
                        ],
                        "url": {
                            "raw": "{{base_url}}/api/v1/files/info?path={{path_privado}}",
                            "host": [
                                "{{base_url}}"
                            ],
                            "path": [
                                "api",
                                "v1",
                                "files",
                                "info"
                            ],
                            "query": [
                                {
                                    "key": "path",
                                    "value": "{{path_privado}}"
                                }
                            ]
                        }
                    }
                },
                {
                    "name": "Vista previa (binario)",
                    "request": {
                        "method": "GET",
                        "header": [
                            {
                                "key": "Accept",
                                "value": "application/json"
                            }
                        ],
                        "url": {
                            "raw": "{{base_url}}/api/v1/files/preview?path={{path_privado}}",
                            "host": [
                                "{{base_url}}"
                            ],
                            "path": [
                                "api",
                                "v1",
                                "files",
                                "preview"
                            ],
                            "query": [
                                {
                                    "key": "path",
                                    "value": "{{path_privado}}"
                                }
                            ]
                        },
                        "description": "Respuesta binaria: use \"Send and Download\"."
                    }
                },
                {
                    "name": "Descargar (binario)",
                    "request": {
                        "method": "GET",
                        "header": [
                            {
                                "key": "Accept",
                                "value": "application/json"
                            }
                        ],
                        "url": {
                            "raw": "{{base_url}}/api/v1/files/download?path={{path_privado}}",
                            "host": [
                                "{{base_url}}"
                            ],
                            "path": [
                                "api",
                                "v1",
                                "files",
                                "download"
                            ],
                            "query": [
                                {
                                    "key": "path",
                                    "value": "{{path_privado}}"
                                }
                            ]
                        },
                        "description": "Respuesta binaria: use \"Send and Download\"."
                    }
                },
                {
                    "name": "Eliminar",
                    "request": {
                        "method": "DELETE",
                        "header": [
                            {
                                "key": "Accept",
                                "value": "application/json"
                            }
                        ],
                        "url": {
                            "raw": "{{base_url}}/api/v1/files?path={{path_privado}}",
                            "host": [
                                "{{base_url}}"
                            ],
                            "path": [
                                "api",
                                "v1",
                                "files"
                            ],
                            "query": [
                                {
                                    "key": "path",
                                    "value": "{{path_privado}}"
                                }
                            ]
                        }
                    }
                }
            ],
            "description": "Mismo comportamiento que /files/private. Se conservan para los sistemas que ya las usan."
        },
        {
            "name": "4. Facturación electrónica (billing)",
            "item": [
                {
                    "name": "Subir archivo de comprobante",
                    "request": {
                        "method": "POST",
                        "header": [
                            {
                                "key": "Accept",
                                "value": "application/json"
                            }
                        ],
                        "url": {
                            "raw": "{{base_url}}/api/v1/billing/files/upload",
                            "host": [
                                "{{base_url}}"
                            ],
                            "path": [
                                "api",
                                "v1",
                                "billing",
                                "files",
                                "upload"
                            ]
                        },
                        "description": "El nombre del archivo debe ser el esperado (ej. 20100000009-01-F001-1.xml) y checksum su SHA-256 en minúsculas. 201 nuevo, 200 mismo archivo ya existente, 409 contenido distinto en el mismo destino.",
                        "body": {
                            "mode": "formdata",
                            "formdata": [
                                {
                                    "key": "file",
                                    "type": "file",
                                    "src": []
                                },
                                {
                                    "key": "checksum",
                                    "value": "{{checksum}}",
                                    "type": "text",
                                    "description": "SHA-256 del archivo en hexadecimal minúscula"
                                },
                                {
                                    "key": "ruc",
                                    "value": "{{ruc}}",
                                    "type": "text"
                                },
                                {
                                    "key": "sistema",
                                    "value": "{{sistema}}",
                                    "type": "text"
                                },
                                {
                                    "key": "entorno_sunat",
                                    "value": "{{entorno_sunat}}",
                                    "type": "text"
                                },
                                {
                                    "key": "fecha_emision",
                                    "value": "{{fecha_emision}}",
                                    "type": "text"
                                },
                                {
                                    "key": "tipo_comprobante",
                                    "value": "{{tipo_comprobante}}",
                                    "type": "text"
                                },
                                {
                                    "key": "identificador",
                                    "value": "{{identificador}}",
                                    "type": "text"
                                },
                                {
                                    "key": "tipo_archivo",
                                    "value": "xml",
                                    "type": "text"
                                }
                            ]
                        }
                    }
                },
                {
                    "name": "Verificar archivo",
                    "request": {
                        "method": "GET",
                        "header": [
                            {
                                "key": "Accept",
                                "value": "application/json"
                            }
                        ],
                        "url": {
                            "raw": "{{base_url}}/api/v1/billing/files/verify?ruc={{ruc}}&sistema={{sistema}}&entorno_sunat={{entorno_sunat}}&fecha_emision={{fecha_emision}}&tipo_comprobante={{tipo_comprobante}}&identificador={{identificador}}&tipo_archivo=xml",
                            "host": [
                                "{{base_url}}"
                            ],
                            "path": [
                                "api",
                                "v1",
                                "billing",
                                "files",
                                "verify"
                            ],
                            "query": [
                                {
                                    "key": "ruc",
                                    "value": "{{ruc}}"
                                },
                                {
                                    "key": "sistema",
                                    "value": "{{sistema}}"
                                },
                                {
                                    "key": "entorno_sunat",
                                    "value": "{{entorno_sunat}}"
                                },
                                {
                                    "key": "fecha_emision",
                                    "value": "{{fecha_emision}}"
                                },
                                {
                                    "key": "tipo_comprobante",
                                    "value": "{{tipo_comprobante}}"
                                },
                                {
                                    "key": "identificador",
                                    "value": "{{identificador}}"
                                },
                                {
                                    "key": "tipo_archivo",
                                    "value": "xml"
                                }
                            ]
                        },
                        "description": "Devuelve exists, size y checksum recalculado."
                    }
                },
                {
                    "name": "Descargar archivo (binario)",
                    "request": {
                        "method": "GET",
                        "header": [
                            {
                                "key": "Accept",
                                "value": "application/json"
                            }
                        ],
                        "url": {
                            "raw": "{{base_url}}/api/v1/billing/files/download?ruc={{ruc}}&sistema={{sistema}}&entorno_sunat={{entorno_sunat}}&fecha_emision={{fecha_emision}}&tipo_comprobante={{tipo_comprobante}}&identificador={{identificador}}&tipo_archivo=xml",
                            "host": [
                                "{{base_url}}"
                            ],
                            "path": [
                                "api",
                                "v1",
                                "billing",
                                "files",
                                "download"
                            ],
                            "query": [
                                {
                                    "key": "ruc",
                                    "value": "{{ruc}}"
                                },
                                {
                                    "key": "sistema",
                                    "value": "{{sistema}}"
                                },
                                {
                                    "key": "entorno_sunat",
                                    "value": "{{entorno_sunat}}"
                                },
                                {
                                    "key": "fecha_emision",
                                    "value": "{{fecha_emision}}"
                                },
                                {
                                    "key": "tipo_comprobante",
                                    "value": "{{tipo_comprobante}}"
                                },
                                {
                                    "key": "identificador",
                                    "value": "{{identificador}}"
                                },
                                {
                                    "key": "tipo_archivo",
                                    "value": "xml"
                                }
                            ]
                        },
                        "description": "Respuesta binaria con cabecera X-Checksum-Sha256: use \"Send and Download\"."
                    }
                }
            ],
            "description": "Lo usa fact_cillat automáticamente. Aquí sirve para revisar o depurar archivos de un comprobante. Cambie tipo_archivo (xml, zip, cdr_zip, cdr_xml, qr, pdf_a4) según el archivo."
        }
    ]
}
```

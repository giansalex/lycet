# Actualizar a Lycet 2.0

Lycet 2.0 usa [greenter 6](https://github.com/thegreenter/greenter/blob/master/UPGRADE-6.0.md) (beta) y reemplaza
`greenter/lite` por `greenter/cpe`. Prueba tus comprobantes en SUNAT beta antes de pasar a producción.

## JSON de los comprobantes

Los campos toman los nombres de los modelos de greenter 6. **Los nombres anteriores se ignoran, sin error** (salvo
`company`: sin `emisor` se responde HTTP 400). La lista completa está en las
[tablas de nombres](https://github.com/thegreenter/greenter/blob/master/UPGRADE-6.0.md#tablas-de-nombres-de-los-modelos)
y en [swagger.yaml](public/swagger.yaml).

_Antes_
```json
{
  "company": { "ruc": "20000000001", "address": { "ubigueo": "150101" } },
  "client": { "tipoDoc": "6", "numDoc": "20000000002", "rznSocial": "CLIENTE" },
  "tipoMoneda": "PEN",
  "mtoOperGravadas": 100,
  "mtoIGV": 18,
  "mtoImpVenta": 118,
  "details": [{ "codProducto": "P001", "mtoValorUnitario": 100, "tipAfeIgv": "10" }],
  "legends": [{ "code": "1000", "value": "SON CIENTO DIECIOCHO CON 00/100 SOLES" }]
}
```

_Ahora_
```json
{
  "emisor": { "ruc": "20000000001", "domicilio": { "ubigeo": "150101" } },
  "cliente": { "tipoDoc": "6", "numDoc": "20000000002", "razonSocial": "CLIENTE" },
  "moneda": "PEN",
  "totalGravadas": 100,
  "igv": 18,
  "total": 118,
  "items": [{ "codigo": "P001", "valorUnitario": 100, "afectacionIgv": "10" }],
  "leyendas": [{ "codigo": "1000", "valor": "SON CIENTO DIECIOCHO CON 00/100 SOLES" }]
}
```

Además de los nombres, cambia la estructura de estos campos:

| Comprobante | Antes | Ahora |
|---|---|---|
| Nota | `tipDocAfectado`, `numDocfectado` | `docAfectado: { tipo, numero }` |
| Resumen (detalle) | `clienteTipo`, `clienteNro`, `clienteNombre` | `cliente: { tipoDoc, numDoc, razonSocial }` |
| Resumen (detalle) | `mtoOperGratuitas` | `gratuitas: { gravadas, exoneradas, inafectas, exportacion, igv }` |
| Guía (vehículo) | `codEmisor`, `nroAutorizacion` | `autorizacion: { entidad, numero }` |
| Guía (envío) | `contenedores: ["precinto"]` | `contenedores: [{ numero, precinto }]` |
| Retención (detalle) | `pagos: [{ ... }]` | `pago: { ... }` |
| Percepción (detalle) | `cobros: [{ ... }]` | `cobro: { ... }` |

- Se eliminan `ublVersion`, `version` (guía) y otros
  [campos de formatos anteriores](https://github.com/thegreenter/greenter/blob/master/UPGRADE-6.0.md#campos-eliminados).
- Las fechas obligatorias ya no toman la fecha actual: si faltan, no se genera el XML.

Los parámetros de `/sale/qr` y `parameters` del PDF no cambian.

## Respuestas

El formato de `sunatResponse` y de `/status` no cambia. Diferencias menores:

- `/despatch/send` también devuelve `hash`.
- Credenciales inválidas del API de guías: se informan en `sunatResponse.error` con el código `0102`.
- Sin conexión con el API de guías: el código del error es `HTTP` (antes `API`).
- Si SUNAT solo informa el código de un error, `message` lo indica (antes estaba vacío).

## Docker

- La imagen usa [FrankenPHP](https://frankenphp.dev) con PHP 8.3, en lugar de `php-pm`. El puerto (`8000`) y la carpeta
  de datos (`/var/www/html/data`) no cambian.
- Los argumentos de `ppm start` en `docker run` ya no son válidos. Para cambiar el puerto usar la variable `SERVER_NAME`
  (ejm: `SERVER_NAME=:8080`).

## Servidor

- PHP 8.1 o superior.
- `FE_URL`, `RE_URL`, `API_URL` y `AUTH_URL` deben ser `https`, salvo en `localhost`.
- El certificado debe incluir la clave privada que le corresponde, sin contraseña.
- `API_URL` y `AUTH_URL` de una empresa (`empresas.json`) ahora se usan al enviar sus guías; antes se usaban siempre las
  del entorno.
- El token del API de guías se guarda en la caché de Symfony (`var/cache`) y se reutiliza hasta que vence. Con varios
  servidores se puede compartir en Redis: `framework.cache.app` en `config/packages/cache.yaml`.
- `GUIA_URL` se elimina: las guías se envían a `API_URL`.
- Las plantillas propias (`TEMPLATESPDF_PATH`) deben usar los nombres nuevos (`doc.mtoIGV` => `doc.igv`).
- El PDF se genera con [Dompdf](https://github.com/dompdf/dompdf) en lugar de `wkhtmltopdf`: se elimina
  `WKHTMLTOPDF_PATH`.
- El logo debe ser **JPG**, así no se necesita la extensión `gd`: `data/logo.png` pasa a ser `data/logo.jpg`, y los logos
  PNG o GIF de `empresas.json` se deben convertir y subir de nuevo. Con otro formato se responde HTTP 400.
- Dompdf interpreta el CSS de otra forma y no divide una celda de tabla entre páginas: revisa el PDF de tus plantillas
  propias ([cómo adaptarlas](https://github.com/thegreenter/greenter/blob/master/UPGRADE-6.0.md#greenterhtmltopdf)).
- Dompdf usa la memoria de PHP: unos 80 MB para 300 líneas y 300 MB para 1000. La imagen Docker define
  `memory_limit = 512M`; en otros servidores, ajústalo si emites comprobantes con muchas líneas.
- Dompdf no descarga imágenes ni estilos de otra url: inclúyelos en la plantilla (ejm: `data:image/jpeg;base64,...`).

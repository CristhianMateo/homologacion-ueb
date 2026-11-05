# Guía de la firma electrónica del proyecto UEB

Revisión del código local: 1 de noviembre de 2026. Esta guía describe la implementación encontrada en el repositorio; no presupone que todas sus modalidades estén habilitadas en un servidor desplegado. No se consultaron ni copiaron credenciales privadas.

## 1. Qué está implementado

El sistema incorpora firmas criptográficas dentro de archivos PDF. El usuario revisa un documento, selecciona dónde aparecerá el sello y carga su certificado `.p12` o `.pfx` y la contraseña de ese archivo. El navegador envía esos datos a Laravel; Laravel ejecuta un proceso Python con pyHanko que firma el PDF y comprueba el resultado. Después, Laravel conserva el PDF firmado, su hash y la evidencia de validación.

El sello visible y el QR son la representación gráfica. La firma criptográfica se encuentra incrustada en el PDF y es lo que permite comprobar la integridad de los bytes firmados. Pegar una imagen de una firma no reproduce este mecanismo.

Hay cuatro modalidades que deben distinguirse:

| Modalidad | Entrada y funcionamiento | Identidad del certificado frente a cuenta | Confianza y revocación |
| --- | --- | --- | --- |
| Certificado cargado, interfaz actual | `.p12/.pfx`, contraseña, posición y versión; acción Python `sign_registered` | No exige coincidencia; registra el titular real del certificado | Intenta reconocer la CA; permite `certificado_no_reconocido`; devuelve `revocation_checked=false` |
| Firma directa con challenge | Contraseña de cuenta, challenge y certificado; acción Python `sign` | Exige coincidencia con `users.cedula` | Requiere confianza y CRL disponibles; validación estricta |
| FirmaEC | Servicio institucional, aplicación externa y callback autenticado | Exige coincidencia y contrasta el serial del certificado | Combina comprobación local con la acreditación del servicio institucional |
| Demostración | Contraseña de cuenta y autorización de avance | No utiliza certificado | No genera firma criptográfica |

**La interfaz general actual usa la primera modalidad.** `components/app/document-signature.tsx` devuelve directamente `UploadedCertificateSignature`. La existencia de componentes y rutas de FirmaEC o demostración no hace que este componente seleccione automáticamente esas modalidades.

## 2. Arquitectura y tecnologías

Las versiones indicadas aquí proceden de los archivos del repositorio, no de una consulta de versiones disponibles en Internet:

- Backend: Laravel declarado como `^13.17`, Sanctum `^4.3`, PostgreSQL en la configuración general del proyecto y permisos por rol. El Dockerfile utiliza PHP 8.5.
- Frontend: Next.js `16.3.3`, React `^19`, TypeScript y `pdfjs-dist` `6.4.299`.
- Motor: `pyhanko==0.36.0`, `pyhanko-certvalidator==0.31.4`, `cryptography==50.0.2`, `asn1crypto==1.5.1` y `qrcode==8.2`. Las demás dependencias exactas están en `requirements-signing.txt`.
- Laravel llama a Python mediante `Illuminate\Support\Facades\Process`, con JSON por entrada estándar y una respuesta JSON por salida estándar.
- Los archivos definitivos se guardan en el disco Laravel `local`, configurado en `storage/app/private`.

```mermaid
sequenceDiagram
    actor Usuario
    participant UI as Next.js / React
    participant API as Laravel
    participant PY as Python / pyHanko
    participant ST as PostgreSQL y almacenamiento privado
    Usuario->>UI: Revisar PDF y colocar sello
    UI->>API: GET autorización y PDF original
    API-->>UI: Documento, versión, SHA-256 y PDF
    Usuario->>UI: Seleccionar P12/PFX y contraseña
    UI->>API: POST multipart /uploaded-certificate
    API->>API: Autorizar, bloquear y comprobar versión/hash
    API->>PY: JSON por stdin: sign_registered
    PY->>PY: Abrir certificado, firmar y verificar PDF
    PY-->>API: Evidencia criptográfica
    API->>PY: verify_registered antes de aceptar
    PY-->>API: Hash, certificado y resultado
    API->>ST: PDF firmado, evidencia, registro e historial
    API-->>UI: Resultado y posible remisión a Secretaría
```

## 3. Mapa del código

Todas las rutas de esta sección son relativas a la raíz general del proyecto.

| Archivo | Responsabilidad |
| --- | --- |
| `frontend-homologacion-ueb-main/components/app/document-signature.tsx` | Entrada del componente de firma; selecciona la carga de certificado |
| `frontend-homologacion-ueb-main/components/app/uploaded-certificate-signature.tsx` | Botón y apertura de la ventana de revisión |
| `frontend-homologacion-ueb-main/components/app/document-preview-dialog.tsx` | Previsualización, edición, autorización, formulario y envío |
| `frontend-homologacion-ueb-main/components/app/pdf-signature-positioner.tsx` | Renderiza páginas y transforma coordenadas de pantalla a PDF |
| `frontend-homologacion-ueb-main/lib/api.ts` | Transporte HTTP, autenticación, PDF y subida multipart |
| `backend-homologacion-main/routes/api.php` | Rutas y middleware |
| `backend-homologacion-main/app/Http/Controllers/Api/UserSigningCertificateController.php` | Autorización, PDF fuente, validación de formulario y consulta por QR |
| `backend-homologacion-main/app/Services/RegisteredCertificateService.php` | Bloqueos, control de intentos, invocación de firma y persistencia |
| `backend-homologacion-main/app/Services/DocumentSigningService.php` | Acceso al documento, integridad original y aceptación común |
| `backend-homologacion-main/app/Services/DecanatoWorkflowService.php` | Aceptación y avance del circuito de homologación |
| `backend-homologacion-main/app/Services/PyHankoSignedPdfVerifier.php` | Adaptador PHP del motor Python y traducción de errores |
| `backend-homologacion-main/app/Services/RegisteredCertificatePdfVerifier.php` | Verificación específica del certificado cargado |
| `backend-homologacion-main/resources/signing/pdf_signing.py` | Firma PDF, inspección, identidad, sello, QR y evidencia |
| `backend-homologacion-main/resources/signing/securitydata_trust.py` | Obtención e inspección de confianza y revocaciones Security Data |
| `backend-homologacion-main/app/Services/SignatureTrustService.php` | Configuración versionada de CA y CRL |
| `backend-homologacion-main/config/signatures.php` | Variables de entorno, intérprete y timeout |

El anexo `firma-electronica-codigo-fuente.md` reproduce archivos completos del módulo, incluidas sus modalidades alternativas y pruebas. Es una copia de lectura del momento de esta revisión; los archivos originales siguen siendo la fuente de mantenimiento.

## 4. Quién puede firmar

Las rutas privadas requieren `auth:sanctum`, cuenta activa y cambio de contraseña inicial completado. Además, las rutas de firma restringen el rol a Coordinador o Decano.

`DocumentSigningService::owned()` vuelve a comprobar los permisos del documento:

1. La cuenta debe estar activa y tener contraseña definitiva.
2. El Coordinador accede a solicitudes cuyo `coordinador_id` es su usuario y firma documentos `informe`.
3. El Decano accede al expediente que lo tiene asignado y a una facultad activa que administra; firma documentos `resolucion`.
4. La versión debe ser la última del tipo documental y no estar firmada ni autorizada para demostración.
5. Con expediente de Decanato, el informe debe estar en `informe_pendiente_firma` y la resolución en `resolucion_enviada`.
6. Sin expediente de Decanato, se admite el informe de Reconocimiento.
7. Se requiere plantilla institucional validada o una de las excepciones explícitas para documentos generados automáticamente. Estas excepciones comprueban autoría, procedencia y estado; no equivalen a permitir cualquier PDF.

Administrador configura las integraciones. Secretaría participa en recepción, preparación de resolución y remisión; este módulo no le permite firmar como Coordinador o Decano. El Estudiante consulta los documentos permitidos por el flujo.

## 5. Flujo del frontend paso a paso

### 5.1 Abrir y revisar

`UploadedCertificateSignature` abre `DocumentPreviewDialog`. La ventana solicita el PDF mediante `pdfPreview()`, crea una URL temporal de tipo Blob y lo muestra. Al cerrar o sustituir la vista revoca esa URL con `URL.revokeObjectURL()`.

La ventana tiene tres estados: `preview`, `edit` y `sign`. Cuando corresponde preparar una versión para firma real, llama primero a `prepare-real-signature`. El nombre interno `prepareDemo` es una bandera de preparación heredada; por sí solo no significa que el envío final sea una autorización de demostración.

Editar el informe guarda una nueva versión. La autorización anterior y la posición se descartan para obligar a revisar el documento actualizado.

### 5.2 Obtener autorización

Antes de pedir el certificado, el navegador consulta:

```http
GET /api/v1/document-signatures/{id}/uploaded-certificate
Authorization: Bearer <token>
```

Respuesta de estructura:

```json
{
  "data": {
    "documento": 123,
    "version": 2,
    "sha256": "<64 caracteres hexadecimales del PDF original>"
  }
}
```

Estos valores vinculan la solicitud posterior a una versión concreta. Este flujo no emite el challenge cifrado de la modalidad estricta.

### 5.3 Colocar el sello

`PdfSignaturePositioner` descarga el PDF original desde `signature-source` y usa PDF.js para dibujar la página en un canvas. El usuario elige la página y coloca el rectángulo con clic, arrastre o flechas del teclado.

La posición se transforma con `viewport.convertToPdfPoint()`. Se envían puntos del sistema de coordenadas PDF, no píxeles CSS. La página empieza en 1 en la API y se convierte a índice 0 en Python. El tamaño visual base es de 260 × 60 puntos, adaptado a la página, y los valores se redondean a tres decimales.

La API exige `x2 > x1`, `y2 > y1` y valores dentro de los rangos del formulario. Python comprueba además el área efectiva de `MediaBox` y `CropBox`, la existencia de la página y dimensiones mínimas: lado mayor de al menos 100 puntos y lado menor de al menos 32. Dos posiciones en la misma página no pueden superponerse.

### 5.4 Enviar el certificado

El formulario usa `.p12/.pfx` y su contraseña. El flujo actual no pide volver a introducir la contraseña de acceso a UEB.

Fragmento del envío existente:

```tsx
await upload(`/document-signatures/${documentId}/uploaded-certificate`, {
  certificado: file,
  certificado_password: password,
  version: String(authorization.version),
  sha256: authorization.sha256,
  confirmar: '1',
  ...(sendToSecretariat ? { enviar: '1' } : {}),
  ...Object.fromEntries(
    Object.entries(position).map(([key, value]) =>
      [`posicion[${key}]`, String(value)]
    )
  ),
  // Si corresponde, también se envía segunda_posicion[...].
})
```

`upload()` construye la petición multipart. No debe reemplazarse por un JSON que intente serializar directamente un objeto `File`.

La interfaz limpia la referencia al archivo, el input y el estado de la contraseña después de cada intento y al cerrar. Esto elimina su conservación intencionada en el estado del componente; no representa una garantía de borrado físico de toda memoria del navegador.

## 6. Contrato HTTP del flujo actual

Todas las rutas privadas de esta tabla tienen el prefijo `/api/v1`.

| Método y ruta | Uso |
| --- | --- |
| `GET /document-signatures/{id}/uploaded-certificate` | Comprueba acceso e integridad y devuelve documento, versión y hash |
| `GET /document-signatures/{id}/signature-source` | Devuelve el PDF original con `Cache-Control: no-store` |
| `POST /document-signatures/{id}/uploaded-certificate` | Firma y opcionalmente remite el informe |
| `GET /signature-verifications/{uuid}` | Consulta pública de registro e integridad por QR; no requiere token |

Campos del POST multipart:

| Campo | Regla principal |
| --- | --- |
| `certificado` | Archivo obligatorio, extensión p12/pfx, máximo 2048 KB |
| `certificado_password` | Texto obligatorio, máximo 255 caracteres |
| `version` | Entero >= 1; debe coincidir con la versión actual |
| `sha256` | Texto de 64 caracteres; debe coincidir con el hash registrado |
| `confirmar` | Debe ser aceptado por Laravel, por ejemplo `1` |
| `posicion[pagina]` | Entero >= 1 |
| `posicion[x1]`, `posicion[y1]`, `posicion[x2]`, `posicion[y2]` | Rectángulo numérico válido |
| `segunda_posicion[...]` | Obligatorio para informe con `circuito_electronico`; mismo formato |
| `enviar` | Booleano opcional; solicita remisión del informe a Secretaría |

La segunda posición depende del tipo de documento y del circuito en el servidor, no solamente de que `enviar` sea verdadero. La interfaz la presenta al usar `sendToSecretariat`.

Respuesta de estructura:

```json
{
  "message": "PDF firmado y comprobado criptográficamente.",
  "data": {
    "documento": 123,
    "firma_estado": "certificado_no_reconocido",
    "revocacion_verificada": false,
    "enviado": false
  }
}
```

`firma_estado` también puede ser `valida` si reconoce la confianza. Este valor no implica que se haya comprobado revocación. El mensaje cambia cuando se firma y remite el informe.

## 7. Qué hace Laravel al recibir la firma

`UserSigningCertificateController::sign()` exige HTTPS en producción, autoriza el documento, valida los campos y delega en `RegisteredCertificateService`.

El servicio realiza lo siguiente:

1. Adquiere un bloqueo por usuario: `user-signing-certificate:{id}`.
2. Adquiere otro por documento: `document-signature:{id}`. Ambos tienen duración de 180 segundos y esperan hasta 5 segundos para obtenerse.
3. Vuelve a comprobar acceso, versión y hash. Si el usuario revisó una versión anterior, devuelve 409.
4. Lee el original del disco y recalcula SHA-256; debe coincidir con `sha256` registrado.
5. Genera un UUID que se usará para el registro y el QR.
6. Prepara una ruta temporal `firmas-entrada/{uuid}.pdf`.
7. Lee el archivo cargado y envía su contenido en Base64 al proceso Python junto a la contraseña y las posiciones.
8. Recibe evidencia de la firma generada.
9. Dentro de una transacción acepta el PDF mediante una segunda comprobación, conserva el archivo y crea `DocumentSignatureRecord`.
10. Si se pidió `enviar`, llama a `DecanatoWorkflowService::sendReport()` y valida que sea una remisión de informe autorizada.
11. Si falla la operación posterior a la persistencia, el servicio intenta eliminar el PDF definitivo que acababa de conservar y revierte la transacción.
12. En `finally`, elimina el PDF temporal de entrada tanto si tuvo éxito como si falló.

Fragmento central real:

```php
$evidence = $this->certificateOperation($user, fn () => app(PyHankoSignedPdfVerifier::class)->execute([
    'action' => 'sign_registered',
    'original' => $disk->path($doc->ruta_pdf),
    'output' => $disk->path($path),
    'certificate' => base64_encode(file_get_contents($file->getRealPath())),
    'password' => $data['certificado_password'],
    'position' => $data['posicion'],
    ...($doc->tipo === 'informe' && $doc->solicitud->circuito_electronico
        ? ['second_position' => $data['segunda_posicion']] : []),
    'verification_url' => route('signature-verifications.show', $uuid),
]));
```

Base64 es una codificación de transporte, no cifrado. La protección de la comunicación navegador-servidor depende de HTTPS; el paso PHP-Python usa la entrada estándar del proceso.

## 8. Comunicación entre PHP y Python

El adaptador configura un timeout de 60 segundos y ejecuta una lista de argumentos con el intérprete configurado y `resources/signing/pdf_signing.py`.

```php
$result = Process::env(config('signatures.process_environment', []))
    ->timeout((int) config('signatures.timeout'))
    ->input(json_encode($payload, JSON_THROW_ON_ERROR))
    ->run([
        config('signatures.python'),
        resource_path('signing/pdf_signing.py'),
    ]);
```

No coloca la contraseña como argumento del comando. En Windows transmite `SystemRoot` cuando está disponible para que Python herede el entorno necesario.

El motor responde con una de estas estructuras:

```json
{"ok": true, "evidence": {"provider": "...", "verified_hash": "..."}}
```

```json
{"ok": false, "error_code": "SIGN_CERTIFICATE_OPEN_FAILED", "stage": "certificate"}
```

La segunda estructura es abreviada: la implementación añade tipo de excepción y diagnósticos controlados. Evita devolver trazas, contraseñas y contenido del certificado. Laravel traduce el código a un mensaje y registra información técnica limitada.

## 9. Cómo se construye la firma criptográfica

En `sign_registered()`:

1. `SimpleSigner.load_pkcs12_data()` abre el contenedor PKCS#12 usando la contraseña. Debe contener material apto para firmar, incluida la clave privada correspondiente.
2. Se comprueba que el certificado del firmante esté vigente según la fecha del servidor.
3. Se obtienen titular, emisor, serial, huella SHA-256 y fechas del certificado.
4. Se prepara `PdfSignatureMetadata` con campo `FirmaUEB`, digest `sha512` y subfiltro PAdES.
5. Se genera `QRStampStyle` con nombre del titular, fecha y URL de consulta del registro.
6. `IncrementalPdfFileWriter` conserva el original y agrega una revisión incremental con la firma.
7. Se verifica el archivo resultante mediante `verify_registered()`.

Fragmento real de los metadatos:

```python
metadata = signers.PdfSignatureMetadata(
    field_name='FirmaUEB',
    md_algorithm='sha512',
    subfilter=SigSeedSubFilter.PADES,
    certify=True,
    docmdp_permissions=MDPPerm.FILL_FORMS if second_position else MDPPerm.NO_CHANGES,
)
```

Hay tres hashes que no deben confundirse:

- `sha512` es el algoritmo de resumen utilizado por la firma PDF del flujo actual.
- `sha256` del documento original y `firma_sha256` del PDF firmado sirven para comprobar la integridad de archivos en la aplicación.
- La huella SHA-256 del certificado identifica sus bytes; no es el hash del PDF.

El tipo concreto de clave y la operación asimétrica dependen del certificado cargado. No corresponde afirmar que todos los certificados del sistema emplean necesariamente el mismo tipo de clave.

### Dos firmas en el informe

Para el informe con circuito electrónico se crean `FirmaUEB` y `FirmaUEB2`, en las posiciones elegidas para oficio e informe técnico. Se firman en dos revisiones con el mismo certificado. La primera certificación permite rellenar formularios para incorporar la segunda firma.

Estas dos firmas son del mismo titular; no equivalen a la firma de Coordinador más la de Decano. El Decano firma la resolución, que es otro documento.

## 10. Qué se verifica realmente

`inspect_external_signature()` exige que el PDF firmado comience con los bytes exactos del original y tenga bytes adicionales. También inspecciona las revisiones y los cambios del PDF: comprobar el prefijo por sí solo no sería suficiente.

Comprueba, entre otros puntos:

- El original no tenía firmas regulares previas y el resultado tiene el número esperado.
- Con dos firmas, existen los campos `FirmaUEB` y `FirmaUEB2` y ambas usan el mismo certificado.
- Las firmas están criptográficamente intactas y son válidas.
- La última cubre el archivo completo; la primera, cuando hay dos, cubre su revisión y admite la adición controlada posterior.
- La política DocMDP se cumple.
- El análisis de diferencias solo admite cambios compatibles con los campos de firma esperados.
- El certificado del último firmante está vigente.
- El PDF firmado corresponde al original recibido.

`verify_registered()` añade comprobaciones del sello visible y devuelve página, rectángulo, algoritmo de digest, cantidad de firmas y datos del certificado.

Después intenta validar confianza con las autoridades configuradas y `revocation_mode='soft-fail'`, sin búsquedas de red. Si no puede establecer confianza, conserva la comprobación criptográfica pero devuelve `certificado_no_reconocido`. No se suministran CRL a esta validación y devuelve explícitamente `revocation_checked=false`.

### Diferencia de identidad en el flujo actual

`RegisteredCertificatePdfVerifier::verify()` recibe `$expectedSigner`, pero no envía su identificación a `verify_registered`. La llamada a `sign_registered` tampoco envía `identity`. Por tanto, la coincidencia entre titular del certificado y cuenta no es un requisito de esta modalidad.

La prueba `test_different_identification_is_allowed_and_actual_certificate_holder_is_preserved` lo confirma como comportamiento esperado. El usuario que ejecuta la operación queda en `user_id`/`firmante_id`; el titular del certificado se registra por separado. Pueden ser personas distintas.

### Fecha y nivel de firma

La evidencia de inspección devuelve `timestamp_trusted=false`. No se configura aquí una autoridad de sellado de tiempo TSA. La fecha visual o declarada por la firma no debe describirse como un sello de tiempo externo confiable. Tampoco debe afirmarse que el subfiltro PAdES, por sí solo, acredita conservación a largo plazo o todos los niveles de PAdES.

## 11. Persistencia, trazabilidad e inmutabilidad

### `expediente_documentos`

| Campo | Significado |
| --- | --- |
| `ruta_pdf` | Original privado |
| `sha256` | Hash del original |
| `version` | Versión documental |
| `ruta_firmado` | PDF firmado privado |
| `firma_sha256` | Hash del archivo firmado |
| `firmante_id` | Cuenta que realizó la firma en el sistema |
| `firma_verificada_at` | Momento en que el servidor aceptó la verificación |
| `firma_evidencia` | JSON con resultados del verificador |

`firma_verificada_at` expresa aceptación por el verificador utilizado. En la modalidad actual puede coexistir con `certificado_no_reconocido` y revocación no comprobada.

### `document_signature_records`

La migración `2026_10_27_235054_create_document_signature_records_table.php` crea un registro único por documento con:

- UUID público `verification_id`.
- Relaciones `expediente_documento_id` y `user_id`.
- `titular`, `emisor`, `serial` y `huella_sha256` del certificado.
- `hash_sha256` del PDF firmado.
- `estado`, `firmado_at` y `reporte` de evidencia.

El registro lo crea `RegisteredCertificateService`. No se debe asumir que las otras modalidades crean este mismo registro QR: utilizan la aceptación común y su propia evidencia.

### Archivos

- `storage/app/private/firmas-entrada/`: salida intermedia del proceso, eliminada al finalizar.
- `storage/app/private/expedientes-firmados/`: PDF firmado definitivo.
- `storage/app/private/signatures/trust/`: autoridades, CRL y manifiestos de confianza.
- `storage/app/private/signatures/firmaec/configuration.enc`: configuración protegida de FirmaEC.

El modelo `ExpedienteDocumento` oculta rutas y evidencia en su serialización habitual. También impide modificar mediante actualizaciones del modelo campos protegidos de versiones ya firmadas o autorizadas para demostración. Corregir requiere una nueva versión. Esta protección es de aplicación; no es una restricción universal contra una escritura SQL directa.

`DecanatoWorkflowService::signedPath()` vuelve a comprobar existencia y hash del archivo antes de utilizarlo en etapas posteriores.

### Certificados anteriormente guardados

Existe la tabla/modelo histórico `user_signing_certificates`, pero la modalidad actual solicita el archivo en cada operación. La migración `2026_10_28_001900_purge_previously_stored_signing_certificates.php` elimina registros y archivos de certificados anteriores que coinciden con el patrón previsto. No elimina el historial de PDF firmados. Su `down()` no reconstruye los certificados eliminados.

La aplicación no conserva intencionadamente el PKCS#12 ni su contraseña como credenciales reutilizables. El archivo sí llega al servidor como subida HTTP y PHP puede usar un temporal de carga; el código lo lee desde `getRealPath()`. La clave privada se abre dentro del proceso Python. Por tanto, esta arquitectura procesa el certificado en el servidor, no únicamente en el equipo del usuario.

## 12. Qué hace el QR

El QR contiene la URL de la ruta nombrada `signature-verifications.show`, con el UUID del registro.

`UserSigningCertificateController::verify()`:

1. Busca el registro por UUID.
2. Localiza el documento y su PDF firmado privado.
3. Recalcula el hash del archivo y lo compara con el del registro.
4. Devuelve HTML si es una visita normal o JSON si se solicita JSON.
5. Si el archivo falta o difiere, responde 409 y estado `alterado`; si está íntegro, responde 200.

La consulta muestra titular, emisor, fecha, tipo/versión, hash y estado. No entrega la ruta privada del PDF. Es pública para quien posea el enlace y tiene límite de solicitudes.

Esta consulta comprueba integridad contra el registro guardado y muestra el resultado histórico. No vuelve a ejecutar una validación criptográfica completa ni consulta revocación en cada visita. Un QR visible no sustituye las comprobaciones de confianza, identidad y revocación que correspondan.

## 13. Modalidad estricta con challenge

`DocumentSignatureController` mantiene otro flujo:

1. `POST /document-signatures/{id}/challenge` actualiza/comprueba la confianza y emite un token cifrado con documento, usuario, hash, vencimiento y nonce.
2. El token vence en 5 minutos.
3. `POST /document-signatures/{id}` exige ese token, `current_password`, certificado, contraseña del certificado y confirmación.
4. Comprueba la contraseña de cuenta, descifra el challenge y valida usuario, documento, hash y vencimiento.
5. Ejecuta Python con `action=sign` e `identity=users.cedula`.
6. Valida la cadena con CA y CRL administradas, sin obtener URLs proporcionadas por certificados no confiables; la política de revocación es `require`.
7. Firma con digest SHA-256, subfiltro PAdES, `NO_CHANGES` e información de validación incrustada, y vuelve a verificar.

La extracción de identidad reconoce OID específicos:

- Security Data: `1.3.6.1.4.1.37746.3.1`.
- Lazzate/eNext: `1.3.6.1.4.1.59382.3.1`.
- Si no encuentra esos identificadores documentados, contempla `serialNumber` del sujeto.

Normaliza caracteres y compara con la identificación esperada, incluyendo la forma `IDCEC` + identificación. Identificadores ausentes o contradictorios fallan. Los diagnósticos de discrepancia se enmascaran.

Este control de identidad existe, pero no es invocado por defecto por la modalidad de certificado cargado descrita en las secciones anteriores.

## 14. Confianza y revocaciones administradas

`SignatureTrustService` busca primero las rutas de entorno `PDF_SIGNATURE_TRUST_ROOTS` y `PDF_SIGNATURE_CRLS`. Si alguna está indicada, ambas deben ser archivos legibles para considerar válido ese conjunto.

Sin rutas externas, utiliza `signatures/trust/active.json`, que referencia una versión UUID. Comprueba vigencia del manifiesto, existencia de archivos y coincidencia de sus hashes.

Desde Administración → Firma electrónica se pueden instalar autoridades y revocaciones conjuntamente o solicitar actualización de Security Data. La operación exige contraseña actual del administrador, confirmación y HTTPS en producción. El servicio inspecciona los archivos antes de activar el nuevo manifiesto. Si falta revocación de la CA intermedia emitida por la raíz, puede devolver `TRUST_INTERMEDIATE_REVOCATION_MISSING`.

`securitydata_trust.py` y `resources/signing/trust/securitydata-ca2.pem` son necesarios para la ruta de confianza predeterminada de Security Data. Una CA diferente requiere el material correspondiente, no solamente el archivo personal del firmante.

**Diferencia de configuración:** el flujo `sign_registered/verify_registered` solo exige que exista el intérprete Python y usa raíces disponibles o el paquete incluido como alternativa. No está condicionado por `SignatureTrustService::status()['available']` ni por `PDF_SIGNATURE_ENABLED` del mismo modo que la firma estricta. Cambiar esa bandera a `false` no deshabilita automáticamente el endpoint actual de certificado cargado.

## 15. Integración FirmaEC

Los archivos principales son `FirmaEcController`, `FirmaEcService`, `FirmaEcConfiguration` y `FirmaEcSignedPdfVerifier`, junto a `components/app/firmaec-signature.tsx`.

Flujo implementado:

1. El usuario autoriza con la contraseña de su cuenta y confirmación.
2. Laravel comprueba documento, identificación y configuración institucional.
3. Envía el PDF en Base64 a `{service_url}/documentos`, con `X-API-KEY`, sistema y cédula. Límite de documento: 4 MB.
4. Espera HTTP 201 y un token con formato JWT. Inspecciona las declaraciones de expiración, cédula y sistema. Este código decodifica las declaraciones; no implementa una verificación local de la firma criptográfica del JWT recibido.
5. Construye `firmaec://{sistema}/firmar?...` para lanzar el cliente externo. En pruebas agrega `pre=true`; en modalidad descentralizada incluye la URL API.
6. Guarda un intento asociado al usuario, versión, hash original y huella de configuración; expira como máximo a los 5 minutos.
7. El servicio devuelve el PDF a `POST /api/v1/firmaec/grabar_archivos_firmados` por HTTPS y con una clave `X-API-KEY` de retorno diferente de la de envío.
8. El callback valida JSON, tamaño, nombre UUID, certificado único y campos de validez.
9. Revisa que el intento esté pendiente y vigente, que no cambien cuenta, configuración o versión, y verifica el PDF localmente.
10. Contrasta cédula y serial del certificado incrustado contra el recibo institucional. Acepta el PDF y marca el intento como `completed`.

Los estados de intento incluyen `pending`, `completed`, `expired`, `cancelled` y `failed`. Repetir el mismo callback completado con el mismo hash es idempotente; un archivo diferente se rechaza.

`FirmaEcConfiguration` puede leer variables de entorno o una configuración administrativa cifrada con `Crypt` en el almacenamiento privado. No deben copiarse sus claves reales a documentos ni al frontend. La configuración exige HTTPS, claves de 16 a 512 caracteres sin espacios y separación entre clave de envío y retorno.

La disponibilidad del código no acredita una conexión real a una instalación institucional: hacen falta servicio, credenciales, cliente externo y retorno accesible. Esta guía no da por realizada esa integración en producción.

## 16. Demostración

`DemonstrationSignatureService` permite autorizar el avance con:

```dotenv
SIGNATURE_DEMO_ENABLED=true
SIGNATURE_DEMO_USER_IDS=3,7
```

Los números son ejemplos. Una lista vacía habilita los roles permitidos sin enumerar usuarios, siempre que el modo esté activado. Se conservan los permisos y controles de documento.

Guarda `demostracion_autorizada_at`, `demostracion_usuario_id` y `demostracion_sha256`; no genera `ruta_firmado` ni firma criptográfica. `paso_firma_completado` puede ser verdadero para una autorización de demostración habilitada. No debe interpretarse ese indicador aislado como una firma real.

El proyecto además evita notificaciones oficiales de expedientes marcados por demostración. La explicación específica de ese modo está en `firma-demostracion.md`. Las versiones autorizadas para prueba deben sustituirse mediante el flujo previsto para producir nuevas versiones reales, sin borrar el historial.

## 17. Instalación y configuración necesaria

### 17.1 Base del proyecto

Se requieren backend Laravel y frontend Next.js funcionales, base de datos configurada, autenticación y roles, documentos generados y almacenamiento privado persistente. Usar las dependencias bloqueadas por el proyecto y comprobar requisitos con Composer. El Dockerfile actual utiliza PHP 8.5; el mínimo declarado en un archivo aislado no sustituye los requisitos efectivos de todo el lockfile.

Desde el backend, si las dependencias PHP aún no están instaladas:

```powershell
composer install
composer check-platform-reqs
```

Preparar el `.env` siguiendo el README general sin reemplazar una configuración existente. Aplicar las migraciones del proyecto mediante el procedimiento habitual:

```powershell
php artisan migrate
```

En instalaciones antiguas, esto incluye la migración que elimina certificados personales previamente almacenados; su eliminación no es reversible mediante rollback. Revisar ese efecto antes de una actualización institucional.

### 17.2 Python en Windows

Desde `backend-homologacion-main`:

```powershell
python -m venv .venv-signing
.\.venv-signing\Scripts\python.exe -m pip install -r requirements-signing.txt
.\.venv-signing\Scripts\python.exe -c "import pyhanko, cryptography, qrcode; print('Motor disponible')"
```

La configuración por defecto encuentra `.venv-signing/Scripts/python.exe` en Windows y `.venv-signing/bin/python` en otros sistemas. Si se usa otra ubicación, indicarla en `PDF_SIGNATURE_PYTHON` con la ruta del servidor correspondiente.

No hace falta activar el entorno si se ejecuta directamente su intérprete. Si un paquete bloqueado no puede instalarse, revisar versión de Python, plataforma e índice de paquetes; no actualizar todas las dependencias sin evaluar compatibilidad.

### 17.3 Variables del motor y modalidad estricta

```dotenv
PDF_SIGNATURE_ENABLED=true
PDF_SIGNATURE_PYTHON=C:/PROYECTOS/homologacion-ueb/backend-homologacion-main/.venv-signing/Scripts/python.exe
PDF_SIGNATURE_TRUST_ROOTS=
PDF_SIGNATURE_CRLS=
SIGNATURE_DEMO_ENABLED=false
SIGNATURE_DEMO_USER_IDS=
```

La ruta es un ejemplo para este espacio de trabajo. Las dos rutas de confianza pueden dejarse vacías si se gestiona material válido desde Administración. La modalidad estricta necesita habilitación, motor y confianza/revocaciones vigentes; el flujo actual tiene los controles distintos explicados en la sección 14.

Después de cambios locales:

```powershell
php artisan config:clear
php artisan route:list --path=document-signatures
php artisan route:list --path=signature-verifications
```

Para QR y callback, `APP_URL` debe corresponder a la dirección real accesible del backend. Laravel genera los enlaces del QR; una dirección interna o incorrecta produciría enlaces que los destinatarios no podrían abrir. En producción debe configurarse también la detección correcta de HTTPS detrás del proxy.

### 17.4 Frontend

Desde `frontend-homologacion-ueb-main`, instalar con el gestor del proyecto y configurar `NEXT_PUBLIC_API_URL` hacia la API real. Los scripts `postinstall`, `predev` y `prebuild` ejecutan `lib/pdfjs-assets.mjs` para preparar el worker, fuentes y recursos de PDF.js.

```powershell
npm install
npm run dev
```

Para una compilación de despliegue se usa `npm run build`. La firma se ejecuta en el backend; el frontend necesita PDF.js para revisión y posicionamiento.

### 17.5 FirmaEC, si se utilizará

```dotenv
FIRMAEC_ENABLED=true
FIRMAEC_MODE=descentralizada
FIRMAEC_ENVIRONMENT=pruebas
FIRMAEC_SERVICE_URL=<URL HTTPS del servicio institucional>
FIRMAEC_API_URL=<URL HTTPS de su API>
FIRMAEC_SYSTEM=<identificador institucional>
FIRMAEC_API_KEY=<clave privada de envío>
FIRMAEC_CALLBACK_KEY=<clave privada diferente para retorno>
```

Los valores entre `<...>` son marcadores y no se copian literalmente. La configuración guardada desde Administración puede prevalecer sobre estos valores. El servicio remoto debe ajustarse al contrato del controlador; no basta con instalar el cliente de escritorio.

### 17.6 Docker

El Dockerfile ya crea `/opt/pdf-signing`, instala `requirements-signing.txt` y define `PDF_SIGNATURE_PYTHON=/opt/pdf-signing/bin/python`. Mantener almacenamiento privado persistente, permisos para el usuario web, CA/CRL si se requieren y conectividad de los servicios utilizados. No copiar al contenedor la ruta Windows del intérprete.

## 18. Prueba manual del circuito actual

1. Ingresar como Coordinador activo, asignado a la solicitud y con contraseña inicial cambiada.
2. Completar los requisitos y análisis necesarios y generar el informe vigente.
3. Abrir el informe, comprobar sus datos y editar si corresponde; guardar una nueva versión antes de firmar.
4. Seleccionar firmar, colocar sello en un espacio libre y elegir el certificado de prueba adecuado.
5. Si el informe pertenece al circuito electrónico, colocar también la segunda firma sin superposición.
6. Escribir la contraseña del certificado y confirmar. Revisar `firma_estado`, no solamente el mensaje general.
7. Si se solicitó envío, comprobar recepción en Secretaría. La firma no sustituye los pasos restantes del trámite.
8. Secretaría realiza las actuaciones previstas y prepara/remite la resolución al Decano asignado.
9. El Decano firma la resolución con su archivo y posición; comprobar las recepciones y remisiones posteriores.
10. Descargar el PDF firmado y abrir la consulta QR. Revisar titular real, emisor, estado e indicador de revocación.

Para Reconocimiento sin expediente de Decanato, la aceptación del informe firmado registra el estado `terminado` y lo deja disponible según las reglas del sistema.

Usar documentos y certificados de prueba para ensayos. Las fixtures sintéticas de las pruebas automatizadas sirven para reproducir mecanismos criptográficos locales, no para acreditar una identidad institucional real.

## 19. Errores y diagnóstico

| Resultado | Significado y revisión |
| --- | --- |
| 400 por HTTPS | La petición de producción no se reconoce como segura; revisar acceso y proxy |
| 401/403/404 | Token, rol, cuenta o pertenencia al documento; algunos accesos no autorizados se ocultan como 404 |
| 409 | Versión sustituida, documento firmado, estado incorrecto, hash cambiado o bloqueo ocupado |
| 422 `SIGN_CERTIFICATE_OPEN_FAILED` | Contraseña incorrecta, contenedor dañado o incompatible |
| 422 `SIGN_POSITION_INVALID` | Página inexistente, rectángulo fuera del área efectiva, demasiado pequeño o superpuesto |
| 422 `SIGN_CERTIFICATE_EXPIRED` | Certificado vencido; también puede afectar autoridades en validación estricta |
| 422 `SIGN_CERTIFICATE_NOT_YET_VALID` | Certificado aún no vigente o reloj incorrecto |
| 422 `SIGN_IDENTITY_MISMATCH` | Identificación distinta en modalidad que exige coincidencia |
| 422 `SIGN_IDENTITY_UNREADABLE` | No se puede extraer un identificador único en modalidad que lo exige |
| 422 `SIGN_CHAIN_UNTRUSTED` | Falta o incompatibilidad de cadena en modalidad estricta |
| 422 `SIGN_REVOCATION_UNAVAILABLE` | Información de revocación insuficiente en modalidad estricta |
| 422 `SIGN_CERTIFICATE_REVOKED` | Revocación detectada por la validación correspondiente |
| 422 `SIGN_PDF_INTEGRITY` | El PDF no corresponde al original o incumple comprobaciones de integridad |
| 429 | Límite de solicitudes o de intentos de contraseña |
| 503 | Intérprete o configuración requerida no disponible |
| `certificado_no_reconocido` en respuesta exitosa | La firma criptográfica se aceptó, pero no se estableció confianza en la CA en la modalidad actual |

El endpoint actual tiene un límite de 5 solicitudes por minuto según la ruta. Además, cinco errores de apertura del certificado bloquean nuevos intentos del usuario por 900 segundos; esa cuenta se limpia después de una operación de certificado exitosa. Los bloqueos de concurrencia y este límite son mecanismos diferentes.

Para depurar, revisar los códigos y etapas sanitizados en logs y la configuración del intérprete. Evitar registrar cuerpos multipart, contraseñas o contenido Base64. El backend excluye campos sensibles del flash de errores en `bootstrap/app.php`.

## 20. Pruebas existentes y cómo ejecutarlas

### Motor Python

```powershell
# Desde backend-homologacion-main
.\.venv-signing\Scripts\python.exe -m unittest discover -s tests/Signing -p test_pdf_signing.py
```

La suite cubre firma PAdES, alteración del PDF, correspondencia del original, firma visible, dos firmas, extracción de identidad y sus OID, fechas, contraseña incorrecta y validación estricta de confianza y CRL. No todas esas comprobaciones corresponden al endpoint actual: cada prueba utiliza su modalidad.

Resultado ejecutado durante esta revisión: **32 pruebas Python aprobadas**, con salida `OK`. Aparecieron avisos sobre incrustar información de validación sin permitir búsquedas de red; no produjeron fallos. No se ejecutaron en esta entrega las suites Laravel ni de navegador, ni una firma con un certificado institucional real.

### Backend Laravel

Preparar una base de pruebas independiente según el README y `phpunit.xml`. No ejecutar la suite contra una base institucional con datos.

```powershell
php artisan test --compact --filter=RegisteredCertificateTest
php artisan test --compact --filter=DocumentSignatureTest
php artisan test --compact --filter=FirmaEcTest
php artisan test --compact --filter=SignatureConfigurationTest
php artisan test --compact --filter=DemonstrationSignatureTest
```

`RegisteredCertificateTest` es especialmente relevante para la interfaz actual: prueba no conservación de credenciales, permiso para titular distinto, certificado sin identificador, posición y rotación, limpieza de temporales, QR, integridad, límites de intentos, rechazo de otros roles, rollback si falla remisión y circuito completo.

### Frontend

```powershell
# Desde frontend-homologacion-ueb-main
npm test
node --test lib/registered-certificate.browser.mjs
```

Las pruebas de navegador tienen requisitos propios y pueden usar API simulada; revisar sus helpers antes de ejecutarlas. No equivalen por sí solas a una conexión real con FirmaEC.

## 21. Qué hace falta para reutilizar el módulo

El anexo contiene el código del módulo, pero no es una aplicación independiente lista para copiar a otro sistema. Depende de:

1. Autenticación Sanctum, usuarios, roles y middleware de cuenta.
2. Solicitudes, expedientes, documentos versionados, estados e historial de este proyecto.
3. Generación de PDF e informes, plantillas y las reglas del circuito de Decanato.
4. Esquema y migraciones del proyecto completo, no solamente la tabla de registros de firma.
5. Disco privado persistente y caché con bloqueos compartidos entre instancias si existe más de un servidor.
6. Intérprete Python, todas las dependencias bloqueadas y archivos auxiliares de confianza.
7. URL pública correcta para el QR, HTTPS y configuración de proxy en producción.
8. Certificado personal válido y contraseña; y material CA/CRL o servicios institucionales según la modalidad elegida.

Para mantenimiento, modificar los archivos originales y volver a ejecutar las pruebas correspondientes. El anexo es una fotografía explicativa del código revisado.

## 22. Alcance de esta entrega

Se revisó la implementación local y se generó documentación y copia de código. No se cambió el comportamiento de firma, no se activaron modalidades, no se modificaron credenciales y no se desplegaron cambios. Las observaciones sobre ausencia de coincidencia de identidad, confianza opcional, revocación y fecha se refieren al código exacto encontrado y son necesarias para describir sus garantías sin sobreestimarlas.

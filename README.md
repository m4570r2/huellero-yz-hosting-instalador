# Huellero YZ — Setup web 0.1.3

Guía completa de instalación del hosting en cPanel · Versión preliminar

**Instalador de referencia:** Huellero YZ Setup 0.1.3 (preliminar)  
**Modalidad:** instalación nueva en hosting compartido con DocumentRoot restringido a `public_html`.  
**Ejemplo:** `dev.huellero.carnesdiaz.cl`.

> Esta guía sirve para una instalación nueva. No ejecutar sobre una instalación existente ni utilizar la base de datos de producción. Las rutas y nombres del ejemplo deben adaptarse al dominio y a la cuenta cPanel de cada empresa.


## Instalaciones existentes: Update 0.1.0 (piloto R28)

**No vuelva a ejecutar `setup.php` sobre una instalación existente.** Para actualizar una instalación creada con Setup, utilice `update.php`, documentado al final de esta guía. El instalador 0.1.3 descarga Hosting R28 desde `v2026.12.15-r28` y Database desde `v2026.12.14`. No requiere aplicar el parche R28 después de una instalación nueva.

## 1. Requisitos previos

El repositorio público distribuye únicamente el asistente y su documentación. El código PHP del sistema y el esquema SQL se descargan desde dos Releases privadas autorizadas. No es un actualizador de instalaciones existentes.


- Acceso a cPanel y a su Administrador de archivos.
- Subdominio o dominio de instalación con certificado HTTPS válido.
- PHP 8.1 o superior, con `pdo_mysql`, `curl`, `zip` y `openssl` habilitados.
- Base de datos MySQL vacía y usuario exclusivo con permisos sobre ella.
- Acceso HTTPS saliente a GitHub desde PHP.
- Releases privadas de Hosting y Database publicadas y compatibles con la versión de `setup.php`.

### Rutas que se deben adaptar para otra empresa

| Dato | Ejemplo de esta guía | Regla general |
|---|---|---|
| Directorio principal de la cuenta | `/home2/cca48728` | Directorio real indicado por cPanel; no asumir que siempre es `/home` o `/home2`. |
| Dominio de instalación | `dev.huellero.carnesdiaz.cl` | Nombre DNS completo, en minúsculas. |
| Carpeta privada | `huellero_yz_private/dev.huellero.carnesdiaz.cl` | `huellero_yz_private/NOMBRE.DEL.DOMINIO` fuera de `public_html`. |
| Carpeta pública | `public_html/dev.huellero.carnesdiaz.cl/public` | `public_html/NOMBRE.DEL.DOMINIO/public`. |

El instalador deduce las rutas desde el DocumentRoot real. No requiere modificar el PHP para cambiar el nombre del dominio o la ubicación del directorio principal de cPanel, siempre que se mantenga la estructura exigida. No usar enlaces simbólicos ni publicar la carpeta privada desde otro dominio o alias. PHP debe poder acceder a ambas ubicaciones; si `open_basedir` lo impide, consultar al proveedor sin desactivar las protecciones del servidor.

## 2. Crear el subdominio y configurar su raíz web

En **cPanel → Dominios**, crear el subdominio (si aún no existe). En este ejemplo:

```text
dev.huellero.carnesdiaz.cl
```

En **Dominios → Administrar → New Document Root**, configurar:

```text
/public_html/dev.huellero.carnesdiaz.cl/public
```

Si cPanel muestra `/public_html/` como prefijo fijo, escribir solamente lo siguiente en el campo editable:

```text
dev.huellero.carnesdiaz.cl/public
```

Presionar **Actualizar**. Crear el directorio público desde el Administrador de archivos si cPanel no lo crea automáticamente.

La raíz absoluta del ejemplo es:

```text
/home2/cca48728/public_html/dev.huellero.carnesdiaz.cl/public
```

Comprobar que el certificado SSL cubre el subdominio. Si el navegador indica «No seguro», revisar **SSL/TLS Status** y ejecutar AutoSSL si está disponible. No introducir credenciales hasta resolver el problema.

## 3. Crear las dos ubicaciones de instalación

Desde **cPanel → Administrador de archivos**, abrir el directorio principal de la cuenta (`/home2/cca48728/` en este ejemplo).

### 3.1. Ubicación privada — fuera de public_html

Crear la carpeta `huellero_yz_private` y, dentro de ella, una carpeta con el nombre exacto del subdominio:

```text
/home2/cca48728/huellero_yz_private/dev.huellero.carnesdiaz.cl/
```

Establecer permisos `0700` en ambas carpetas privadas. PHP debe poder acceder a ellas con el usuario de la cuenta. No usar permisos `0777` para solucionar problemas de acceso.

Aquí se guardará `.setup-key`. Después de la instalación, también se alojarán el código interno, la configuración y los datos privados.

### 3.2. Ubicación pública — dentro de public_html

Crear o comprobar la existencia de:

```text
/home2/cca48728/public_html/dev.huellero.carnesdiaz.cl/public/
```

Aquí se subirá únicamente `setup.php` antes de iniciar la instalación. El directorio `public` es el DocumentRoot del subdominio.

### 3.3. Estructura esperada antes de instalar

```text
/home2/cca48728/
├── huellero_yz_private/                 [0700]
│   └── dev.huellero.carnesdiaz.cl/      [0700]
│       └── .setup-key                  [0600]
└── public_html/
    └── dev.huellero.carnesdiaz.cl/
        ├── .well-known/                 (si existe, conservar)
        ├── .ftpquota                    (si existe, conservar)
        └── public/
            └── setup.php
```

En el modo cPanel de 0.1.3, tanto el padre de `public` como `public` admiten los siguientes metadatos: `.well-known` como carpeta, `.ftpquota` como archivo regular de hasta 1024 bytes y `cgi-bin` únicamente si está vacío. No se admiten enlaces simbólicos para estos elementos. Conservar los metadatos del proveedor. Antes de instalar, la carpeta privada solo puede contener `.setup-key`; la carpeta `public` solo puede contener `setup.php` y los metadatos permitidos. No dejar un ZIP, un README ni un `index.php` de una instalación anterior.

**Modo independiente (alternativo):** si el proveedor permite DocumentRoot fuera de `public_html`, se puede utilizar una carpeta exclusiva de aplicación fuera de todas las raíces web, con `public/` como raíz web y `.setup-key` en el padre de `public/`. El resto de esta guía usa el modo cPanel restringido.

**Nunca guardar `.setup-key`, contraseñas, ZIP privados o respaldos dentro de `public_html`.** No copiar las carpetas `app`, `config` o `storage` al directorio público: el instalador distribuye los componentes automáticamente.

## 4. Generar la clave local de instalación

La clave debe ser aleatoria, de 64 caracteres hexadecimales. No es el token de GitHub.

Elegir uno de los siguientes métodos (no es necesario ejecutar ambos).

### Método A — PowerShell en Windows (recomendado si se usa el Administrador de archivos)

#### Paso A1. Abrir PowerShell y generar la clave

En Windows, abrir PowerShell desde el menú Inicio. No se necesitan permisos de administrador, GitHub CLI, ADB ni una carpeta de trabajo específica. Si la consola muestra `PS C:\scripts\adb\platform-tools>`, se puede ejecutar el comando allí mismo; esa parte es el indicador de la consola, no forma parte del comando.

Copiar y ejecutar **esta línea completa**:

```powershell
$b=New-Object byte[] 32; $rng=[System.Security.Cryptography.RandomNumberGenerator]::Create(); $rng.GetBytes($b); $rng.Dispose(); $key=[BitConverter]::ToString($b).Replace("-","").ToLower(); $key | Set-Clipboard; Write-Host $key
```

¿Qué hace cada parte?

| Fragmento | Función |
|---|---|
| `$b=New-Object byte[] 32` | Reserva 32 bytes para generar la clave. |
| `$rng=[System.Security.Cryptography.RandomNumberGenerator]::Create()` | Crea un generador criptográfico de números aleatorios. |
| `$rng.GetBytes($b)` | Rellena los 32 bytes con datos aleatorios. |
| `$rng.Dispose()` | Libera los recursos del generador. |
| `$key=[BitConverter]::ToString($b).Replace("-","").ToLower()` | Convierte los bytes en 64 caracteres hexadecimales en minúsculas, sin guiones. |
| `$key \| Set-Clipboard` | Copia la clave al portapapeles de Windows. |
| `Write-Host $key` | Muestra la misma clave en la consola. |

La salida será una sola cadena de 64 caracteres, formada por números del 0 al 9 y letras de la a a la f. No se incluye una clave real de ejemplo en este documento.

**Este comando no crea ningún archivo ni lo sube al servidor.** Solo genera la clave en el computador, la copia y la muestra. Cada ejecución genera una clave distinta. Ejecutarlo una sola vez para este intento y utilizar el mismo valor en los pasos A2 y A3.

#### Paso A2. Crear y guardar `.setup-key` en cPanel

1. Entrar en **cPanel → Administrador de archivos**.
2. Abrir `/home2/cca48728/huellero_yz_private/dev.huellero.carnesdiaz.cl/`, fuera de `public_html`.
3. En **Configuración**, habilitar **Mostrar archivos ocultos (dotfiles)**.
4. Presionar **+ Archivo**, escribir exactamente `.setup-key` y crearlo en la carpeta privada. No añadir `.txt` al nombre.
5. Seleccionar el archivo y presionar **Editar**. Pegar con `Ctrl + V` la clave generada en PowerShell. Si el portapapeles cambió, copiar nuevamente el valor que mostró la consola (o ejecutar `$key | Set-Clipboard` en la misma sesión de PowerShell, si la variable sigue disponible).
6. Guardar los cambios. El contenido debe ser solo la cadena hexadecimal de 64 caracteres, sin el indicador `PS ...>`, el comando, comillas, etiquetas, espacios ni texto adicional.
7. Seleccionar el archivo, presionar **Permisos** y establecer `0600`: lectura y escritura para el propietario, ningún permiso para grupo u otros. Mantener los directorios privados en `0700`.

Ruta absoluta del archivo que debe quedar creado:

```text
/home2/cca48728/huellero_yz_private/dev.huellero.carnesdiaz.cl/.setup-key
```

No crear este archivo en Descargas, en el repositorio GitHub ni junto a `setup.php` en la carpeta pública. No compartir su contenido ni incluirlo en capturas.

#### Paso A3. Usar la misma clave en el asistente

Abrir <https://dev.huellero.carnesdiaz.cl/setup.php> con un certificado HTTPS válido. En **02 · Descarga autorizada**, pegar en **Clave local de instalación** exactamente el mismo valor guardado en `.setup-key`. El campo **Token temporal GitHub (Contents: read)** es diferente: allí va el token temporal generado en GitHub, nunca la clave local.

Si se ejecuta otra vez el comando de PowerShell, la nueva clave no coincidirá con el archivo anterior. Para una instalación nueva, sin un proceso activo ni una instalación parcial, actualizar el archivo y el campo del asistente con el mismo valor nuevo. Si ya hay una instalación en curso, no cambiar la clave. Si una clave se ha expuesto en un chat, captura o repositorio, generar otra antes de comenzar un nuevo intento autorizado.

Si el instalador muestra `Autorizacion de instalacion invalida`, comprobar primero los pasos A2 y A3; no es necesario recrear la base de datos ni publicar nuevas Releases por ese mensaje. El instalador compara la clave del formulario con el contenido privado del archivo.

### Método B — Terminal de cPanel

Si la cuenta tiene habilitada la Terminal y dispone de PHP CLI, ejecutar:

```bash
umask 077; mkdir -p /home2/cca48728/huellero_yz_private/dev.huellero.carnesdiaz.cl && chmod 700 /home2/cca48728/huellero_yz_private /home2/cca48728/huellero_yz_private/dev.huellero.carnesdiaz.cl && cd /home2/cca48728/huellero_yz_private/dev.huellero.carnesdiaz.cl && php -r '$k=bin2hex(random_bytes(32)); $f=@fopen(".setup-key","x"); if(!$f){exit("No se pudo crear la clave; compruebe si ya existe.\n");} if(fwrite($f,$k)!==64){fclose($f);exit("Error al escribir la clave.\n");} fclose($f); if(!chmod(".setup-key",0600)){exit("Error al configurar permisos.\n");} echo "Clave local: ".$k.PHP_EOL;'
```

Este comando no sobrescribe una clave existente. Guardar temporalmente la clave que aparece en pantalla en un lugar seguro.

### Ubicación definitiva de la clave

```text
/home2/cca48728/huellero_yz_private/dev.huellero.carnesdiaz.cl/.setup-key
```

No compartir la clave, no enviarla por chat y no subirla a GitHub.

**Comprobación sin mostrar el secreto (Terminal cPanel):**

```bash
cd /home2/cca48728/huellero_yz_private/dev.huellero.carnesdiaz.cl && php -r '$p=".setup-key"; if(is_link($p)||!is_file($p)){exit("Falta archivo regular de clave\n");} $k=trim((string)file_get_contents($p)); echo preg_match("/^[a-f0-9]{64}$/iD",$k)?"Formato OK\n":"Formato invalido\n"; printf("Permisos: %04o\n",fileperms($p)&0777);'
```

Debe indicar `Formato OK` y `Permisos: 0600`. Si aparece autorización inválida, volver a copiar el valor exacto al campo de clave local, sin espacios adicionales, conservando mayúsculas/minúsculas. La comprobación de formato no verifica la coincidencia con lo escrito en el formulario. No reemplazar una clave mientras haya una instalación en curso.

## 5. Descargar y subir setup.php

Repositorio público: <https://github.com/m4570r2/huellero-yz-hosting-instalador>

Release de referencia: <https://github.com/m4570r2/huellero-yz-hosting-instalador/releases/tag/v0.1.3>

Si la Release está publicada, descargar `setup.php` desde sus archivos adjuntos o ejecutar en PowerShell:

```powershell
Invoke-WebRequest -UseBasicParsing 'https://github.com/m4570r2/huellero-yz-hosting-instalador/releases/download/v0.1.3/setup.php' -OutFile "$env:USERPROFILE\Downloads\setup.php"
```

Descargar `SHA256.txt` de la misma Release y comparar su valor con el obtenido mediante (recomendado):

```powershell
Get-FileHash "$env:USERPROFILE\Downloads\setup.php" -Algorithm SHA256
```

Si la Release pública todavía no se ha publicado, obtener `setup.php` del ZIP original 0.1.3 o de la rama `main` únicamente después de verificar que contiene esa misma versión. No asumir que `latest` apunta a una versión preliminar. El hash comprueba integridad; no constituye una firma digital independiente.

Desde **Administrador de archivos → Cargar**, subir `setup.php` a:

```text
/home2/cca48728/public_html/dev.huellero.carnesdiaz.cl/public/setup.php
```

No subir el instalador a la carpeta privada ni a la carpeta padre de `public`. Si se utiliza FTP, preferir FTPS o SFTP cuando esté disponible.

## 6. Crear la base de datos vacía

En **cPanel → Bases de datos MySQL / Asistente de bases de datos**:

1. Crear una base nueva, por ejemplo `cca48728_dev_huellero`.
2. Crear un usuario MySQL exclusivo para DEV, por ejemplo `cca48728_dev_huellero`, si cPanel permite ese nombre.
3. Generar una contraseña segura.
4. Asignar el usuario a la base con todos los privilegios únicamente sobre esa base.
5. Confirmar en phpMyAdmin que la base está vacía. No importar SQL manualmente.

En cPanel, el prefijo de la cuenta puede añadirse automáticamente. Copiar el nombre completo que aparece en la lista de bases y usuarios, sin duplicar el prefijo. El nombre de la base debe usar letras, números y guion bajo (sin puntos). La cuenta MySQL debe tener permisos para crear tablas, índices, vistas y disparadores, y realizar consultas y escrituras en su propia base. El esquema original proviene de MySQL 5.7.37; probar la compatibilidad con la versión real del servidor.

Consulta de solo lectura para verificar que no hay tablas ni vistas (adaptar el nombre si corresponde):

```sql
SELECT COUNT(*) AS total_objetos
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = 'cca48728_dev_huellero';
```

Confirmar también en phpMyAdmin que la base existe y que el usuario tiene acceso: un conteo cero por sí solo no prueba que exista la base. 

| Campo del instalador | Valor del ejemplo |
|---|---|
| Servidor | `localhost` |
| Base de datos | `cca48728_dev_huellero` |
| Usuario MySQL | Usuario exclusivo de DEV creado en cPanel |
| Contraseña MySQL | Contraseña de ese usuario |
| Crear base si no existe | Desmarcado |

No usar el usuario de producción ni la base `cca48728_huellero`.

## 7. Preparar la descarga autorizada desde GitHub

Setup 0.1.3 utiliza versiones y hashes fijados. Para esta versión se requieren las siguientes Releases privadas publicadas (pueden ser preliminares, pero no borradores):

| Repositorio | Tag | Archivo de distribución |
|---|---|---|
| [huellero-yz-hosting](https://github.com/m4570r2/huellero-yz-hosting/releases) | `v2026.12.15-r28` | `Huellero_YZ_Hosting.zip` |
| [huellero-yz-database](https://github.com/m4570r2/huellero-yz-database/releases) | `v2026.12.14` | `Huellero_YZ_Database.zip` |

En GitHub, ir a **Releases → Draft a new release** (o editar la existente), seleccionar el tag exacto, adjuntar el ZIP original y publicar con **Publish release**. Una pre-release publicada es válida; un borrador no es suficiente. No adjuntar el instalador público en las Releases privadas. Si aparece `release assets name has already been taken`, revisar los adjuntos duplicados antes de volver a cargar el ZIP.

Conservar también `SHA256.txt` correspondiente a cada paquete. No renombrar ni volver a comprimir los ZIP originales, ya que cambiaría su hash.

Crear un token temporal en <https://github.com/settings/personal-access-tokens/new>:

- Tipo: fine-grained personal access token.
- Resource owner: `m4570r2` (para estos repositorios).
- Repository access: Only select repositories; seleccionar Hosting y Database.
- Contents: Read-only. Metadata: Read-only (obligatorio).
- Expiración: la menor necesaria para instalar (por ejemplo, 7 días).

No conceder permisos de escritura. Si un token se ha compartido o expuesto, revocarlo y generar otro. No guardar tokens en el README, en `.setup-key` ni en GitHub. Evitar proxies, WAF o registros que almacenen el cuerpo de las peticiones POST. El instalador está diseñado para no persistir el token ni reenviarlo a destinos CDN.

Documentación de permisos para los archivos de Release: <https://docs.github.com/en/rest/releases/assets>.

| Credencial | Origen | Destino |
|---|---|---|
| Clave local | Archivo privado `.setup-key` | Campo «Clave local de instalación». |
| Token GitHub | Fine-grained token temporal | Campo «Token temporal GitHub (Contents: read)». |
| Contraseña MySQL | Usuario exclusivo de DEV en cPanel | Campo «Contraseña MySQL». |
| Contraseña ROOT | Nueva contraseña de la aplicación | Campo de cuenta ROOT (12–72 bytes según el instalador). |

Son cuatro credenciales diferentes. No reutilizarlas ni publicarlas.

## 8. Ejecutar el asistente gráfico

Abrir <https://dev.huellero.carnesdiaz.cl/setup.php>.

Verificar que la versión mostrada corresponde al instalador que se subió y que HTTPS es válido.

| Etapa | Qué hacer |
|---|---|
| 01. Requisitos | Verificar que PHP y las extensiones estén disponibles. |
| 02. Descarga autorizada | Introducir la clave de `.setup-key` y, en el otro campo, el token temporal de GitHub. |
| 03. Base de datos | Introducir los datos de la base DEV vacía. |
| 04. Empresa y sucursal | Registrar el nombre, RUT y sucursal de prueba que corresponda. |
| 05. Cuenta ROOT | Crear un usuario y una contraseña segura exclusivos de este entorno. |
| 06. Confirmación | Revisar los datos y escribir `INSTALAR` cuando corresponda. |
| 07. Instalación | Observar la barra de progreso y el registro de operaciones. |

Durante el proceso se descargan los dos ZIP, se comprueban sus hashes fijados, se extraen y validan los paquetes, se aplican los tres SQL de instalación, se verifican las 95 tablas, 2 vistas y 3 disparadores previstos y se crean la empresa, sucursal y cuenta ROOT. Se genera `config/database.php` en el directorio privado con permisos 0600 y la contraseña ROOT se almacena mediante `password_hash`. La instalación MySQL conserva localmente su propia configuración de conexión.

El progreso es ponderado por operaciones reales, no es una estimación de tiempo ni un porcentaje exacto de bytes descargados. Los eventos se escriben sin credenciales ni SQL completo en `.setup-status`. El visor consulta el registro de su intento mediante la sesión autorizada (hasta una hora). Se requieren solicitudes PHP concurrentes; si el hosting las serializa, los eventos pueden aparecer agrupados o al final. Sin JavaScript queda disponible el formulario completo sin visor en vivo. Las transiciones respetan la preferencia de movimiento reducido y no usan recursos externos.

No cerrar ni recargar el asistente durante una instalación en curso. Si la conexión se interrumpe, comprobar el estado en el servidor antes de repetir el procedimiento.

## 9. Verificar y finalizar

- Comprobar que el asistente indica instalación completada y que el dashboard permite iniciar sesión con ROOT.
- Confirmar que la configuración MySQL y el código privado están fuera de `public_html`.
- Comprobar que `setup.php` queda bloqueado contra nuevas instalaciones. Retirar el archivo público si ya no es necesario y conservar un respaldo privado del instalador.
- Revocar el token temporal de GitHub.
- Revisar la configuración institucional, las integraciones y las URL antes de conectar terminales o aplicaciones reales.
- Proteger el entorno DEV contra acceso no autorizado; no usar datos personales reales para las pruebas.

## 10. Solución de errores frecuentes

| Mensaje | Qué revisar |
|---|---|
| Falta la carpeta privada | Crear `huellero_yz_private/NOMBRE.DEL.DOMINIO/` fuera de `public_html`. |
| DocumentRoot incorrecto | Configurar el dominio para que apunte a su carpeta `public`. |
| Autorización de instalación inválida | Comprobar que `.setup-key` contiene exactamente la clave local introducida; no confundirla con el token de GitHub. |
| GitHub API HTTP 404 | Revisar los repositorios autorizados, Contents: read, el tag y la publicación de ambas Releases. |
| Retire archivos anteriores del padre de public | Revisar archivos antiguos en la carpeta padre. Conservar `.well-known` y los elementos administrados por cPanel/FTP; no eliminar archivos desconocidos. |
| Directorio privado no está vacío | Revisar si quedaron marcas de un intento previo. No retirarlas si existe una instalación en curso o parcial. |
| No seguro (HTTPS) | Solucionar el certificado SSL antes de introducir credenciales. |

### Recuperar un intento fallido

1. No repetir la petición si se perdió la respuesta: PHP podría seguir trabajando en el servidor.
2. En el directorio privado, mostrar archivos ocultos y revisar `.setup-status`, `.setup-in-progress` y `.setup-work`, si existen. El registro indica la etapa alcanzada. La marca de progreso no demuestra por sí sola que el proceso sigue activo o que ya terminó.
3. Confirmar que no hay instalación ejecutándose, que el fallo fue anterior a la modificación de MySQL y publicación de archivos, que la base DEV sigue vacía y que no hay `app`, `config` u otros componentes instalados.
4. Solo si se cumplen esas condiciones, mover `.setup-status`, `.setup-in-progress` y `.setup-work` a un respaldo privado hermano, por ejemplo `/home2/cca48728/huellero_yz_private/respaldo_intento_01/`. Conservar `.setup-key` si no ha sido expuesta. No colocar el respaldo dentro del directorio que el instalador exige vacío.
5. Corregir la causa del fallo y volver a abrir `setup.php`. Si aparece `.setup-installed`, hay objetos en la base o componentes publicados, detenerse: no retirar los bloqueos para forzar la instalación. Usar un nuevo entorno de pruebas con base vacía o recuperar manualmente con respaldo y revisión técnica.

MySQL DDL no es transaccional: una interrupción puede dejar objetos parciales. Nunca borrar la base de producción ni ejecutar una limpieza automática. Para una reinstalación de DEV ya completado, respaldar la base y las dos ubicaciones, crear una base de pruebas nueva y preparar carpetas vacías; no ejecutar `setup.php` sobre los archivos anteriores.

Para diagnóstico de archivos (sin leer el contenido de la clave):

```bash
ls -la /home2/cca48728/huellero_yz_private/dev.huellero.carnesdiaz.cl/
ls -la /home2/cca48728/public_html/dev.huellero.carnesdiaz.cl/
ls -la /home2/cca48728/public_html/dev.huellero.carnesdiaz.cl/public/
```

Si el mensaje es `Autorizacion de instalacion invalida`, primero revisar la clave local, no las Releases. El instalador comprueba esta clave antes de crear el bloqueo de instalación y antes de descargar GitHub. Si el error es HTTP 404, revisar ambas Releases y los permisos del token; GitHub puede devolver 404 ante recursos privados no autorizados.

## 11. Resumen de rutas

| Elemento | Ruta absoluta del ejemplo |
|---|---|
| Carpeta privada | `/home2/cca48728/huellero_yz_private/dev.huellero.carnesdiaz.cl/` |
| Clave local | `/home2/cca48728/huellero_yz_private/dev.huellero.carnesdiaz.cl/.setup-key` |
| DocumentRoot | `/home2/cca48728/public_html/dev.huellero.carnesdiaz.cl/public/` |
| Instalador PHP | `/home2/cca48728/public_html/dev.huellero.carnesdiaz.cl/public/setup.php` |

Para otra empresa o subdominio, reemplazar el nombre del dominio, el directorio principal de la cuenta cPanel y las credenciales de la nueva base de datos. Mantener la separación entre archivos públicos y privados.

## 12. Dónde queda el código después de instalar

El modo cPanel mantiene el paquete original completo en la carpeta privada, incluidos `app`, `config`, `database`, `diagnostico`, `documentacion`, `scripts`, `storage` y el `public` original. En la raíz web se publican 55 puentes PHP y 82 recursos no PHP del paquete original. Los puentes mantienen las referencias relativas del código original y comprueban HTTPS, host, DocumentRoot y marca de instalación. No usan enlaces simbólicos. Los registros de errores se intentan dirigir a almacenamiento privado; comprobar permisos y que no se publiquen.

Por ello, una cuenta FTP limitada a la carpeta pública no mostrará los directorios internos. No copiarlos a `public_html` para intentar completar la instalación. Cualquier actualizador futuro debe sincronizar el código privado y los recursos públicos; no ejecutar actualizadores históricos sin adaptar esa estructura.

La marca `.setup-installed` bloquea futuras ejecuciones y, al completar el cierre, se retira `.setup-key` y el área temporal. Retirar `setup.php` de la web después de confirmar el éxito y revocar el token. Configurar SMTP, integraciones, políticas de acceso y distribución firmada Windows/Android por separado. El firmador Ed25519 de Windows es independiente de este asistente.

## 13. Actualizar este repositorio público (administrador del proyecto)

Repositorio: `m4570r2/huellero-yz-hosting-instalador`. Para actualizar exclusivamente la documentación, abrir `README.md` en GitHub, pulsar el lápiz, sustituir todo el contenido por este documento y confirmar **Commit changes**. No es necesario cambiar `setup.php` ni crear una Release solo por editar el README.

Para publicar el instalador 0.1.3, si aún no está publicado, utilizar el perfil `huelleroyz_hosting_instalador` de GitHub Manager, sin workflow. En su carpeta `ENTRADA`, preparar `setup.php` 0.1.3, `update.php` 0.1.0 y este `README.md`; confirmar `PUBLICO` y `SUBIR`. La Release pública opcional debe usar `v0.1.3` y adjuntar `setup.php` y su `SHA256.txt` originales. Mantenerla como preliminar. Conservar ambas Releases originales `v2026.12.14`. En la Release Hosting `v2026.12.15-r28`, adjuntar también el paquete completo `Huellero_YZ_Hosting.zip` y `SHA256_HOSTING_R28_INSTALACION.txt`, sin retirar el parche universal. Database no cambia. No subir claves, bases SQL privadas, respaldos ni credenciales a este repositorio.

## 14. Lista de comprobación

- [ ] Subdominio nuevo y certificado HTTPS válido.
- [ ] DocumentRoot termina en `/public` y coincide con el nombre DNS.
- [ ] Carpeta privada creada fuera de todas las raíces web, permisos 0700.
- [ ] `.setup-key` privada, de 64 caracteres hexadecimales, permisos 0600.
- [ ] `setup.php` 0.1.3 en la carpeta pública correcta.
- [ ] Base MySQL vacía y usuario exclusivo autorizado.
- [ ] Ambas Releases privadas publicadas con sus ZIP originales.
- [ ] Token temporal de lectura autorizado para ambos repositorios.
- [ ] Instalación completada; dashboard y objetos SQL comprobados.
- [ ] Instalador retirado y token revocado; integraciones y seguridad revisadas.

---

**Nota de versión:** Setup 0.1.3 incorpora Hosting R28 y conserva Database v2026.12.14. Inicializa el nombre institucional con la razón social indicada, sin migración SQL; el color inicial sigue siendo burdeo y se configura desde ROOT en `index.php?identidad=1`. No modifica los menús. Se mantienen las protecciones y el visor de progreso. Pendiente prueba integral en cPanel con las Releases publicadas. No instalar sobre producción.


---

# Actualización web de Hosting — Update 0.1.0

Versión preliminar para aplicar el parche R28 a instalaciones existentes creadas mediante Setup, sin reinstalar MySQL. **No está limitada al dominio DEV.** El modo piloto web no admite instalaciones tradicionales dentro de public_html; para ellas se conserva el actualizador CLI universal R28. Una instalación independiente creada mediante Setup, fuera de todas las raíces web, también se puede reconocer; en ese modo es obligatorio suspender el tráfico externamente, porque sus scripts directos no consultan el marcador de mantenimiento.

## A. Publicar el paquete privado

En `m4570r2/huellero-yz-hosting`, publicar o revisar la Release `v2026.12.15-r28` (no borrador). Adjuntar el ZIP original `Huellero_YZ_Hosting_R28_ACTUALIZACION_UNIVERSAL.zip` y `SHA256_HOSTING_R28_UNIVERSAL.txt`. El actualizador fija el hash del ZIP en su código. No sustituirlo por el ZIP completo ni recomprimirlo. Los dos ZIP son adjuntos distintos de la misma Release. Conservar `v2026.12.14` para los instaladores antiguos. Setup 0.1.3 usa el paquete completo R28 de la misma Release, no el parche.

## B. Publicar el acceso web

Perfil GitHub Manager: `huelleroyz_hosting_instalador`, repositorio `m4570r2/huellero-yz-hosting-instalador`, público, sin workflow. El paquete de código público contiene Setup 0.1.3, `update.php` 0.1.0 sin cambios y este README. Revisar el contenido de ENTRADA y subir el código. Opcionalmente publicar `update-v0.1.0` como prerelease y adjuntar `update.php` y su `SHA256.txt`. Nunca publicar el parche privado ni credenciales en ese repositorio.

## C. Ejecutar en cPanel

1. Exportar la base y respaldar los archivos de la instalación que se actualizará. Programar una ventana de mantenimiento y detener operaciones activas.
2. Subir únicamente `update.php` al DocumentRoot existente, junto a `index.php`. Para el ejemplo DEV: `/home2/cca48728/public_html/dev.huellero.carnesdiaz.cl/public/update.php`. No subirlo a `/public/setup/`. No modificar DocumentRoot, `.setup-installed`, `.setup-key` ni la base.
3. Iniciar sesión como ROOT en el dashboard de ese dominio y abrir `https://dev.huellero.carnesdiaz.cl/update.php` (sustituir el dominio según corresponda). Usar HTTPS con certificado válido.
4. Confirmar contraseña ROOT e introducir un token GitHub temporal de solo lectura (`Contents: Read-only`) para el repositorio privado Hosting. No es la clave local de Setup. No usar un token compartido ni guardarlo en el servidor.
5. Pulsar **Verificar sin aplicar**. Se descarga y prepara el parche en `.yz-updates` privado, sin cambiar archivos operativos. Debe indicar compatibilidad.
6. Volver a introducir las credenciales, confirmar respaldo y mantenimiento, escribir `ACTUALIZAR` y pulsar **Actualizar hosting**. Se repiten las verificaciones, se respaldan los destinos afectados, se aplican los cambios y se comprueban los hashes finales. El indicador de actividad no es un porcentaje ni un visor en vivo.
7. Al finalizar, comprobar el dashboard, identidad institucional (`index.php?identidad=1`), API, marcaciones, usuarios y recursos gráficos. Retirar `update.php` del DocumentRoot y revocar el token.

## D. Protección y recuperación

- ROOT autenticado y activo, confirmación de contraseña, CSRF, HTTPS. El token no se almacena ni se envía al CDN.
- El parche es específico para R28 y exige archivos originales compatibles; no ejecuta SQL ni toca `config/database.php`, datos o fotografías. No hace una copia completa de MySQL: exportarla antes.
- En instalaciones separadas, se usa `.setup-in-progress` como marcador de mantenimiento para que los puentes existentes rechacen nuevas peticiones PHP; no cancela peticiones ya iniciadas. No se garantiza una actualización sin interrupción.
- La descarga, respaldo y registro `estado.json` quedan bajo `<raíz privada>/.yz-updates/r28_.../`. Mantener esta ruta fuera de toda raíz web. Si un error controlado ocurre durante las copias, se intenta revertir los cambios del intento. Una interrupción abrupta puede dejar el marcador y una actualización parcial; no borrarlo ni reintentar automáticamente. Revisar `respaldo/plan.json`, `respaldo/estado.json` y hashes con soporte técnico.
- Si el archivo no es compatible o hay personalizaciones, se detiene sin reemplazarlas. No desactivar la verificación.

## E. Alcance actual y futuras versiones

Prueba local del núcleo en una estructura separada: 65 destinos, segunda ejecución sin cambios, rechazo de archivo personalizado y conservación de configuración MySQL. Sintaxis PHP comprobada. Pendiente prueba del login ROOT, descarga GitHub con credenciales reales y ejecución HTTP en cPanel; el entorno local no dispone de PDO MySQL, cURL ni ZipArchive.

El piloto no consulta `latest` ni ejecuta futuras Releases sin revisión. Para cada nuevo parche se requiere actualizar el catálogo/hash permitido del actualizador. La evolución recomendada es un catálogo de actualizaciones firmado, verificado con una clave pública dedicada, con versión de origen/destino, dependencias y migraciones revisadas. No se ha implementado ese catálogo en esta versión.

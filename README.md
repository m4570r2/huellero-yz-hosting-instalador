# Huellero YZ — Setup web 0.1.1 (preliminar)

Instalador público para una **instalación nueva y aislada de prueba**, no una actualización del hosting actual. No incluye código privado, SQL, credenciales ni datos reales. El código del hosting conserva referencias institucionales y URLs existentes; la personalización integral y la reorganización del menú son fases posteriores.

## Repositorios y archivos de Release

| Repositorio | Visibilidad | Tag exacto | Archivo adjunto |
|---|---|---|---|
| m4570r2/huellero-yz-hosting | Privado | v2026.12.14 | Huellero_YZ_Hosting.zip |
| m4570r2/huellero-yz-database | Privado | v2026.12.14 | Huellero_YZ_Database.zip |
| m4570r2/huellero-yz-hosting-instalador | Público | rama main | setup.php y README.md |

Publicar las dos Releases privadas, inicialmente como preliminares (no borradores). Utilizar exactamente los ZIP entregados, no recomprimirlos. Se pueden adjuntar los SHA256.txt de cada paquete. El instalador usa hashes SHA256 fijados en su código (no confía únicamente en un hash descargado con el paquete). No consulta latest ni instala archivos de otra versión. Cuando se prepare un nuevo par compatible, revisar el código público y actualizar las referencias y hashes.

## Subida del instalador público

Perfil `huelleroyz_hosting_instalador` en GitHub Manager, destino `m4570r2/huellero-yz-hosting-instalador`, sin workflow. Descomprimir el ZIP en ENTRADA, subir únicamente estos dos archivos y confirmar PUBLICO y SUBIR. No se necesita una Release pública.

## Preparación en cPanel (incluye restricción public_html)

1. Crear un subdominio de prueba con HTTPS, por ejemplo `dev.huellero.carnesdiaz.cl`. PHP 8.1 o superior, pdo_mysql, cURL, ZipArchive y OpenSSL. Permitir conexiones HTTPS a GitHub y CDN. PHP debe ejecutarse como propietario de los archivos y tener acceso al directorio privado (sin restricciones open_basedir que lo impidan).

   **Modo cPanel restringido:** configurar el DocumentRoot como `public_html/NOMBRE.DEL.SUBDOMINIO/public`. El nombre de la carpeta del subdominio debe coincidir con su nombre DNS en minúsculas. Crear una carpeta independiente `huellero_yz_private/NOMBRE.DEL.SUBDOMINIO` en el directorio principal de la cuenta, fuera de `public_html`. Tanto `huellero_yz_private` como su subcarpeta deben tener permisos 0700, no deben ser enlaces simbólicos y no deben estar publicados por otro dominio o alias. El instalador obtiene estas rutas a partir de la raíz web real. Ejemplo para Carnes Díaz DEV:

   ```text
   /home2/cca48728/
   ├── huellero_yz_private/                         (0700)
   │   └── dev.huellero.carnesdiaz.cl/              (0700)
   │       └── .setup-key                           (0600)
   └── public_html/
       └── dev.huellero.carnesdiaz.cl/
           └── public/
               └── setup.php
   ```

   No colocar claves ni directorios privados en el padre web de `public`. Si existe el setup anterior en ese padre, retirarlo y reemplazarlo por la versión 0.1.1 dentro de `public`. Si hubo una clave antigua allí, retirarla y generar una nueva fuera de `public_html`. El padre web debe contener solo `public` y, opcionalmente, `.well-known` (no enlaces). La raíz privada debe estar vacía salvo `.setup-key`; la raíz web debe estar vacía salvo `setup.php` y `.well-known`.

   **Modo independiente:** sigue disponible el diseño original con DocumentRoot apuntando a `public/` dentro de un directorio de aplicación fuera de todas las raíces web. En ese caso, `.setup-key` se crea en el padre de `public`.

   No instalar sobre producción. Verificar en cPanel que ninguna otra raíz web o alias publica el directorio privado. No desactivar restricciones de seguridad del proveedor.

2. Crear una base MySQL vacía y asignar un usuario exclusivo con permisos CREATE, ALTER, INDEX, REFERENCES, CREATE VIEW, SHOW VIEW, TRIGGER, SELECT, INSERT, UPDATE, DELETE y los necesarios para las funciones del sistema. Si el servidor permite CREATE DATABASE, el asistente también puede crear la base. No seleccionar una base usada. MySQL 5.7.37 es el origen del esquema; el despliegue debe verificarse con la versión real del servidor.
3. Revisar y descargar `setup.php` del repositorio público. Subir **solo ese archivo** a la raíz web `public/` del subdominio nuevo. No subir README ni el ZIP completo al servidor web.
4. Crear la autorización local antes de abrir el instalador. Desde Terminal cPanel, situarse en el directorio privado indicado en el paso 1 (en cPanel restringido, `huellero_yz_private/NOMBRE.DEL.SUBDOMINIO`; en modo independiente, el padre de public) y ejecutar:

   ```sh
   php -r 'umask(0077); $p=".setup-key"; if(file_exists($p)){exit("Ya existe\n");} $k=bin2hex(random_bytes(32)); if(file_put_contents($p,$k.PHP_EOL)!==65){exit("Error\n");} chmod($p,0600); echo $k.PHP_EOL;'
   ```

   Si no hay Terminal, generar una clave de 64 caracteres hexadecimales en el equipo y crear el archivo `.setup-key` en el directorio privado correcto desde cPanel, con permisos 0600. No subirlo a GitHub ni compartirlo. Copiar su valor únicamente al campo de autorización del asistente.
5. En GitHub crear un token granular temporal limitado a los dos repositorios privados y con permiso de repositorio **Contents: Read-only** (Metadata lectura implícita). No usar un token de escritura ni el de GitHub Actions. Caducidad corta. Documentación: https://docs.github.com/en/rest/releases/assets . El asistente no persiste ese token ni lo reenvía a destinos CDN. Evitar proxies, WAF o registros que almacenen cuerpos POST.
6. Abrir `https://pruebas.example.com/setup.php`. Completar autorización, token temporal, conexión MySQL, empresa, RUT, sucursal inicial y usuario ROOT. Escribir INSTALAR. El asistente verifica las dos descargas, extrae en directorio privado, aplica los tres SQL en orden, comprueba los nombres de las 95 tablas, 2 vistas y 3 disparadores y crea empresa/sucursal/ROOT. Genera config/database.php fuera de public con permisos 0600. Los datos MySQL deben conservarse localmente porque son requeridos por la aplicación. La contraseña ROOT se guarda mediante password_hash. No se guardan contraseñas de GitHub.
7. Tras el resultado correcto, retirar setup.php, revocar el token temporal, verificar el login y probar cada módulo. Configurar manualmente SMTP, políticas y distribución firmada Windows/Android si corresponde. No conectar terminales ni usuarios reales hasta completar pruebas.

## Funcionamiento del modo cPanel restringido

- El paquete original se conserva completo en la carpeta privada, incluidos sus scripts PHP originales y recursos. El instalador genera 55 puentes PHP en la raíz web; cada puente exige el host y DocumentRoot correctos, HTTPS y una instalación completada. El código PHP original mantiene sus referencias a `__DIR__` y a los archivos vecinos. Se copian los otros 82 archivos públicos sin cambios (incluida la protección .htaccess original). No se crean enlaces simbólicos.
- La base de datos, configuración, staging, autorización y marcadores permanecen fuera de `public_html`. Los puentes intentan dirigir los errores PHP a un archivo privado. Se requiere comprobar en el hosting que PHP tiene permisos de acceso y que los logs no se publican.
- Es una distribución experimental: los cambios futuros en recursos públicos (CSS, JS, APK, paquetes de cliente y nuevas entradas PHP) necesitarán sincronización explícita con la raíz web. No ejecutar actualizadores históricos sobre esta estructura hasta adaptar su mecanismo de publicación. No utilizar terminales reales ni conectar servicios de producción; el código original aún conserva URLs históricas.
- Pruebas locales: sintaxis PHP del instalador y 55 puentes, copia idéntica de 82 recursos, rutas privadas, permisos, bloqueo por host/DocumentRoot/HTTPS, bloqueo por instalación parcial, carga de un script de prueba con includes relativos y compatibilidad con el modo independiente. No se ha ejecutado una instalación completa contra GitHub privado/MySQL ni el dashboard en cPanel.

## Protección y recuperación

- HTTPS obligatorio, CSRF, clave local de un solo uso, hashes fijos, extracción con validación de rutas y límites, sin redirección de credenciales, sin sobrescritura de instalaciones existentes.
- El asistente exige una base vacía y bloquea reintentos después de comenzar. MySQL DDL no es transaccional. Una interrupción puede dejar una base o archivos parciales. Se registra la etapa sin credenciales en `.setup-status` en el directorio privado y se conservan `.setup-in-progress` y staging para revisión. **No borrar tablas ni retirar el bloqueo automáticamente.** Si falla antes de modificar MySQL, revisar y preparar un nuevo entorno vacío; si falla después, usar una nueva base y una carpeta nueva de pruebas, o recuperar manualmente con respaldo y revisión técnica.
- La marca `.setup-installed` bloquea nuevas ejecuciones y se elimina la autorización local al finalizar. No volver a subir setup.php al entorno instalado.
- SHA256 fija los bytes revisados; no constituye una firma digital independiente. La autenticidad del instalador público depende de verificar su origen y controlar el repositorio público. Se conserva el Firmador Ed25519 para las actualizaciones Windows, independiente de este setup.
- No incluye importación de datos reales, actualización de producción, personalización completa, validación legal, ni migraciones futuras. Pendiente prueba integral MySQL/cPanel y de todos los módulos. No declarar listo para producción.

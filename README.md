# Huellero YZ — Setup y Update universales 1.0.0
15-12-2026 · cPanel / PHP 8.1+ (PDO MySQL, cURL, ZIP, OpenSSL) · HTTPS válido.

## Contrato permanente
- Repositorio privado Hosting: `m4570r2/huellero-yz-hosting`.
- Repositorio privado Database: `m4570r2/huellero-yz-database`.
- Repositorio público de distribución: `m4570r2/huellero-yz-hosting-instalador`.
- Setup y Update consultan la última **Release estable** de Hosting a través de GitHub (`releases/latest`), no un tag fijado ni el código de una rama. Una Release en borrador, prerelease o un commit sin Release no se instala.
- El catálogo `release-manifest.json` de esa Release indica nombre y SHA256 de la fuente completa, la Release compatible de Database y los parches acumulativos por versiones de origen. Los PHP no contienen los hashes de R28.2 ni los de futuras versiones. El catálogo se valida contra el digest SHA256 que informa GitHub por HTTPS autenticado; los ZIP se contrastan con el catálogo y el digest API cuando está disponible. No hay firma Ed25519 independiente.
- El formato del catálogo y las reglas de seguridad se mantienen estables. No cargar código remoto arbitrario por cambios en una rama; las publicaciones se aprueban como Releases estables.
- La actualización admite código y recursos gestionados, archivos nuevos y eliminaciones declaradas, sin ejecutar SQL ni scripts de terceros y sin reinstalar MySQL. Los cambios de esquema necesitarán migración revisada por separado; no se simula una migración exitosa.
- Un origen sin parche compatible, un catálogo ausente o un hash diferente da error; **no** se considera actualizado. No permite downgrades.
- Las instalaciones separadas por cPanel y las independientes creadas con Setup son las compatibles con este acceso web. Las instalaciones históricas sin registro de versión o dentro de public_html sin aislamiento requieren revisión/migración previa.

## 1. Publicación inicial (solo una vez se sustituyen los PHP)

### Repositorio público con GitHub Manager
1. Extraiga `Huellero_YZ_HOSTING_INSTALADOR_PUBLICO_1_0_0.zip`.
2. En el perfil `huelleroyz_hosting_instalador`, prepare ENTRADA con **setup.php, update.php, README.md** y el archivo SHA256 público. No mezcle archivos privados.
3. Confirme destino público `m4570r2/huellero-yz-hosting-instalador`, sin workflow, y suba. Puede crear Release pública tag `v1.0.0` con ambos PHP y SHA256 público. Título: «Huellero YZ Hosting — Setup y Update universales 1.0.0». Descripción: «Consulta dinámica de Releases estables; verificación SHA256; instalación nueva y actualización protegida sin reinstalación de datos».
4. Sustituya una única vez los PHP antiguos en el DocumentRoot de cada instalación. No reinstale ni toque .setup-installed, config o la base.

### Repositorio privado Hosting (R28.2)
El código fuente completo R28.2 ya entregado se sube con el perfil `huelleroyz_hosting` en:
`C:\scripts\HuelleroYZ_Herramientas\GITHUB_MANAGER\PROYECTOS\huelleroyz_hosting\ENTRADA`.
No ponga allí el ZIP contenedor de assets.

En Releases, cree o edite `v2026.12.15-r28.2` (título «Huellero YZ Hosting R28.2 — Configuración e identidad unificada»). Desmarque prerelease y publique como Latest únicamente una vez aprobados los archivos. Conserve los releases y assets históricos.

Extraiga `Huellero_YZ_RELEASE_PRIVADA_R28_2_DINAMICA.zip` y adjunte exactamente estos cuatro archivos **individualmente**:
- `Huellero_YZ_Hosting.zip`: fuente completa limpia (347 archivos).
- `Huellero_YZ_Hosting_R28_2_PATCH_DINAMICO.zip`: parche acumulativo desde R28/R28.1 (33 rutas: los 32 cambios fuente más el README de la versión para converger con la instalación limpia).
- `release-manifest.json`: catálogo que consumen Setup y Update.
- `SHA256.txt`: control manual de integridad.

No adjunte el ZIP contenedor. Si ya existe algún asset con el mismo nombre, compare el hash y conserve si coincide. No sobrescriba una Release inmutable ni reemplace assets con hashes distintos: revise primero y publique una revisión nueva si corresponde. Database no cambia: debe existir su Release estable `v2026.12.14` con `Huellero_YZ_Database.zip` original. No subir la base real ni credenciales.

## 2. Nueva instalación cPanel (en cualquier dominio)
1. Cree el dominio con certificado válido. En Dominios > Manage > Document Root establezca `/public_html/NOMBRE.DEL.DOMINIO/public`. El dominio debe coincidir con su carpeta. Ejemplo DEV: `/home2/cca48728/public_html/dev.huellero.carnesdiaz.cl/public/`.
2. En Administrador de archivos, fuera de public_html cree `/home2/cca48728/huellero_yz_private/NOMBRE.DEL.DOMINIO/` (sustituya cuenta y dominio reales). Asigne permisos 0700 a `huellero_yz_private` y a la carpeta del dominio. No coloque archivo privado dentro de public_html.
3. Genere una clave local aleatoria de 32 bytes desde PowerShell (64 caracteres hexadecimales; además queda copiada en el portapapeles):
   ```powershell
   $b=New-Object byte[] 32; $rng=[System.Security.Cryptography.RandomNumberGenerator]::Create(); $rng.GetBytes($b); $rng.Dispose(); $key=[BitConverter]::ToString($b).Replace("-","").ToLower(); $key | Set-Clipboard; Write-Host $key
   ```
   En la carpeta privada del dominio, cree **.setup-key** con solo la clave generada, permisos 0600. Active «Show Hidden Files» si no se ve. No use una clave previamente compartida.
4. Suba solamente `setup.php` y `update.php` a la carpeta pública `.../public/` (junto al futuro index.php, **no** dentro de public/setup). La carpeta pública debe estar vacía salvo los dos PHP y metadatos admitidos de cPanel. La privada debe estar vacía excepto .setup-key.
5. Cree una base MySQL vacía exclusiva de la instalación, un usuario exclusivo con los privilegios necesarios sobre esa base, y asócielo en cPanel. No use la base de producción para una prueba.
6. Genere un PAT fine-grained temporal de GitHub con Contents: Read-only para los repositorios privados Hosting y Database (sin escribir). No es .setup-key ni la contraseña ROOT ni la contraseña MySQL.
7. Abra `https://NOMBRE.DEL.DOMINIO/setup.php`. Introduzca la clave local, PAT temporal, datos MySQL, razón social, RUT, sucursal y cuenta ROOT. Confirme INSTALAR. El asistente consulta Latest, descarga los paquetes compatibles y verifica su integridad, muestra progreso real por etapas, verifica inventario MySQL y publica el dashboard.
8. Pruebe el inicio ROOT, empresa, colores, terminal de prueba y API. Si vuelve a abrir setup.php tras completar, se redirige a update.php; no reinstala. Después del éxito se elimina .setup-key. Revoque el PAT temporal. No use HTTPS con advertencias.

## 3. Actualizar una instalación existente (no ejecutar Setup para reinstalar)
1. Antes de aplicar, exporte MySQL, respalde los archivos públicos y privados y suspenda las operaciones durante mantenimiento. La herramienta respalda archivos cambiados, no realiza una exportación completa de MySQL.
2. Suba el nuevo update.php una sola vez al DocumentRoot público y, opcionalmente, setup.php universal. Inicie sesión ROOT en ese mismo dominio.
3. Abra `https://NOMBRE.DEL.DOMINIO/update.php`. Mostrará versión registrada. Introduzca contraseña ROOT y PAT temporal Contents: Read-only de Hosting, pulse **Buscar actualizaciones**. Se consulta Latest cada vez, descarga y verifica el parche si corresponde, sin modificar archivos operativos.
4. Si existe una nueva versión compatible, vuelva a confirmar contraseña y PAT, marque el respaldo y la ventana de mantenimiento, escriba ACTUALIZAR y pulse Actualizar hosting. Se verifica de nuevo Latest y los archivos de origen. Si un archivo cambió o es personalizado, rechaza la operación. Después de aplicar, se actualiza el registro privado de versión solo al finalizar correctamente las copias. Los puentes PHP y recursos públicos se sincronizan.
5. Recargue dashboard. Confirme R28.2, Configuración del sistema, API, usuarios y terminales. Revocar el PAT temporal.
6. Opcional: para detección al **abrir** update.php sin tener que ingresar token en cada visita, un administrador puede crear **.github-read-token** en la carpeta privada del dominio (no public_html), permisos 0600, con un PAT exclusivo de lectura de Hosting y caducidad razonable. No es necesario ni se guarda automáticamente por el PHP. Solo ROOT autenticado consulta con esa credencial: no se imprime ni envía al navegador/CDN. Si no existe, se usa la entrada manual. No se instala nada automáticamente al abrir: requiere confirmación ROOT y respaldo.
7. Si pierde conexión, no reintente ni quite .setup-in-progress: consulte `<privada>/.yz-updates/update_.../respaldo/plan.json` y `estado.json`. Un error controlado intenta revertir las escrituras; un cierre abrupto puede exigir recuperación manual. El marcador bloquea nuevas solicitudes a los puentes cPanel, pero no cancela solicitudes que ya estaban ejecutándose; en instalaciones directas hay que suspender tráfico externamente.

## 4. Publicar cualquier versión futura (R29, R30…)
No editar los PHP. Cada Release estable debe incluir la fuente completa limpia, catálogo del mismo formato y uno o más parches acumulativos autorizados desde **todos** los orígenes que se quiera mantener soportados. La versión indicada en la interfaz del producto debe corresponder a la del tag publicado por el administrador. No hace falta publicar de nuevo la base si no cambia.

Herramienta separada `PREPARAR_RELEASE.py` (Python 3, sin dependencias): prepara assets y calcula hashes. Ejemplo ilustrativo, con versiones reales y ZIP limpios correspondientes:
```powershell
py -3 .\PREPARAR_RELEASE.py --tag v2026.12.16-r29 --source .\Huellero_YZ_Hosting_R29_CODIGO_FUENTE.zip --database-tag v2026.12.14 --database-zip .\Huellero_YZ_Database.zip --from-source "v2026.12.15-r28.2=.\Huellero_YZ_Hosting_R28_2_CODIGO_FUENTE.zip" --from-source "v2026.12.15-r28=.\Huellero_YZ_Hosting_IDENTIDAD_R28_CODIGO_FUENTE.zip" --out .\RELEASE_R29
```
Repita --from-source para R28.1 u otros orígenes si guarda sus fuentes limpias exactas. También admite --existing-patch "TAG[,TAG]=ZIP" para un parche compatible revisado. El script escribe un directorio nuevo, no publica nada. Revise los cambios, no incluya datos personales, configuración real ni secretos y publique la fuente vía GitHub Manager. Adjunte los assets individuales y marque Latest al terminar las pruebas. Si cambia el esquema, no use esta herramienta como migrador; revise la transición de base primero. La versión del motor (1.0.0) no sube con cada Release de aplicación.

## 5. Comprobaciones y límites
Probado localmente con PHP 8.4: sintaxis de ambos PHP, catálogo simulado R28.2/R29/R35.1, rechazo de prerrelease y catálogo alterado; aplicación real del parche de archivos sobre fixtures R28 y R28.1 separados (48 destinos cada uno, incluido README), detección de R28.2 ya aplicada, preservación de config/database.php, identidad y storage, rechazo de archivo personalizado y diseño de nuevos puentes/eliminaciones. SQL analizado en local. No se ha ejecutado la instalación completa contra MySQL real, ni una petición autenticada a las Releases reales de GitHub ni HTTP en el cPanel del usuario. Probar primero en DEV; no publicar como estable para producción sin validar. Cambios del formato de catálogo, de compatibilidad PHP/MySQL o del modelo de firma podrían requerir una futura revisión del motor; los cambios de versión ordinarios no.

Si en el navegador aparece «No seguro», solucione TLS antes de introducir contraseñas. Revocar cualquier PAT que se haya compartido en mensajes; no reutilizarlo.

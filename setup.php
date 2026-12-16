<?php
declare(strict_types=1);
// Setup universal 1.0.0 — instalación nueva desde la Release estable.
final class YzSetupError extends RuntimeException {}
function yz_fail(string $m): never { throw new YzSetupError($m); }
function yz_h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8'); }
function yz_post(string $name): string { $v=$_POST[$name]??''; if(!is_string($v)) yz_fail('Campo no valido.'); return $v; }
function yz_items(string $dir): array { $a=scandir($dir); if($a===false) yz_fail('No se pudo leer directorio.'); return array_values(array_diff($a,['.','..'])); }
// Metadatos del proveedor: no se leen, eliminan ni copian archivos de cuota.
// No se permiten enlaces ni contenido ejecutable en cgi-bin.
function yz_web_metadata(string $dir,string $name,bool $shared): bool {
    $p=$dir.'/'.$name;
    if(is_link($p))return false;
    if($name==='.well-known')return is_dir($p);
    if(!$shared)return false;
    if($name==='.ftpquota'&&is_file($p)){
        $size=filesize($p);return $size!==false&&$size<=1024;
    }
    if($name==='cgi-bin'&&is_dir($p))return yz_items($p)===[];
    return false;
}
// En cPanel restringido el codigo original completo vive fuera de public_html.
// Los accesos web PHP son puentes a los scripts originales, no enlaces simbolicos.
function yz_layout(string $pub): array {
    if(basename($pub)!=='public'||realpath($_SERVER['DOCUMENT_ROOT']??'')!==$pub)yz_fail('Configure DocumentRoot en la carpeta public exclusiva del subdominio.');
    $parent=dirname($pub);$web=null;
    for($dir=$parent;$dir!==dirname($dir);$dir=dirname($dir)){
        if(basename($dir)==='public_html'){$web=$dir;break;}
    }
    if($web===null)return ['root'=>$parent,'shared'=>false,'host'=>''];
    $host=basename($parent);
    if(dirname($parent)!==$web||strlen($host)>253||!preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/D',$host))yz_fail('cPanel: utilice public_html/NOMBRE.DEL.SUBDOMINIO/public, sin niveles adicionales.');
    if(strtolower((string)($_SERVER['HTTP_HOST']??''))!==$host)yz_fail('Abra el instalador mediante el subdominio HTTPS correspondiente.');
    $base=dirname($web).'/huellero_yz_private';$root=$base.'/'.$host;
    // No aceptar alias o enlaces en las rutas privadas, ni permisos para otros usuarios.
    foreach([$base,$root] as $d){
        if(is_link($d)||!is_dir($d)||realpath($d)!==$d)yz_fail('Falta la carpeta privada huellero_yz_private/NOMBRE.DEL.SUBDOMINIO fuera de public_html.');
        if((fileperms($d)&0077)!==0)yz_fail('Las carpetas privadas deben tener permisos 0700.');
    }
    foreach(yz_items($parent) as $n)if($n!=='public'&&!yz_web_metadata($parent,$n,true))yz_fail('Retire archivos anteriores del padre de public (incluida cualquier clave antigua). Solo se admite public, .well-known, .ftpquota regular y cgi-bin vacio. No coloque secretos dentro de public_html.');
    return ['root'=>$root,'shared'=>true,'host'=>$host];
}
function yz_rootcheck(string $root,string $pub): void {
    $layout=yz_layout($pub);if($layout['root']!==$root)yz_fail('Ruta privada inconsistente.');
    $allowed=$layout['shared']?['.setup-key']:['public','.setup-key'];
    foreach(yz_items($root) as $n)if(!in_array($n,$allowed,true))yz_fail('El directorio privado no esta vacio o hay una instalacion anterior.');
    foreach(yz_items($pub) as $n)if(!in_array($n,['setup.php','update.php'],true)&&!yz_web_metadata($pub,$n,$layout['shared']))yz_fail('La raiz web debe estar vacia salvo setup.php, update.php y metadatos web permitidos.');
    $keyfile=$root.'/.setup-key';
    if(is_link($keyfile)||!is_file($keyfile))yz_fail('Falta el archivo privado .setup-key fuera de public_html (modo cPanel) o de public (modo independiente).');
    if($layout['shared']&&(fileperms($keyfile)&0077)!==0)yz_fail('La clave privada debe tener permisos 0600.');
    if(!is_writable($root)||!is_writable($pub))yz_fail('Directorios sin permisos de escritura.');
}
function yz_bridge(string $root,string $pub,string $host,string $rel): string {
    // Conserva __DIR__, includes relativos y arbol original de la aplicacion.
    $target=$root.'/public/'.$rel;$marker=$root.'/.setup-installed';
    return "<?php\n// Huellero YZ Setup 0.1.2.1: acceso web al codigo privado.\n"
        .'if (strtolower((string)($_SERVER[\'HTTP_HOST\'] ?? \'\')) !== '.var_export($host,true)
        .' || realpath($_SERVER[\'DOCUMENT_ROOT\'] ?? \'\') !== '.var_export($pub,true)
        .' || empty($_SERVER[\'HTTPS\']) || strtolower((string)$_SERVER[\'HTTPS\']) === \'off\') { http_response_code(403); exit; }'."\n"
        .'if (!is_file('.var_export($marker,true).') || is_file('.var_export($root.'/.setup-in-progress',true).')) { http_response_code(503); exit; }'."\n"
        .'ini_set(\'display_errors\',\'0\'); ini_set(\'log_errors\',\'1\'); ini_set(\'error_log\','.var_export($root.'/.runtime-error.log',true).');'."\n"
        .'if (!chdir('.var_export(dirname($target),true).')) { http_response_code(503); exit; }'."\n"
        .'require '.var_export($target,true).';'."\n";
}
function yz_shared_stage(string $source,string $dest,string $root,string $pub,string $host,string $prefix=''): void {
    if(!mkdir($dest,0700))yz_fail('No se pudo preparar la raiz web.');
    foreach(yz_items($source) as $n){
        $from=$source.'/'.$n;$to=$dest.'/'.$n;$rel=$prefix.$n;
        if(is_link($from)||in_array(strtolower($rel),['setup.php','update.php'],true))yz_fail('Recurso web o instalador reservado no permitido.');
        if(is_dir($from)){yz_shared_stage($from,$to,$root,$pub,$host,$rel.'/');continue;}
        if(!is_file($from))yz_fail('Recurso web no valido.');
        if(str_ends_with(strtolower($n),'.php')){
            $code=yz_bridge($root,$pub,$host,$rel);
            if(file_put_contents($to,$code,LOCK_EX)!==strlen($code))yz_fail('No se pudo preparar acceso PHP.');
        }else{
            // Solo formatos publicos presentes en la Release fijada; nunca configuraciones ni SQL.
            if($n!=='.htaccess'&&!in_array(strtolower(pathinfo($n,PATHINFO_EXTENSION)),['css','js','ico','ps1','py','png','jpg','jpeg','gif','webp','svg','woff','woff2','ttf'],true))yz_fail('Formato web no revisado en esta distribucion.');
            if(!copy($from,$to))yz_fail('No se pudo preparar recurso web.');
        }
    }
}
function yz_request(string $url,string $accept,string $bearer=''): array {
    $u=parse_url($url); $host=strtolower($u['host']??'');
    if(($u['scheme']??'')!=='https'||isset($u['user'])||isset($u['pass'])||isset($u['port'])||!in_array($host,['api.github.com','release-assets.githubusercontent.com','objects.githubusercontent.com','github-releases.githubusercontent.com'],true)) yz_fail('Destino de descarga no permitido.');
    if($bearer!=='' && $host!=='api.github.com') yz_fail('No se permite enviar credenciales fuera de la API.');
    $headers=['Accept: '.$accept,'User-Agent: HuelleroYZ-Setup/1.0.0','X-GitHub-Api-Version: 2022-11-28'];
    if($bearer!=='') $headers[]='Authorization: Bearer '.$bearer;
    $body=''; $location=''; $ch=curl_init($url);
    curl_setopt_array($ch,[CURLOPT_HTTPHEADER=>$headers,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>15,CURLOPT_TIMEOUT=>90,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_HEADERFUNCTION=>function($ch,$line)use(&$location){if(stripos($line,'Location:')===0)$location=trim(substr($line,9));return strlen($line);},CURLOPT_WRITEFUNCTION=>function($ch,$chunk)use(&$body){if(strlen($body)+strlen($chunk)>32*1024*1024)return 0;$body.=$chunk;return strlen($chunk);}]);
    $ok=curl_exec($ch); $status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE); curl_close($ch);
    if($ok===false) yz_fail('Fallo HTTPS al consultar GitHub (red, TLS, tiempo o tamano).');
    return [$status,$body,$location];
}
function yz_json(string $url,string $bearer): array {
    [$status,$body]=yz_request($url,'application/vnd.github+json',$bearer);
    if($status!==200) yz_fail('GitHub API HTTP '.$status.'. Revise Release, repositorio y permiso Contents: read.');
    $data=json_decode($body,true,512,JSON_THROW_ON_ERROR); if(!is_array($data))yz_fail('Respuesta GitHub no valida.');return $data;
}
// Protocolo de distribución 1. Los repositorios son constantes; las versiones no.
const YZ_HOSTING_REPO='m4570r2/huellero-yz-hosting';
const YZ_DATABASE_REPO='m4570r2/huellero-yz-database';
const YZ_CATALOG_NAME='release-manifest.json';
function yz_sha($v): bool {return is_string($v)&&preg_match('/^[a-f0-9]{64}$/D',$v)===1;}
function yz_tag($tag): bool {return is_string($tag)&&preg_match('/^v[0-9]{4}\.[0-9]{2}\.[0-9]{2}(?:-r[0-9]+(?:\.[0-9]+){0,3})?$/D',$tag)===1&&strlen($tag)<=45;}
function yz_version(string $tag): string {
    if(!yz_tag($tag))yz_fail('Tag de version no reconocido.');
    return preg_match('/-r([0-9.]+)$/D',$tag,$m)?$m[1]:'0';
}
function yz_repo_release(string $repo,string $bearer,?string $tag=null): array {
    if(!in_array($repo,[YZ_HOSTING_REPO,YZ_DATABASE_REPO],true)||($tag!==null&&!yz_tag($tag)))yz_fail('Repositorio o tag no permitido.');
    $base='https://api.github.com/repos/'.$repo;
    $r=yz_json($base,$bearer);
    if(($r['private']??false)!==true||strtolower((string)($r['full_name']??''))!==$repo)yz_fail('Repositorio privado inesperado.');
    $release=yz_json($base.'/releases/'.($tag===null?'latest':'tags/'.rawurlencode($tag)),$bearer);
    if(!yz_tag($release['tag_name']??null)||($tag!==null&&$release['tag_name']!==$tag)||($release['draft']??true)!==false||($release['prerelease']??true)!==false)yz_fail('Release no estable, no publicada o incompatible.');
    return $release;
}
function yz_asset(string $repo,array $release,string $name,string $bearer,?string $sha=null): string {
    if(!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,179}$/D',$name))yz_fail('Nombre de asset incorrecto.');
    $matches=array_values(array_filter($release['assets']??[],fn($a)=>($a['name']??'')===$name));
    $a=$matches[0]??[];
    if(count($matches)!==1||!is_int($a['id']??null)||$a['id']<=0||!is_int($a['size']??null)||$a['size']<=0||$a['size']>32*1024*1024||($a['state']??'')!=='uploaded')yz_fail('Falta asset publicado o excede limite: '.$name);
    $apiDigest=$a['digest']??null;
    // El catálogo siempre se autentica mediante el digest de GitHub. Para un ZIP
    // histórico sin digest, se exige el SHA256 contenido en el catálogo autenticado.
    if($apiDigest!==null&&$apiDigest!==''){
        if(!is_string($apiDigest)||!preg_match('/^sha256:([a-f0-9]{64})$/D',$apiDigest,$m))yz_fail('Digest GitHub no reconocido: '.$name);
        if($sha!==null&&!hash_equals($sha,$m[1]))yz_fail('SHA del catalogo y GitHub no coinciden: '.$name);
        $sha=$m[1];
    }
    if(!yz_sha($sha))yz_fail('No hay un SHA256 verificable para '.$name.'.');
    $base='https://api.github.com/repos/'.$repo;
    [$status,$body,$location]=yz_request($base.'/releases/assets/'.$a['id'],'application/octet-stream',$bearer);
    for($i=0;$i<3&&in_array($status,[301,302,303,307,308],true);$i++){
        if(strtolower((string)parse_url($location,PHP_URL_HOST))==='api.github.com')yz_fail('Redireccion inesperada.');
        [$status,$body,$location]=yz_request($location,'application/octet-stream'); // sin token
    }
    if($status!==200||strlen($body)!==$a['size']||!hash_equals($sha,hash('sha256',$body)))yz_fail('Integridad de descarga incorrecta: '.$name);
    return $body;
}
function yz_spec($s): bool {
    return is_array($s)&&is_string($s['asset']??null)&&preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,175}\.zip$/D',$s['asset'])===1&&yz_sha($s['sha256']??null);
}
function yz_validate_catalog(array $c,string $tag): array {
    if(($c['format']??null)!==1||($c['tag']??null)!==$tag||!yz_tag($tag)||!str_contains($tag,'-r')||!yz_spec($c['hosting']??null)||!yz_spec($c['database']??null)||!yz_tag($c['database']['tag']??null)||!is_string($c['database']['schemaVersion']??null)||!preg_match('/^[0-9A-Za-z._-]{1,45}$/D',$c['database']['schemaVersion'])||!is_array($c['updates']??null)||!array_is_list($c['updates'])||count($c['updates'])>100)yz_fail('Catalogo de distribucion incompatible.');
    $from=[];
    foreach($c['updates'] as $u){
        if(!yz_spec($u)||!is_array($u['from']??null)||!array_is_list($u['from'])||!count($u['from'])||!yz_tag($u['database_tag']??null)||$u['database_tag']!==$c['database']['tag'])yz_fail('Ruta de actualizacion no admitida (se requiere mismo esquema).');
        foreach($u['from'] as $f){
            if(!yz_tag($f)||version_compare(yz_version($f),yz_version($tag),'>=')||isset($from[$f]))yz_fail('Origen duplicado, invalido o no anterior.');
            $from[$f]=true;
        }
    }
    return $c;
}
function yz_latest(string $bearer): array {
    $r=yz_repo_release(YZ_HOSTING_REPO,$bearer);
    $body=yz_asset(YZ_HOSTING_REPO,$r,YZ_CATALOG_NAME,$bearer);
    if(strlen($body)>262144)yz_fail('Catalogo demasiado grande.');
    $c=json_decode($body,true,64,JSON_THROW_ON_ERROR);
    if(!is_array($c))yz_fail('Catalogo no valido.');
    return [$r,yz_validate_catalog($c,$r['tag_name'])];
}
function yz_route(array $c,string $from,string $db): array {
    foreach($c['updates'] as $u)if(in_array($from,$u['from'],true)&&$u['database_tag']===$db)return $u;
    yz_fail('No existe un parche acumulativo autorizado desde '.$from.' con base '.$db.'. No se ha modificado la instalacion.');
}

function yz_unpack(string $file,string $dest): void {
    if(!mkdir($dest,0700))yz_fail('No se pudo crear staging.');
    $z=new ZipArchive();if($z->open($file)!==true)yz_fail('ZIP no valido.');
    try {
        $seen=[];$total=0;if($z->numFiles>2000)yz_fail('Demasiados archivos en ZIP.');
        for($i=0;$i<$z->numFiles;$i++){
            $s=$z->statIndex($i);if($s===false)yz_fail('Entrada ZIP no valida.');$n=$s['name'];$dir=str_ends_with($n,'/');$n=rtrim($n,'/');
            if($n===''||str_starts_with($n,'/')||str_contains($n,'\\')||preg_match('/[\x00-\x1f:]/',$n)||preg_match('~(^|/)\.{1,2}(/|$)~',$n)||str_contains($n,'//'))yz_fail('Ruta ZIP no permitida.');
            $k=strtolower($n);if(isset($seen[$k]))yz_fail('Entrada ZIP duplicada.');$seen[$k]=true;
            $ops=0;$attr=0;if($z->getExternalAttributesIndex($i,$ops,$attr)&&$ops===ZipArchive::OPSYS_UNIX&&(($attr>>16)&0170000)===0120000)yz_fail('Enlace simbolico no permitido.');
            $total+=(int)$s['size'];if($total>128*1024*1024||$s['size']>32*1024*1024)yz_fail('ZIP excede limite de extraccion.');
            $out=$dest.'/'.$n;if($dir){if(!is_dir($out)&&!mkdir($out,0700,true))yz_fail('No se pudo extraer directorio.');continue;}
            if(!is_dir(dirname($out))&&!mkdir(dirname($out),0700,true))yz_fail('No se pudo crear carpeta.');
            $bytes=$z->getFromIndex($i);if($bytes===false||strlen($bytes)!==$s['size']||file_put_contents($out,$bytes,LOCK_EX)!==strlen($bytes))yz_fail('Error de extraccion.');chmod($out,0600);
        }
    }finally{$z->close();}
}
// Parser deliberadamente limitado a los tres SQL fijados por hash, no para SQL arbitrario.
// Los delimitadores de sentencia estan al final de linea en esta distribucion.
function yz_sql(string $sql): array {
    $delimiter=';';$buf='';$out=[];
    foreach(preg_split('/\r\n|\n|\r/',$sql) as $line){
        $t=trim($line);if($t===''||str_starts_with($t,'--'))continue;
        if(preg_match('/^DELIMITER\s+(;|\$\$)$/i',$t,$m)){if(trim($buf)!=='')yz_fail('DELIMITER dentro de una sentencia.');$delimiter=$m[1];continue;}
        $buf.=$line."\n";
        if(str_ends_with($t,$delimiter)){$stmt=trim(substr(rtrim($buf),0,-strlen($delimiter)));if($stmt!=='')$out[]=$stmt;$buf='';}
    }
    if(trim($buf)!=='')yz_fail('SQL incompleto.');return $out;
}
function yz_public_permissions(string $dir): void {
    if(!chmod($dir,0755))yz_fail('No se pudieron ajustar permisos web.');
    foreach(yz_items($dir) as $n){$p=$dir.'/'.$n;if(is_dir($p))yz_public_permissions($p);elseif(!chmod($p,0644))yz_fail('No se pudieron ajustar permisos web.');}
}
function yz_uid(): string {$h=bin2hex(random_bytes(16));return substr($h,0,8).'-'.substr($h,8,4).'-4'.substr($h,13,3).'-a'.substr($h,17,3).'-'.substr($h,20);}
function yz_remove(string $d): void {foreach(yz_items($d) as $n){$p=$d.'/'.$n;if(is_dir($p)&&!is_link($p))yz_remove($p);elseif(!unlink($p))yz_fail('No se pudo limpiar staging.');}if(!rmdir($d))yz_fail('No se pudo retirar staging.');}
function yz_verify_schema(PDO $p,array $manifest): void {
    $sets=[['tables',"SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE'"],['views',"SELECT TABLE_NAME FROM information_schema.VIEWS WHERE TABLE_SCHEMA=DATABASE()"],['triggers',"SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE()"]];
    foreach($sets as [$key,$query]){$a=$p->query($query)->fetchAll(PDO::FETCH_COLUMN);$b=$manifest[$key];sort($a);sort($b);if($a!==$b)yz_fail('Inventario MySQL distinto al manifiesto: '.$key);}
}
// Progreso real: eventos privados, sin SQL, contraseñas, tokens ni URLs temporales.
function yz_event(string $stage,int $percent,string $message,string $state='running'): void {
    $run=$GLOBALS['yz_run']??'';$root=$GLOBALS['yz_progress_root']??'';
    if($root===''||$run==='')return;
    $event=['run'=>$run,'time'=>gmdate('H:i:s'),'stage'=>$stage,'percent'=>max(0,min(100,$percent)),'message'=>$message,'state'=>$state];
    $GLOBALS['yz_last_percent']=$event['percent'];
    $line=json_encode($event,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE)."\n";
    if(@file_put_contents($root.'/.setup-status',$line,FILE_APPEND|LOCK_EX)===false)$GLOBALS['yz_progress_warning']=true;
}
function yz_events(string $root,string $run): array {
    $path=$root.'/.setup-status';if(!is_file($path)||is_link($path))return [];
    $f=@fopen($path,'rb');if(!$f)return [];$events=[];
    try{if(!flock($f,LOCK_SH))return [];while(($line=fgets($f))!==false){$e=json_decode($line,true);if(is_array($e)&&($e['run']??null)===$run){unset($e['run']);$events[]=$e;}}}finally{fclose($f);}
    return $events;
}
function yz_install(string $root,string $pub,string &$stage): void {
    yz_rootcheck($root,$pub);$layout=yz_layout($pub);
    $key=trim((string)file_get_contents($root.'/.setup-key'));
    if(!preg_match('/^[a-f0-9]{64}$/i',$key)||!hash_equals($key,yz_post('install_key')))yz_fail('Autorizacion de instalacion invalida.');
    $bearer=yz_post('github_access');if(!preg_match('/^[A-Za-z0-9_]{20,512}$/',$bearer))yz_fail('Credencial GitHub no valida.');
    $host=trim(yz_post('db_host'));$dbname=trim(yz_post('db_name'));$user=trim(yz_post('db_user'));$dbpass=yz_post('db_pass');
    if(!preg_match('/^[A-Za-z0-9.\-]{1,253}$/',$host)||!preg_match('/^[A-Za-z0-9_]{1,64}$/',$dbname)||$user===''||strlen($user)>128||$dbpass==='')yz_fail('Datos MySQL invalidos.');
    $login=trim(yz_post('root_login'));$pass=yz_post('root_pass');$empresa=trim(yz_post('empresa'));$rut=trim(yz_post('rut'));$suc=trim(yz_post('sucursal'));
    if(!preg_match('/^[A-Za-z0-9_.@-]{1,100}$/',$login)||strlen($pass)<12||strlen($pass)>72||!hash_equals($pass,yz_post('root_repeat'))||$empresa===''||strlen($empresa)>255||$rut===''||strlen($rut)>20||$suc===''||strlen($suc)>255||yz_post('confirm')!=='INSTALAR')yz_fail('Revise datos de empresa, ROOT y confirmacion.');
    // Obtener catálogo antes de escribir en MySQL o crear un bloqueo persistente.
    $stage='Consulta de ultima Release estable';
    [$release,$catalog]=yz_latest($bearer);
    $dbRelease=yz_repo_release(YZ_DATABASE_REPO,$bearer,$catalog['database']['tag']);
    $packages=['hosting'=>[$catalog['hosting'],YZ_HOSTING_REPO,$release], 'database'=>[$catalog['database'],YZ_DATABASE_REPO,$dbRelease]];
    // Marca persistente: evita una segunda ejecucion y protege de instalaciones parciales.
    $lock=fopen($root.'/.setup-in-progress','x');if($lock===false)yz_fail('Ya hay una instalacion en curso.');fwrite($lock,gmdate('c'));fclose($lock);chmod($root.'/.setup-in-progress',0600);
    $GLOBALS['yz_progress_root']=$root;
    yz_event('Preparación',4,'Autorización local validada. Bloqueo de instalación adquirido.');
    $work=$root.'/.setup-work';if(!mkdir($work,0700))yz_fail('No se pudo crear staging.');
    yz_event('Preparación',7,'Área temporal privada creada.');
    $stage='Descarga y verificacion SHA256';
    foreach($packages as $kind=>[$spec,$repo,$packageRelease]){
        $label=$kind==='hosting'?'Hosting':'Database';$start=$kind==='hosting'?8:22;
        $stage='Descarga y verificacion SHA256: '.$label;
        yz_event('Descargas',$start,'Conectando con GitHub: '.$label.'.');
        yz_event('Descargas',$start+2,$label.': Release '.$packageRelease['tag_name'].'; descargando '.$spec['asset'].'.');
        $bytes=yz_asset($repo,$packageRelease,$spec['asset'],$bearer,$spec['sha256']);
        yz_event('Descargas',$start+9,$label.': SHA256 correcto ('.number_format(strlen($bytes),0,',','.').' bytes).');
        $file=$work.'/'.$kind.'.zip';if(file_put_contents($file,$bytes,LOCK_EX)!==strlen($bytes))yz_fail('No se pudo guardar paquete.');chmod($file,0600);unset($bytes);
        yz_event('Descargas',$start+10,'Extrayendo '.$label.' en el directorio privado.');
        yz_unpack($file,$work.'/'.$kind);unlink($file);yz_event('Descargas',$start+13,$label.' extraído correctamente.');
    }
    unset($bearer,$_POST['github_access']);
    $stage='Validacion de paquetes';yz_event('Preparación',36,'Validando estructura del hosting y manifiesto SQL.');$h=$work.'/hosting';$d=$work.'/database';
    if(!is_file($h.'/public/index.php')||!is_file($h.'/app/servicios/Base.php')||!is_file($h.'/config/database.example.php')||is_file($h.'/config/database.php'))yz_fail('Hosting no coincide con estructura limpia.');
    $manifest=json_decode((string)file_get_contents($d.'/manifest.json'),true,512,JSON_THROW_ON_ERROR);
    if(!is_array($manifest)||($manifest['kind']??'')!=='fresh-install-schema'||($manifest['schemaVersion']??'')!==$catalog['database']['schemaVersion'])yz_fail('Manifiesto SQL incompatible.');
    foreach(['tables','views','triggers'] as $key){$list=$manifest[$key]??null;if(!is_array($list)||!array_is_list($list)||count($list)>5000||count(array_unique($list,SORT_REGULAR))!==count($list))yz_fail('Inventario SQL invalido.');foreach($list as $name)if(!is_string($name)||!preg_match('/^[A-Za-z0-9_]{1,64}$/D',$name))yz_fail('Nombre SQL incompatibile.');}
    foreach(['empresas','sucursales','usuarios'] as $required)if(!in_array($required,$manifest['tables'],true))yz_fail('El esquema no ofrece el contrato de instalacion.');
    if(!is_array($manifest['files']??null)||!array_is_list($manifest['files'])||count($manifest['files'])!==3)yz_fail('Lista SQL incompatible.');
    $expected=['database/esquema.sql','database/disparadores.sql','database/datos_iniciales.sql'];$statements=[];
    foreach($manifest['files'] as $i=>$f){if(($f['path']??'')!==($expected[$i]??null)||!hash_equals($f['sha256'],hash_file('sha256',$d.'/'.$f['path'])))yz_fail('Integridad SQL incorrecta.');$statements[$i]=yz_sql((string)file_get_contents($d.'/'.$f['path']));}
    if(count($statements)!==3||count($statements[1])!==count($manifest['triggers']))yz_fail('Orden de SQL no valido.');
    foreach(yz_items($h) as $n)if($n!=='public'&&file_exists($root.'/'.$n))yz_fail('Colision en destino.');
    foreach(yz_items($h.'/public') as $n)if(in_array(strtolower($n),['setup.php','update.php'],true)||file_exists($pub.'/'.$n)||is_link($pub.'/'.$n))yz_fail('Colision en raiz web.');
    yz_event('Preparación',40,'Paquetes y scripts SQL verificados. Comprobando destino web.');
    $webSource=$h.'/public';
    if($layout['shared']){
        $stage='Preparacion de accesos web cPanel';yz_event('Preparación',42,'Generando accesos web seguros para cPanel.');$webSource=$work.'/web';
        yz_shared_stage($h.'/public',$webSource,$root,$pub,$layout['host']);
    }
    yz_public_permissions($webSource);
    $stage='Conexion MySQL y comprobacion de base vacia';yz_event('Base de datos',45,'Conectando con MySQL y comprobando base vacía.');
    $options=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::MYSQL_ATTR_MULTI_STATEMENTS=>false];
    $p=new PDO('mysql:host='.$host.';charset=utf8mb4',$user,$dbpass,$options);
    if(yz_post('create_db')==='1')$p->exec('CREATE DATABASE IF NOT EXISTS `'.$dbname.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $p->exec('USE `'.$dbname.'`');$dbLock='yz_setup_'.substr(hash('sha256',$dbname),0,40);$q=$p->prepare('SELECT GET_LOCK(?,0)');$q->execute([$dbLock]);if((int)$q->fetchColumn()!==1)yz_fail('Base ocupada por otra instalacion.');
    try{
        foreach(['TABLES'=>'TABLE_SCHEMA','ROUTINES'=>'ROUTINE_SCHEMA','EVENTS'=>'EVENT_SCHEMA','TRIGGERS'=>'TRIGGER_SCHEMA'] as $tab=>$col)if((int)$p->query('SELECT COUNT(*) FROM information_schema.'.$tab.' WHERE '.$col.'=DATABASE()')->fetchColumn()!==0)yz_fail('La base no esta vacia. No se modificara.');
        $total=array_sum(array_map('count',$statements));$executed=0;$labels=['Estructura e índices','Disparadores','Datos iniciales'];
        yz_event('Base de datos',49,'Base vacía confirmada. Aplicando '.$total.' sentencias SQL.');
        foreach($statements as $i=>$list){yz_event('Base de datos',49+(int)floor(28*$executed/max(1,$total)),'Iniciando: '.$labels[$i].'.');foreach($list as $j=>$sql){$stage='SQL '.($i+1).', sentencia '.($j+1);$p->exec($sql);$executed++;if($executed%5===0||$j===count($list)-1)yz_event('Base de datos',49+(int)floor(28*$executed/max(1,$total)),'SQL: '.$executed.' de '.$total.' sentencias ejecutadas.');}}
        $stage='Verificacion de tablas, vistas y disparadores';yz_event('Base de datos',78,'Verificando inventario de objetos MySQL.');yz_verify_schema($p,$manifest);yz_event('Base de datos',81,count($manifest['tables']).' tablas, '.count($manifest['views']).' vistas y '.count($manifest['triggers']).' disparadores verificados.');
        $stage='Creacion de empresa, sucursal y cuenta ROOT';yz_event('Configuración',83,'Creando empresa, sucursal y cuenta ROOT.');$p->beginTransaction();
        try{$eid=yz_uid();$sid=yz_uid();$uid=yz_uid();
            $p->prepare('INSERT INTO empresas(id,rut,nombre) VALUES(?,?,?)')->execute([$eid,$rut,$empresa]);
            $p->prepare('INSERT INTO sucursales(id,empresa_id,codigo,nombre) VALUES(?,?,?,?)')->execute([$sid,$eid,'CENTRAL',$suc]);
            $p->prepare('INSERT INTO usuarios(id,login,password_hash,rol) VALUES(?,?,?,?)')->execute([$uid,$login,password_hash($pass,PASSWORD_DEFAULT),'ROOT']);$p->commit();
        }catch(Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
        $stage='Configuracion privada';yz_event('Configuración',86,'Cuenta y empresa creadas. Escribiendo configuración privada.');$cfg=['host'=>$host,'db'=>$dbname,'user'=>$user,'password'=>$dbpass,'setup_key'=>''];
        $content="<?php\nreturn ".var_export($cfg,true).";\n";if(file_put_contents($h.'/config/database.php',$content,LOCK_EX)!==strlen($content))yz_fail('No se pudo escribir configuracion.');chmod($h.'/config/database.php',0600);
        // Inicializa identidad institucional sin alterar el esquema SQL.
        $identity=['empresa'=>$empresa,'color'=>'#790d1c'];
        $brandHost=$layout['shared']?$layout['host']:strtolower((string)($_SERVER['SERVER_NAME']??''));
        if(preg_match('/^[a-z0-9.-]+(?::[0-9]{1,5})?$/D',$brandHost)&&filter_var('https://'.$brandHost,FILTER_VALIDATE_URL))$identity['url_publica']='https://'.$brandHost;
        $brandJson=json_encode($identity,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        if(file_put_contents($h.'/config/identidad_yz.json',$brandJson,LOCK_EX)!==strlen($brandJson))yz_fail('No se pudo guardar identidad institucional inicial.');
        chmod($h.'/config/identidad_yz.json',0600);
        unset($pass,$dbpass,$cfg,$content,$_POST['db_pass'],$_POST['root_pass'],$_POST['root_repeat'],$_POST['install_key']);
        $stage='Publicacion local del hosting';yz_event('Publicación',89,'Copiando componentes privados y recursos públicos.');
        foreach(yz_items($h) as $n)if(($layout['shared']||$n!=='public')&&!rename($h.'/'.$n,$root.'/'.$n))yz_fail('No se pudo mover componente privado.');
        $names=yz_items($webSource);$copied=0;foreach($names as $n)if($n!=='index.php'){if(!rename($webSource.'/'.$n,$pub.'/'.$n))yz_fail('No se pudo mover recurso web.');$copied++;if($copied%5===0||$copied===count($names)-1)yz_event('Publicación',90+(int)floor(6*$copied/max(1,count($names)-1)),'Publicación web: '.$copied.' de '.(count($names)-1).' componentes.');}
        if(!rename($webSource.'/index.php',$pub.'/index.php'))yz_fail('No se pudo activar dashboard.');
        $stage='Cierre del instalador';yz_event('Finalización',97,'Dashboard '.$catalog['tag'].' publicado. Cerrando instalación.');
        if(file_put_contents($root.'/.setup-installed',$catalog['tag']."\n".gmdate('c')."\n".$catalog['database']['tag']."\n",LOCK_EX)===false)yz_fail('No se pudo registrar finalizacion.');chmod($root.'/.setup-installed',0600);
        if(!unlink($root.'/.setup-key'))yz_fail('Retire manualmente la autorizacion privada.');
        yz_remove($work);if(!unlink($root.'/.setup-in-progress'))yz_fail('No se pudo retirar bloqueo de instalación.');
    }finally{$q=$p->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$dbLock]);}
}
if(PHP_SAPI==='cli')return;
ini_set('display_errors','0');ini_set('log_errors','1');umask(0077);
$nonce=base64_encode(random_bytes(24));
header('Cache-Control: no-store, private');header('X-Content-Type-Options: nosniff');header('Referrer-Policy: no-referrer');header('X-Frame-Options: DENY');header("Content-Security-Policy: default-src 'none'; style-src 'nonce-$nonce'; script-src 'nonce-$nonce'; connect-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
if(empty($_SERVER['HTTPS'])||strtolower((string)$_SERVER['HTTPS'])==='off'){http_response_code(403);exit('HTTPS obligatorio.');}
$pub=realpath(__DIR__);$root='';$message='';$stage='Requisitos';$done=false;$ready=false;
ini_set('session.use_strict_mode','1');session_name('YZSETUP');session_set_cookie_params(['secure'=>true,'httponly'=>true,'samesite'=>'Strict']);session_start();$_SESSION['csrf']=$_SESSION['csrf']??bin2hex(random_bytes(32));
function yz_response(array $data,int $code=200): never {http_response_code($code);header('Content-Type: application/json; charset=utf-8');echo json_encode($data,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);exit;}
if(isset($_GET['status'])){
    $run=$_GET['status'];$allowed=is_string($run)&&preg_match('/^[a-f0-9]{32}$/D',$run)&&($_SESSION['yz_runs'][$run]??0)>time();session_write_close();
    if(!$allowed)yz_response(['events'=>[]],404);
    try{$layout=yz_layout($pub);yz_response(['events'=>yz_events($layout['root'],$run)]);}catch(Throwable $e){yz_response(['events'=>[]],409);}
}
$async=$_SERVER['REQUEST_METHOD']==='POST'&&($_SERVER['HTTP_X_YZ_SETUP']??'')==='progress';
$checks=['PHP 8.1 o superior'=>version_compare(PHP_VERSION,'8.1.0','>='),'PDO MySQL'=>extension_loaded('pdo_mysql'),'cURL'=>extension_loaded('curl'),'ZIP'=>class_exists('ZipArchive'),'OpenSSL'=>extension_loaded('openssl')];
try{
    $layout=yz_layout($pub);$root=$layout['root'];if(is_file($root.'/.setup-installed')){if(is_file($pub.'/update.php')){header('Location: update.php',true,303);exit;}http_response_code(410);exit('Ya existe una instalacion. Abra update.php para consultar la ultima Release. No se reinstalara.');}yz_rootcheck($root,$pub);if(in_array(false,$checks,true))yz_fail('Faltan requisitos PHP.');$ready=true;
    if($_SERVER['REQUEST_METHOD']==='POST'){
        if(!hash_equals($_SESSION['csrf'],yz_post('csrf')))yz_fail('Sesión de instalación vencida.');
        $run=yz_post('run');if(!preg_match('/^[a-f0-9]{32}$/D',$run))yz_fail('Identificador de instalación inválido.');
        $runs=array_filter($_SESSION['yz_runs']??[],fn($expiry)=>$expiry>time());if(isset($runs[$run]))yz_fail('Esta solicitud ya fue enviada.');
        $runs[$run]=time()+3600;$_SESSION['yz_runs']=array_slice($runs,-8,null,true);$GLOBALS['yz_run']=$run;
        session_write_close(); // El visor puede consultar el estado sin esperar al bloqueo de sesión.
        ignore_user_abort(true);set_time_limit(240);yz_install($root,$pub,$stage);
        $done=true;$message='Instalación inicial completada. Puede conservar setup.php: una instalación completada redirigirá a update.php. Revoque el acceso temporal a GitHub. Pruebe el dashboard antes de usarlo.';
        yz_event('Finalización',100,'Instalación inicial completada.','success');
        if($async)yz_response(['ok'=>true,'message'=>$message,'events'=>yz_events($root,$run)]);
    }
}catch(Throwable $e){
    $ready=false;$message=$e instanceof YzSetupError?$e->getMessage():'Fallo durante '.$stage.'. Consulte el registro privado del servidor.';
    if(($GLOBALS['yz_progress_root']??'')===$root&&$root!==''){
        yz_event($stage,(int)($GLOBALS['yz_last_percent']??0),$message,'error');
        @file_put_contents($root.'/.setup-status',gmdate('c').' | '.$stage.' | '.get_class($e)."\n",FILE_APPEND|LOCK_EX);
    }
    if($async)yz_response(['ok'=>false,'message'=>$message,'events'=>isset($run)&&$root!==''?yz_events($root,$run):[]],400);
    http_response_code(400);
}
$formRun=bin2hex(random_bytes(16));$csrf=$_SESSION['csrf']??'';if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
?><!doctype html>
<html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Huellero YZ · Asistente de instalación</title>
<style nonce="<?=yz_h($nonce)?>">
:root{color-scheme:light;--ink:#222d3e;--muted:#657284;--wine:#781b32;--wine2:#a83c52;--line:#e2e6ec;--paper:#fff;--green:#167453;--bg:#eef1f5}*{box-sizing:border-box}body{margin:0;font:15px/1.55 system-ui,-apple-system,"Segoe UI",sans-serif;color:var(--ink);background:radial-gradient(ellipse at 90% 0%,#e7dce2 0,transparent 38%),var(--bg);min-height:100vh}button,input{font:inherit}button,a{touch-action:manipulation}a{color:var(--wine)}.shell{max-width:1180px;margin:32px auto;padding:0 22px}.top{display:flex;align-items:center;justify-content:space-between;margin-bottom:22px;gap:12px}.brand{display:flex;align-items:center;gap:13px;font-weight:760;font-size:21px;letter-spacing:-.5px}.mark{width:46px;height:46px;border-radius:13px;background:var(--wine);display:grid;place-items:center;color:white;font-size:18px;font-weight:800;letter-spacing:-1px;box-shadow:0 5px 15px #781b3229}.top small,.muted{color:var(--muted)}.version{font-size:12px;color:#7b4252;border:1px solid #d9bdc6;background:#f9f3f5;border-radius:99px;padding:6px 12px;white-space:nowrap}.frame{display:grid;grid-template-columns:278px minmax(0,1fr);background:white;border:1px solid #dce1e7;box-shadow:0 18px 65px #26334812;border-radius:20px;overflow:hidden;min-height:650px}.rail{background:linear-gradient(150deg,#251d2c,#412032 65%,#63243a);padding:30px 23px;color:white;display:flex;flex-direction:column}.rail .eyebrow{color:#efbdc9;font-size:10px;letter-spacing:2px;font-weight:750}.rail h2{font-size:26px;line-height:1.2;letter-spacing:-.6px;margin:12px 0}.rail p{color:#e1cbd2;font-size:13px;margin:0 0 28px}.steps{display:grid;gap:6px}.step{display:flex;align-items:center;gap:12px;border:1px solid transparent;padding:11px 9px;border-radius:10px;color:#e0cdd4;font-size:13px}.step b{display:grid;place-items:center;width:30px;height:30px;border:1px solid #ffffff42;border-radius:50%;flex:none;font-size:12px}.step.active{background:#ffffff16;color:#fff;border-color:#ffffff25}.step.active b{background:#fff;color:#781b32;border-color:white}.step.complete b{background:#2a7f64;border-color:#2a7f64;color:white}.railfoot{margin-top:auto;padding-top:28px;font-size:11px;color:#d8b9c5}.content{min-width:0;padding:42px 44px;display:flex;flex-direction:column}.overline{color:var(--wine);text-transform:uppercase;font-size:11px;letter-spacing:1.6px;font-weight:800}.pane h1,.progress-view h1{font-size:clamp(25px,3vw,34px);line-height:1.15;letter-spacing:-1px;margin:10px 0 12px}.intro{color:var(--muted);margin:0 0 24px;max-width:66ch}.pane{margin-bottom:28px}.js .pane{display:none}.js .pane.active{display:block;animation:enter .32s ease both}@keyframes enter{from{opacity:0;transform:translateY(9px)}to{opacity:1;transform:none}}.checks{border:1px solid var(--line);border-radius:12px;overflow:hidden;margin:20px 0}.check{display:flex;justify-content:space-between;align-items:center;padding:12px 16px;gap:12px;border-bottom:1px solid var(--line)}.check:last-child{border-bottom:0}.ok{color:var(--green);font-weight:700}.bad{color:#a72b3d;font-weight:700}.grid{display:grid;grid-template-columns:1fr 1fr;gap:16px}.field{margin:0 0 16px}label{display:block;font-size:13px;font-weight:650;margin:0 0 7px}input:not([type=checkbox]){width:100%;min-height:46px;border:1px solid #cdd4de;border-radius:9px;padding:10px 12px;color:var(--ink);background:#fff;outline:none}input:focus{border-color:var(--wine2);box-shadow:0 0 0 3px #a83c5218}.choice{display:flex;align-items:flex-start;gap:9px;font-weight:500;margin:12px 0}.choice input{accent-color:var(--wine);margin-top:5px}.notice{padding:14px 16px;border-radius:10px;background:#f4f6f9;color:#4a586c;font-size:13px;border:1px solid #e3e8ee;margin:18px 0}.notice.warn{background:#fff8ee;border-color:#f0d6aa;color:#80511b}.notice.error{background:#fff0f2;border-color:#f0c5ce;color:#8a2238}.nav{display:flex;align-items:center;justify-content:space-between;border-top:1px solid var(--line);padding-top:20px;gap:12px;margin-top:auto}.btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;border:0;border-radius:9px;padding:12px 20px;background:var(--wine);color:#fff;font-weight:650;text-decoration:none;cursor:pointer;transition:background .2s,transform .2s;min-height:46px}.btn:hover{background:#982a45;transform:translateY(-1px)}.btn.secondary{background:#f0f2f5;color:#3a4658}.btn.secondary:hover{background:#e5e8ed}.btn:disabled{opacity:.4;cursor:default;transform:none}.js-only{display:none}.js .js-only{display:flex}.js .review{display:grid}.js .fallback{display:none}.form{display:flex;flex-direction:column;flex:1}.review{border:1px solid var(--line);border-radius:12px;padding:16px;margin:18px 0;display:grid;gap:9px}.review div{display:flex;justify-content:space-between;gap:12px;overflow-wrap:anywhere}.review span{color:var(--muted)}.review strong{text-align:right}.progress-view[hidden],.form[hidden],.pane[hidden],.btn[hidden]{display:none!important}.progress-view{animation:enter .35s ease both}.progress-top{display:flex;align-items:center;justify-content:space-between;gap:10px;margin-top:30px}.percent{font-size:30px;font-weight:750;font-variant-numeric:tabular-nums;color:var(--wine)}progress{display:block;width:100%;height:12px;border:0;border-radius:999px;background:#e9edf2;overflow:hidden;accent-color:var(--wine)}progress::-webkit-progress-bar{background:#e9edf2;border-radius:999px}progress::-webkit-progress-value{background:linear-gradient(90deg,#781b32,#be5a70);border-radius:999px;transition:width .4s ease}progress::-moz-progress-bar{background:#982a45;border-radius:999px}.op{display:flex;align-items:center;gap:9px;margin:15px 0 22px;color:#526071;font-size:14px}.spinner{width:16px;height:16px;border:2px solid #e5c9d1;border-top-color:var(--wine);border-radius:50%;animation:spin .9s linear infinite;flex:none}@keyframes spin{to{transform:rotate(360deg)}}.terminal{border-radius:12px;overflow:hidden;background:#192130;color:#dce4ed;border:1px solid #2d3848}.terminal-head{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:12px 15px;border-bottom:1px solid #354050;font-size:12px;color:#bdc8d7}.terminal-head button{border:0;background:transparent;color:#c4d4e5;cursor:pointer;font-size:12px}.terminal-body{height:270px;overflow:auto;padding:13px 15px;overscroll-behavior:contain;font:12px/1.7 ui-monospace,SFMono-Regular,Consolas,monospace;white-space:pre-wrap;overflow-wrap:anywhere}.logline{display:grid;grid-template-columns:68px 1fr;gap:10px;padding:3px 0}.logtime{color:#8d9caf}.logline.error{color:#ffadb9}.logline.success{color:#a2e8b8}.footer{display:flex;justify-content:space-between;gap:10px;color:#778293;font-size:12px;margin:18px 3px}.result{margin-top:20px}.result:empty{display:none}.actions{display:flex;gap:10px;flex-wrap:wrap;margin-top:22px}.noscript{margin:10px 0;color:#80511b}.sr{position:absolute;clip:rect(0,0,0,0);width:1px;height:1px;overflow:hidden}.stepcount{font-size:12px;color:var(--muted)}@media(max-width:780px){.shell{margin:14px auto;padding:0 12px}.frame{grid-template-columns:1fr}.rail{padding:20px}.rail h2,.rail p,.railfoot{display:none}.steps{display:flex;gap:4px;justify-content:space-between;margin-top:10px}.step{padding:5px}.step span{display:none}.content{padding:26px 20px;min-height:480px}.grid{grid-template-columns:1fr;gap:0}.top small{display:none}.footer{flex-wrap:wrap}.terminal-body{height:220px}.version{font-size:10px}.brand{font-size:18px}}@media(prefers-reduced-motion:reduce){*,*::before,*::after{animation:none!important;transition:none!important;scroll-behavior:auto!important}}
</style></head><body>
<div class="shell"><div class="top"><div class="brand"><span class="mark" aria-hidden="true">YZ</span><div>Huellero YZ <small> / Setup</small></div></div><span class="version">1.0.0 · UNIVERSAL</span></div>
<div class="frame"><aside class="rail"><span class="eyebrow">ASISTENTE DE INSTALACIÓN</span><h2>Tu nuevo<br>entorno YZ.</h2><p>Prepara el sistema en seis etapas. Los paquetes se verifican antes de instalarse.</p><div class="steps" aria-label="Etapas del asistente">
<?php foreach(['Requisitos','Descarga autorizada','Base de datos','Empresa y sucursal','Cuenta ROOT','Confirmación'] as $i=>$name):?><div class="step<?=$i===0?' active':''?>" data-step="<?=$i?>"><b><?=str_pad((string)($i+1),2,'0',STR_PAD_LEFT)?></b><span><?=yz_h($name)?></span></div><?php endforeach;?><div class="step" data-step="6"><b>07</b><span>Instalación</span></div></div><div class="railfoot">DISTRIBUCIÓN CONTROLADA<br><?=yz_h(YZ_TAG)?> · Database 2026.12.14<br>Instalación nueva de pruebas</div></aside>
<main class="content" id="main">
<?php if($message!==''):?><div class="notice <?=$done?'':'error'?>" role="alert"><?=yz_h($message)?></div><?php endif;?>
<?php if($done):?><div class="pane"><div class="overline">Finalización</div><h1>Instalación completada</h1><p>Se verificó el inventario SQL de la Release. Pruebe el acceso ROOT y los módulos antes de utilizar datos reales.</p><a class="btn" href="index.php">Abrir dashboard</a></div><?php else:?>
<form method="post" class="form" id="wizard" autocomplete="off"><input type="hidden" name="csrf" value="<?=yz_h($csrf)?>"><input type="hidden" name="run" value="<?=yz_h($formRun)?>">
<section class="pane active" data-pane="0"><div class="overline">01 / 06 · Preparación</div><h1>Comprobemos tu servidor</h1><p class="intro">Antes de comenzar, verificamos que el entorno reúna los requisitos técnicos necesarios.</p><div class="checks"><?php foreach($checks as $n=>$ok):?><div class="check"><span><?=yz_h($n)?></span><span class="<?=$ok?'ok':'bad'?>"><?=$ok?'✓ Disponible':'× No disponible'?></span></div><?php endforeach;?></div><div class="notice">DocumentRoot en public/ exclusivo. En cPanel restringido, los componentes privados permanecen fuera de public_html. No instalar sobre producción.</div><?php if(!$ready):?><div class="notice warn">La instalación está bloqueada. Revise el mensaje superior. No retire marcas ni reutilice una base parcial sin verificar el entorno.</div><?php endif;?></section>
<?php if($ready):?>
<section class="pane" data-pane="1"><div class="overline">02 / 06 · Autorización</div><h1>Conecta tus repositorios</h1><p class="intro">Consultaremos la última Release estable de Hosting y la versión compatible de Database indicada en su catálogo. Cada descarga se verifica por SHA256.</p><div class="field"><label for="install_key">Clave local de instalación</label><input id="install_key" name="install_key" type="password" required autocomplete="off"></div><div class="field"><label for="github_access">Token temporal GitHub (Contents: read)</label><input id="github_access" name="github_access" type="password" required autocomplete="off"></div><div class="notice">El token no se conserva en archivos, sesiones ni configuración. Revóquelo al finalizar. Utilice HTTPS con certificado válido.</div></section>
<section class="pane" data-pane="2"><div class="overline">03 / 06 · Almacenamiento</div><h1>Configura la base de datos</h1><p class="intro">Selecciona una base vacía con un usuario exclusivo para esta instalación.</p><div class="grid"><div class="field"><label for="db_host">Servidor</label><input id="db_host" name="db_host" value="localhost" required></div><div class="field"><label for="db_name">Base de datos vacía</label><input id="db_name" name="db_name" required pattern="[A-Za-z0-9_]{1,64}"></div><div class="field"><label for="db_user">Usuario MySQL</label><input id="db_user" name="db_user" required></div><div class="field"><label for="db_pass">Contraseña MySQL</label><input id="db_pass" name="db_pass" type="password" required autocomplete="off"></div></div><label class="choice"><input type="checkbox" name="create_db" value="1">Crear base si no existe (requiere privilegio CREATE DATABASE)</label><div class="notice">En cPanel crea la base previamente. No se borran bases ni tablas existentes.</div></section>
<section class="pane" data-pane="3"><div class="overline">04 / 06 · Organización</div><h1>Identifica tu empresa</h1><p class="intro">Define los registros institucionales iniciales de Huellero YZ.</p><div class="grid"><div class="field"><label for="empresa">Razón social</label><input id="empresa" name="empresa" maxlength="255" required></div><div class="field"><label for="rut">RUT</label><input id="rut" name="rut" maxlength="20" required></div></div><div class="field"><label for="sucursal">Sucursal inicial</label><input id="sucursal" name="sucursal" maxlength="255" required></div><div class="notice">La razón social será también el nombre institucional inicial. Podrás configurar el color y la URL desde ROOT después de instalar.</div></section>
<section class="pane" data-pane="4"><div class="overline">05 / 06 · Administración</div><h1>Crea tu cuenta ROOT</h1><p class="intro">La cuenta inicial tendrá acceso completo a la administración del sistema.</p><div class="field"><label for="root_login">Usuario</label><input id="root_login" name="root_login" required pattern="[A-Za-z0-9_.@\-]{1,100}"></div><div class="grid"><div class="field"><label for="root_pass">Contraseña (12 a 72 bytes)</label><input id="root_pass" name="root_pass" type="password" required minlength="12" autocomplete="new-password"></div><div class="field"><label for="root_repeat">Repetir contraseña</label><input id="root_repeat" name="root_repeat" type="password" required minlength="12" autocomplete="new-password"></div></div><div class="notice">Utilice una contraseña distinta de la cuenta de producción.</div></section>
<section class="pane" data-pane="5"><div class="overline">06 / 06 · Confirmación</div><h1>Todo listo para instalar</h1><p class="intro">Revisa los datos antes de iniciar. No se muestran las credenciales.</p><div class="review js-only" id="review"></div><div class="notice warn">Se escribirán archivos y se crearán objetos SQL en una base vacía. MySQL DDL no se revierte automáticamente si falla el proceso. No cierre esta página durante la instalación.</div><div class="field"><label for="confirm">Escriba INSTALAR para confirmar</label><input id="confirm" name="confirm" required pattern="INSTALAR"></div><button class="btn fallback" type="submit">Instalar entorno de prueba</button></section>
<div class="nav js-only"><button type="button" class="btn secondary" id="back">← Atrás</button><span class="stepcount" id="stepcount">Paso 1 de 6</span><button class="btn" type="button" id="next">Continuar →</button><button class="btn" type="submit" id="install" hidden>Instalar ahora →</button></div>
<noscript><p class="noscript">JavaScript está desactivado. Puede instalar con el formulario completo, pero no verá el progreso en vivo.</p></noscript>
<?php endif;?></form>
<?php if($ready):?><section class="progress-view" id="progressView" hidden><div class="overline">07 · Instalación en curso</div><h1 id="progressTitle">Instalando Huellero YZ</h1><p class="intro" id="progressIntro">Las operaciones del servidor aparecerán en el visor. El porcentaje representa etapas completadas, no tiempo restante.</p><div class="progress-top"><strong id="phase">Preparando solicitud</strong><span class="percent" id="percent">0%</span></div><progress id="bar" max="100" value="0" aria-label="Progreso de instalación"></progress><div class="op"><span class="spinner" id="spinner" aria-hidden="true"></span><span id="operation" role="status">Enviando la solicitud al servidor…</span></div><div class="terminal"><div class="terminal-head"><span>REGISTRO DE OPERACIONES · UTC</span><button type="button" id="copyLog">Copiar registro</button></div><div class="terminal-body" id="log" role="log" aria-label="Registro de operaciones" tabindex="0"></div></div><div class="result" id="result" role="alert"></div><div class="actions"><a class="btn" id="dashboard" href="index.php" hidden>Abrir dashboard →</a><a class="btn secondary" id="reload" href="setup.php" hidden>Revisar estado del instalador</a></div></section><?php endif;?>
<?php endif;?></main></div><div class="footer"><span>Huellero YZ · Instalación universal</span><span>PHP · MySQL · GitHub Releases</span></div></div>
<?php if($ready&&!$done):?><script nonce="<?=yz_h($nonce)?>">
(()=>{'use strict';const $=id=>document.getElementById(id),form=$('wizard'),panes=[...document.querySelectorAll('[data-pane]')],steps=[...document.querySelectorAll('[data-step]')];document.documentElement.classList.add('js');let page=0,busy=false,finished=false,seen=0,percent=0,run=form.elements.run.value,pollTimer=null;
function rail(n){steps.forEach((el,i)=>{el.classList.toggle('active',i===n);el.classList.toggle('complete',i<n);if(i===n)el.setAttribute('aria-current','step');else el.removeAttribute('aria-current');el.querySelector('b').textContent=i<n?'✓':String(i+1).padStart(2,'0')})}
function go(n){page=n;panes.forEach((el,i)=>{el.classList.toggle('active',i===n)});rail(n);$('back').disabled=n===0;$('next').hidden=n===5;$('install').hidden=n!==5;$('stepcount').textContent=`Paso ${n+1} de 6`;if(n===5){let box=$('review');box.replaceChildren();[['Servidor','db_host'],['Base de datos','db_name'],['Empresa','empresa'],['Sucursal','sucursal'],['Usuario ROOT','root_login']].forEach(([label,id])=>{let row=document.createElement('div'),a=document.createElement('span'),b=document.createElement('strong');a.textContent=label;b.textContent=$(id).value;row.append(a,b);box.append(row)})}}
function valid(n){if(n===4){const a=$('root_pass'),b=$('root_repeat');b.setCustomValidity(a.value===b.value?'':'Las contraseñas no coinciden.')}for(const el of panes[n].querySelectorAll('input'))if(!el.checkValidity()){go(n);el.reportValidity();return false}return true}
$('root_repeat').addEventListener('input',()=>$('root_repeat').setCustomValidity(''));$('root_pass').addEventListener('input',()=>$('root_repeat').setCustomValidity(''));$('next').onclick=()=>{if(valid(page)&&page<5)go(page+1)};$('back').onclick=()=>{if(page>0)go(page-1)};go(0);
function addLog(time,msg,state='running'){const log=$('log'),near=log.scrollHeight-log.scrollTop-log.clientHeight<55,row=document.createElement('div'),a=document.createElement('span'),b=document.createElement('span');row.className='logline '+(state==='error'?'error':state==='success'?'success':'');a.className='logtime';a.textContent=time;b.textContent=msg;row.append(a,b);log.append(row);if(near)log.scrollTop=log.scrollHeight}
function stop(ok,msg){if(finished)return;finished=true;busy=false;clearTimeout(pollTimer);$('spinner').hidden=true;$('progressTitle').textContent=ok?'Instalación completada':'Instalación detenida';$('progressIntro').textContent=ok?'El servidor confirmó la finalización del proceso.':'Revise el último evento. No reintente sobre una instalación parcial.';$('operation').textContent=ok?'Proceso finalizado correctamente.':'El servidor informó un error.';$('result').className='result notice '+(ok?'':'error');$('result').textContent=msg;if(ok){$('bar').value=100;$('percent').textContent='100%';$('dashboard').hidden=false;steps[6].classList.add('complete');steps[6].querySelector('b').textContent='✓'}else $('reload').hidden=false}
function apply(events){if(!Array.isArray(events))return;for(let i=seen;i<events.length;i++){let e=events[i];if(!e||typeof e.message!=='string')continue;addLog(e.time||'--:--:--',e.message,e.state);percent=Math.max(percent,Math.min(100,Number(e.percent)||0));$('bar').value=percent;$('percent').textContent=percent+'%';$('phase').textContent=e.stage;$('operation').textContent=e.message;if(e.state==='success')stop(true,'Retire setup.php, revoque el token temporal y compruebe el acceso ROOT.');if(e.state==='error')stop(false,e.message)}seen=Math.max(seen,events.length)}
async function poll(){if(finished)return;try{const r=await fetch('setup.php?status='+encodeURIComponent(run),{cache:'no-store',credentials:'same-origin'});if(r.ok){const j=await r.json();apply(j.events)}}catch(e){/* El POST puede seguir activo: no se simula progreso ni se reintenta la instalación. */}finally{if(!finished)pollTimer=setTimeout(poll,850)}}
$('copyLog').onclick=async()=>{try{await navigator.clipboard.writeText($('log').innerText);$('copyLog').textContent='Copiado'}catch(e){$('copyLog').textContent='Seleccione el registro para copiar'}};
form.addEventListener('submit',async e=>{e.preventDefault();if(busy||finished)return;if(page!==5){if(valid(page))go(page+1);return}for(let i=0;i<panes.length;i++)if(!valid(i))return;const data=new FormData(form);for(const el of form.querySelectorAll('input[type=password]'))el.value='';busy=true;form.hidden=true;$('progressView').hidden=false;rail(6);addLog('--:--:--','Solicitud enviada. Esperando confirmación del servidor.');pollTimer=setTimeout(poll,400);try{const r=await fetch('setup.php',{method:'POST',body:data,credentials:'same-origin',cache:'no-store',headers:{'X-YZ-Setup':'progress'}});const j=await r.json();apply(j.events);if(!finished){if(!j.ok)addLog('--:--:--',j.message||'Solicitud rechazada.','error');stop(j.ok===true,j.message||'Respuesta del servidor no válida.')}}catch(err){if(!finished){$('operation').textContent='Se perdió la respuesta; consultando el estado privado…';addLog('--:--:--','Conexión interrumpida. El servidor podría seguir trabajando. No vuelva a instalar.');$('reload').hidden=false;}}finally{for(const el of form.querySelectorAll('input[type=password]'))el.value='';for(const key of ['install_key','github_access','db_pass','root_pass','root_repeat'])data.delete(key)}});
window.addEventListener('beforeunload',e=>{if(busy&&!finished){e.preventDefault();e.returnValue=''}});
})();
</script><?php endif;?></body></html>

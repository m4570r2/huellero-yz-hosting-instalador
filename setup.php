<?php
declare(strict_types=1);
// Huellero YZ Setup 0.1.1 — instalacion NUEVA de prueba, nunca actualizacion.
// Par de Releases fijado a los paquetes revisados el 14-12-2026.
const YZ_TAG = 'v2026.12.14';
const YZ_PACKAGES = [
    'hosting' => ['repo'=>'m4570r2/huellero-yz-hosting','asset'=>'Huellero_YZ_Hosting.zip','sha'=>'7c18d05b148559c8467956416f22644ef6fa814dae766e4a20951caf550620f0'],
    'database' => ['repo'=>'m4570r2/huellero-yz-database','asset'=>'Huellero_YZ_Database.zip','sha'=>'be9a5d84841be0437727f530648e170e1cf5f573da00d46ec7afca9b50af02f3'],
];
final class YzSetupError extends RuntimeException {}
function yz_fail(string $m): never { throw new YzSetupError($m); }
function yz_h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8'); }
function yz_post(string $name): string { $v=$_POST[$name]??''; if(!is_string($v)) yz_fail('Campo no valido.'); return $v; }
function yz_items(string $dir): array { $a=scandir($dir); if($a===false) yz_fail('No se pudo leer directorio.'); return array_values(array_diff($a,['.','..'])); }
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
    foreach(yz_items($parent) as $n)if($n!=='public'&&!($n==='.well-known'&&is_dir($parent.'/'.$n)&&!is_link($parent.'/'.$n)))yz_fail('Retire archivos anteriores del padre de public (incluida cualquier clave antigua). No coloque secretos dentro de public_html.');
    return ['root'=>$root,'shared'=>true,'host'=>$host];
}
function yz_rootcheck(string $root,string $pub): void {
    $layout=yz_layout($pub);if($layout['root']!==$root)yz_fail('Ruta privada inconsistente.');
    $allowed=$layout['shared']?['.setup-key']:['public','.setup-key'];
    foreach(yz_items($root) as $n)if(!in_array($n,$allowed,true))yz_fail('El directorio privado no esta vacio o hay una instalacion anterior.');
    foreach(yz_items($pub) as $n)if($n!=='setup.php'&&!($n==='.well-known'&&is_dir($pub.'/'.$n)&&!is_link($pub.'/'.$n)))yz_fail('La raiz web debe estar vacia salvo setup.php y .well-known.');
    $keyfile=$root.'/.setup-key';
    if(is_link($keyfile)||!is_file($keyfile))yz_fail('Falta el archivo privado .setup-key fuera de public_html (modo cPanel) o de public (modo independiente).');
    if($layout['shared']&&(fileperms($keyfile)&0077)!==0)yz_fail('La clave privada debe tener permisos 0600.');
    if(!is_writable($root)||!is_writable($pub))yz_fail('Directorios sin permisos de escritura.');
}
function yz_bridge(string $root,string $pub,string $host,string $rel): string {
    // Conserva __DIR__, includes relativos y arbol original de la aplicacion.
    $target=$root.'/public/'.$rel;$marker=$root.'/.setup-installed';
    return "<?php\n// Huellero YZ Setup 0.1.1: acceso web al codigo privado.\n"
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
        if(is_link($from))yz_fail('Enlace no admitido en public.');
        if(is_dir($from)){yz_shared_stage($from,$to,$root,$pub,$host,$rel.'/');continue;}
        if(!is_file($from))yz_fail('Recurso web no valido.');
        if(str_ends_with(strtolower($n),'.php')){
            $code=yz_bridge($root,$pub,$host,$rel);
            if(file_put_contents($to,$code,LOCK_EX)!==strlen($code))yz_fail('No se pudo preparar acceso PHP.');
        }else{
            // Solo formatos publicos presentes en la Release fijada; nunca configuraciones ni SQL.
            if($n!=='.htaccess'&&!in_array(strtolower(pathinfo($n,PATHINFO_EXTENSION)),['css','js','ico','ps1','py'],true))yz_fail('Formato web no revisado en esta distribucion.');
            if(!copy($from,$to))yz_fail('No se pudo preparar recurso web.');
        }
    }
}
function yz_request(string $url,string $accept,string $bearer=''): array {
    $u=parse_url($url); $host=strtolower($u['host']??'');
    if(($u['scheme']??'')!=='https'||isset($u['user'])||isset($u['pass'])||isset($u['port'])||!in_array($host,['api.github.com','release-assets.githubusercontent.com','objects.githubusercontent.com','github-releases.githubusercontent.com'],true)) yz_fail('Destino de descarga no permitido.');
    if($bearer!=='' && $host!=='api.github.com') yz_fail('No se permite enviar credenciales fuera de la API.');
    $headers=['Accept: '.$accept,'User-Agent: HuelleroYZ-Setup/0.1.1','X-GitHub-Api-Version: 2022-11-28'];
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
function yz_fetch(array $spec,string $bearer): string {
    $base='https://api.github.com/repos/'.$spec['repo'];
    $repo=yz_json($base,$bearer); if(($repo['private']??false)!==true)yz_fail('El repositorio esperado no es privado.');
    $release=yz_json($base.'/releases/tags/'.rawurlencode(YZ_TAG),$bearer);
    if(($release['tag_name']??'')!==YZ_TAG||($release['draft']??true)!==false)yz_fail('Release no publicada o incompatible.');
    $matches=array_values(array_filter($release['assets']??[],fn($a)=>($a['name']??'')===$spec['asset']));
    if(count($matches)!==1||!is_int($matches[0]['id']??null)||($matches[0]['size']??0)>32*1024*1024)yz_fail('Falta el archivo de Release exacto o excede el limite.');
    [$status,$body,$location]=yz_request($base.'/releases/assets/'.$matches[0]['id'],'application/octet-stream',$bearer);
    for($i=0;$i<3&&in_array($status,[301,302,303,307,308],true);$i++) {
        // El token nunca se reenvia al CDN; el enlace temporal ya esta autorizado.
        $host=strtolower(parse_url($location,PHP_URL_HOST)??'');
        if($host==='api.github.com')yz_fail('Redireccion inesperada de la API.');
        [$status,$body,$location]=yz_request($location,'application/octet-stream');
    }
    if($status!==200||!hash_equals($spec['sha'],hash('sha256',$body)))yz_fail('El archivo descargado no coincide con el SHA256 fijado para esta version.');
    return $body;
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
function yz_install(string $root,string $pub,string &$stage): void {
    yz_rootcheck($root,$pub);$layout=yz_layout($pub);
    $key=trim((string)file_get_contents($root.'/.setup-key'));
    if(!preg_match('/^[a-f0-9]{64}$/i',$key)||!hash_equals($key,yz_post('install_key')))yz_fail('Autorizacion de instalacion invalida.');
    $bearer=yz_post('github_access');if(!preg_match('/^[A-Za-z0-9_]{20,512}$/',$bearer))yz_fail('Credencial GitHub no valida.');
    $host=trim(yz_post('db_host'));$dbname=trim(yz_post('db_name'));$user=trim(yz_post('db_user'));$dbpass=yz_post('db_pass');
    if(!preg_match('/^[A-Za-z0-9.\-]{1,253}$/',$host)||!preg_match('/^[A-Za-z0-9_]{1,64}$/',$dbname)||$user===''||strlen($user)>128||$dbpass==='')yz_fail('Datos MySQL invalidos.');
    $login=trim(yz_post('root_login'));$pass=yz_post('root_pass');$empresa=trim(yz_post('empresa'));$rut=trim(yz_post('rut'));$suc=trim(yz_post('sucursal'));
    if(!preg_match('/^[A-Za-z0-9_.@-]{1,100}$/',$login)||strlen($pass)<12||strlen($pass)>72||!hash_equals($pass,yz_post('root_repeat'))||$empresa===''||strlen($empresa)>255||$rut===''||strlen($rut)>20||$suc===''||strlen($suc)>255||yz_post('confirm')!=='INSTALAR')yz_fail('Revise datos de empresa, ROOT y confirmacion.');
    // Marca persistente: evita una segunda ejecucion y protege de instalaciones parciales.
    $lock=fopen($root.'/.setup-in-progress','x');if($lock===false)yz_fail('Ya hay una instalacion en curso.');fwrite($lock,gmdate('c'));fclose($lock);chmod($root.'/.setup-in-progress',0600);
    $work=$root.'/.setup-work';if(!mkdir($work,0700))yz_fail('No se pudo crear staging.');
    $stage='Descarga y verificacion SHA256';
    foreach(YZ_PACKAGES as $kind=>$spec){$bytes=yz_fetch($spec,$bearer);$file=$work.'/'.$kind.'.zip';if(file_put_contents($file,$bytes,LOCK_EX)!==strlen($bytes))yz_fail('No se pudo guardar paquete.');chmod($file,0600);unset($bytes);yz_unpack($file,$work.'/'.$kind);unlink($file);}
    unset($bearer,$_POST['github_access']);
    $stage='Validacion de paquetes';$h=$work.'/hosting';$d=$work.'/database';
    if(!is_file($h.'/public/index.php')||!is_file($h.'/app/servicios/Base.php')||!is_file($h.'/config/database.example.php')||is_file($h.'/config/database.php'))yz_fail('Hosting no coincide con estructura limpia.');
    $manifest=json_decode((string)file_get_contents($d.'/manifest.json'),true,512,JSON_THROW_ON_ERROR);
    if(($manifest['schemaVersion']??'')!=='2026.12.14'||count($manifest['tables']??[])!==95||count($manifest['views']??[])!==2||count($manifest['triggers']??[])!==3)yz_fail('Manifiesto SQL incompatible.');
    $expected=['database/esquema.sql','database/disparadores.sql','database/datos_iniciales.sql'];$statements=[];
    foreach($manifest['files'] as $i=>$f){if(($f['path']??'')!==($expected[$i]??null)||!hash_equals($f['sha256'],hash_file('sha256',$d.'/'.$f['path'])))yz_fail('Integridad SQL incorrecta.');$statements[$i]=yz_sql((string)file_get_contents($d.'/'.$f['path']));}
    if(count($statements)!==3||count($statements[1])!==3)yz_fail('Orden de SQL no valido.');
    foreach(yz_items($h) as $n)if($n!=='public'&&file_exists($root.'/'.$n))yz_fail('Colision en destino.');
    foreach(yz_items($h.'/public') as $n)if(file_exists($pub.'/'.$n)||is_link($pub.'/'.$n))yz_fail('Colision en raiz web.');
    $webSource=$h.'/public';
    if($layout['shared']){
        $stage='Preparacion de accesos web cPanel';$webSource=$work.'/web';
        yz_shared_stage($h.'/public',$webSource,$root,$pub,$layout['host']);
    }
    yz_public_permissions($webSource);
    $stage='Conexion MySQL y comprobacion de base vacia';
    $options=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::MYSQL_ATTR_MULTI_STATEMENTS=>false];
    $p=new PDO('mysql:host='.$host.';charset=utf8mb4',$user,$dbpass,$options);
    if(yz_post('create_db')==='1')$p->exec('CREATE DATABASE IF NOT EXISTS `'.$dbname.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $p->exec('USE `'.$dbname.'`');$dbLock='yz_setup_'.substr(hash('sha256',$dbname),0,40);$q=$p->prepare('SELECT GET_LOCK(?,0)');$q->execute([$dbLock]);if((int)$q->fetchColumn()!==1)yz_fail('Base ocupada por otra instalacion.');
    try{
        foreach(['TABLES'=>'TABLE_SCHEMA','ROUTINES'=>'ROUTINE_SCHEMA','EVENTS'=>'EVENT_SCHEMA','TRIGGERS'=>'TRIGGER_SCHEMA'] as $tab=>$col)if((int)$p->query('SELECT COUNT(*) FROM information_schema.'.$tab.' WHERE '.$col.'=DATABASE()')->fetchColumn()!==0)yz_fail('La base no esta vacia. No se modificara.');
        foreach($statements as $i=>$list){foreach($list as $j=>$sql){$stage='SQL '.($i+1).', sentencia '.($j+1);$p->exec($sql);}}
        $stage='Verificacion de tablas, vistas y disparadores';yz_verify_schema($p,$manifest);
        $stage='Creacion de empresa, sucursal y cuenta ROOT';$p->beginTransaction();
        try{$eid=yz_uid();$sid=yz_uid();$uid=yz_uid();
            $p->prepare('INSERT INTO empresas(id,rut,nombre) VALUES(?,?,?)')->execute([$eid,$rut,$empresa]);
            $p->prepare('INSERT INTO sucursales(id,empresa_id,codigo,nombre) VALUES(?,?,?,?)')->execute([$sid,$eid,'CENTRAL',$suc]);
            $p->prepare('INSERT INTO usuarios(id,login,password_hash,rol) VALUES(?,?,?,?)')->execute([$uid,$login,password_hash($pass,PASSWORD_DEFAULT),'ROOT']);$p->commit();
        }catch(Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
        $stage='Configuracion privada';$cfg=['host'=>$host,'db'=>$dbname,'user'=>$user,'password'=>$dbpass,'setup_key'=>''];
        $content="<?php\nreturn ".var_export($cfg,true).";\n";if(file_put_contents($h.'/config/database.php',$content,LOCK_EX)!==strlen($content))yz_fail('No se pudo escribir configuracion.');chmod($h.'/config/database.php',0600);
        unset($pass,$dbpass,$cfg,$content,$_POST['db_pass'],$_POST['root_pass'],$_POST['root_repeat'],$_POST['install_key']);
        $stage='Publicacion local del hosting';
        foreach(yz_items($h) as $n)if(($layout['shared']||$n!=='public')&&!rename($h.'/'.$n,$root.'/'.$n))yz_fail('No se pudo mover componente privado.');
        $names=yz_items($webSource);foreach($names as $n)if($n!=='index.php'&&!rename($webSource.'/'.$n,$pub.'/'.$n))yz_fail('No se pudo mover recurso web.');
        if(!rename($webSource.'/index.php',$pub.'/index.php'))yz_fail('No se pudo activar dashboard.');
        $stage='Cierre del instalador';
        if(file_put_contents($root.'/.setup-installed',YZ_TAG."\n".gmdate('c'),LOCK_EX)===false)yz_fail('No se pudo registrar finalizacion.');chmod($root.'/.setup-installed',0600);
        if(!unlink($root.'/.setup-key'))yz_fail('Retire manualmente la autorizacion privada.');
        yz_remove($work);unlink($root.'/.setup-in-progress');
    }finally{$q=$p->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$dbLock]);}
}
if(PHP_SAPI==='cli')return; // Permite pruebas locales del parser sin iniciar el asistente.
ini_set('display_errors','0');ini_set('log_errors','1');umask(0077);
header('Cache-Control: no-store, private');header('X-Content-Type-Options: nosniff');header('Referrer-Policy: no-referrer');header('X-Frame-Options: DENY');header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
if(empty($_SERVER['HTTPS'])||strtolower((string)$_SERVER['HTTPS'])==='off'){http_response_code(403);exit('HTTPS obligatorio.');}
$pub=realpath(__DIR__);$root='';$message='';$stage='Requisitos';$done=false;$ready=false;
ini_set('session.use_strict_mode','1');session_name('YZSETUP');session_set_cookie_params(['secure'=>true,'httponly'=>true,'samesite'=>'Strict']);session_start();$_SESSION['csrf']=$_SESSION['csrf']??bin2hex(random_bytes(32));
$checks=['PHP >= 8.1'=>version_compare(PHP_VERSION,'8.1.0','>='),'PDO MySQL'=>extension_loaded('pdo_mysql'),'cURL'=>extension_loaded('curl'),'ZIP'=>class_exists('ZipArchive'),'OpenSSL'=>extension_loaded('openssl')];
try{$layout=yz_layout($pub);$root=$layout['root'];if(is_file($root.'/.setup-installed')){http_response_code(410);exit('Instalador bloqueado. Retire setup.php.');}yz_rootcheck($root,$pub);if(in_array(false,$checks,true))yz_fail('Faltan requisitos PHP.');$ready=true;
    if($_SERVER['REQUEST_METHOD']==='POST'){
        if(!hash_equals($_SESSION['csrf'],yz_post('csrf')))yz_fail('Sesion de instalacion vencida.');
        set_time_limit(240);yz_install($root,$pub,$stage);$done=true;$message='Instalacion inicial completada. Retire setup.php y revoque el acceso temporal a GitHub. Pruebe el dashboard antes de usarlo.';$_SESSION=[];session_destroy();
    }
}catch(Throwable $e){$ready=false;$message=$e instanceof YzSetupError?$e->getMessage():'Fallo durante '.$stage.'. Consulte el registro privado del servidor.';
    // No registrar cuerpo POST, credenciales ni mensajes PDO/cURL que puedan contener datos.
    if($root!==''&&is_file($root.'/.setup-in-progress'))@file_put_contents($root.'/.setup-status',gmdate('c').' | '.$stage.' | '.get_class($e)."\n",FILE_APPEND|LOCK_EX);
    http_response_code(400);
}
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Huellero YZ | Setup</title><style>
*{box-sizing:border-box}body{margin:0;background:#f3f5f8;color:#253246;font:15px system-ui,sans-serif}header{background:#761728;color:white;padding:28px max(24px,calc((100% - 850px)/2))}header h1{margin:0 0 6px;font-size:27px}header p{margin:0;color:#f2d9df}main{max-width:850px;margin:26px auto;padding:0 18px 40px}section{background:white;border:1px solid #e0e4eb;border-radius:12px;padding:23px;margin:14px 0}h2{font-size:18px;margin:0 0 14px;color:#761728}label{display:block;margin:10px 0 4px;font-weight:600}input:not([type=checkbox]){width:100%;padding:10px;border:1px solid #cbd1db;border-radius:6px;font:inherit}input[type=checkbox]{margin-right:7px}button,.link{display:inline-block;border:0;background:#761728;color:white;border-radius:7px;padding:13px 20px;font:600 15px system-ui;text-decoration:none;cursor:pointer}small,p{line-height:1.5}.grid{display:grid;grid-template-columns:1fr 1fr;gap:0 16px}.status{border-left:4px solid #761728;background:#fff4f4;padding:14px}.ok{color:#196c3b}.bad{color:#a11927}.note{color:#637084;font-size:13px}@media(max-width:600px){.grid{grid-template-columns:1fr}}
</style></head><body><header><h1>Huellero YZ · Setup</h1><p>0.1.1 preliminar · Instalación nueva de pruebas · <?=yz_h(YZ_TAG)?></p></header><main>
<?php if($message!==''):?><p class="status" role="alert"><?=yz_h($message)?></p><?php endif;?>
<section><h2>01 · Requisitos del servidor</h2><?php foreach($checks as $n=>$ok):?><p><?=yz_h($n)?> — <strong class="<?=$ok?'ok':'bad'?>"><?=$ok?'OK':'FALTA'?></strong></p><?php endforeach;?><p class="note">DocumentRoot en public/ de una carpeta exclusiva. En cPanel restringido, código y configuración en huellero_yz_private fuera de public_html. No instalar sobre producción. Las configuraciones institucionales históricas aún requieren revisión.</p></section>
<?php if($done):?><section><h2>Instalación inicial terminada</h2><p>Se verificaron 95 tablas, 2 vistas y 3 disparadores. Revise el acceso ROOT y los módulos antes de usar datos reales.</p><a class="link" href="index.php">Abrir dashboard</a></section><?php elseif($ready):?>
<form method="post" autocomplete="off"><input type="hidden" name="csrf" value="<?=yz_h($_SESSION['csrf'])?>">
<section><h2>02 · Descarga autorizada</h2><p>Hosting y Database privados · versiones y SHA256 fijados. No se consulta latest automáticamente.</p><label for="install_key">Clave local de instalación</label><input id="install_key" name="install_key" type="password" required><label for="github_access">Token temporal GitHub (Contents: read)</label><input id="github_access" name="github_access" type="password" required><p class="note">No se conserva el token en archivos, sesiones ni configuración. Revóquelo al finalizar.</p></section>
<section><h2>03 · Base de datos</h2><div class="grid"><div><label for="db_host">Servidor</label><input id="db_host" name="db_host" value="localhost" required></div><div><label for="db_name">Base de datos vacía</label><input id="db_name" name="db_name" required></div><div><label for="db_user">Usuario MySQL</label><input id="db_user" name="db_user" required></div><div><label for="db_pass">Contraseña MySQL</label><input id="db_pass" name="db_pass" type="password" required></div></div><label><input type="checkbox" name="create_db" value="1">Crear base si no existe (requiere privilegio CREATE DATABASE)</label><p class="note">En cPanel cree la base vacía y asigne su usuario previamente. No se borran bases ni tablas existentes.</p></section>
<section><h2>04 · Empresa y sucursal</h2><div class="grid"><div><label for="empresa">Razón social</label><input id="empresa" name="empresa" maxlength="255" required></div><div><label for="rut">RUT</label><input id="rut" name="rut" maxlength="20" required></div></div><label for="sucursal">Sucursal inicial</label><input id="sucursal" name="sucursal" maxlength="255" required><p class="note">Crea registros empresariales iniciales. No cambia aún el branding ni las URLs históricas del código.</p></section>
<section><h2>05 · Cuenta ROOT</h2><label for="root_login">Usuario</label><input id="root_login" name="root_login" required><div class="grid"><div><label for="root_pass">Contraseña (12 a 72 bytes)</label><input id="root_pass" name="root_pass" type="password" required minlength="12"></div><div><label for="root_repeat">Repetir contraseña</label><input id="root_repeat" name="root_repeat" type="password" required minlength="12"></div></div></section>
<section><h2>06 · Confirmación</h2><p>Este proceso escribe archivos y crea tablas en una base vacía. Los DDL de MySQL no se revierten automáticamente si falla la instalación.</p><label for="confirm">Escriba INSTALAR</label><input id="confirm" name="confirm" required><p><button type="submit">Instalar entorno de prueba</button></p></section></form>
<?php else:?><section><p>No se habilita la instalación hasta cumplir los requisitos. Si hay una instalación parcial, no retire las marcas ni reintente sobre la misma base sin revisar el entorno.</p></section><?php endif;?></main></body></html>

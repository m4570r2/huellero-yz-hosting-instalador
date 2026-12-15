<?php
declare(strict_types=1);
// Huellero YZ Update 0.1.0 — actualizacion R28 de instalaciones existentes.
const YZ_TAG='v2026.12.15-r28';
const YZ_PATCH=['repo'=>'m4570r2/huellero-yz-hosting','asset'=>'Huellero_YZ_Hosting_R28_ACTUALIZACION_UNIVERSAL.zip','sha'=>'82ac1c474228682fb8e9a96dafd6bea06ebcd47d034c01a71105016f01f5e19f'];
function yz_fail(string $s): never {throw new RuntimeException($s);}
function yz_event(string $stage,int $percent,string $message): void { /* No se registran credenciales. */ }
function esc($s): string {return htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function yz_request(string $url,string $accept,string $bearer=''): array {
    $u=parse_url($url); $host=strtolower($u['host']??'');
    if(($u['scheme']??'')!=='https'||isset($u['user'])||isset($u['pass'])||isset($u['port'])||!in_array($host,['api.github.com','release-assets.githubusercontent.com','objects.githubusercontent.com','github-releases.githubusercontent.com'],true)) yz_fail('Destino de descarga no permitido.');
    if($bearer!=='' && $host!=='api.github.com') yz_fail('No se permite enviar credenciales fuera de la API.');
    $headers=['Accept: '.$accept,'User-Agent: HuelleroYZ-Update/0.1.0','X-GitHub-Api-Version: 2022-11-28'];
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
function yz_fetch(array $spec,string $bearer,int $start=0,string $label='Paquete'): string {
    $base='https://api.github.com/repos/'.$spec['repo'];
    $repo=yz_json($base,$bearer); if(($repo['private']??false)!==true)yz_fail('El repositorio esperado no es privado.');
    yz_event('Descargas',$start+2,$label.': repositorio accesible. Consultando Release '.YZ_TAG.'.');
    $release=yz_json($base.'/releases/tags/'.rawurlencode(YZ_TAG),$bearer);
    if(($release['tag_name']??'')!==YZ_TAG||($release['draft']??true)!==false)yz_fail('Release no publicada o incompatible.');
    $matches=array_values(array_filter($release['assets']??[],fn($a)=>($a['name']??'')===$spec['asset']));
    if(count($matches)!==1||!is_int($matches[0]['id']??null)||($matches[0]['size']??0)>32*1024*1024)yz_fail('Falta el archivo de Release exacto o excede el limite.');
    yz_event('Descargas',$start+4,$label.': Release localizada. Descargando '.$spec['asset'].'.');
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
function fail(string $s): never {throw new RuntimeException($s);}
function under(string $p,string $base): bool {return $p===$base||str_starts_with($p,$base.'/');}
function directory(string $p): string {
 $p=rtrim($p,'/'); if($p===''||$p[0]!=='/'||realpath($p)!==$p||!is_dir($p))fail('Directorio absoluto inexistente, no canonico o con enlaces: '.$p);return $p;
}
function regular(string $p): bool {return !is_link($p)&&is_file($p)&&realpath($p)===$p;}
function digest(string $p): ?string {if(!file_exists($p)&&!is_link($p))return null;if(!regular($p))fail('Archivo no regular o enlace: '.$p);$h=hash_file('sha256',$p);if($h===false)fail('No se pudo leer '.$p);return $h;}
function atomic_copy(string $from,string $to,int $mode,string $hash): void {
 directory(dirname($to));$tmp=tempnam(dirname($to),'.yz-r28-');if($tmp===false)fail('No se pudo preparar '.$to);
 try{if(!copy($from,$tmp)||digest($tmp)!==$hash||!chmod($tmp,$mode)||!rename($tmp,$to))fail('Copia/publicacion fallida: '.$to);}
 finally{if(is_file($tmp))unlink($tmp);}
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
function verify_bridge(string $root,string $web,string $host,string $rel): void {
 $p=$web.'/'.substr($rel,7);if(!regular($p))fail('Falta puente PHP: '.$p);
 $s=str_replace("\r\n","\n",(string)file_get_contents($p));$expected=yz_bridge($root,$web,$host,substr($rel,7));
 foreach(['0.1.1','0.1.2','0.1.2.1'] as $v){if($s===str_replace('Setup 0.1.2.1:', 'Setup '.$v.':',$expected))return;}
 fail('Puente PHP no coincide con la instalacion original: '.$p);
}
function make_plan(array $entries,string $root,string $web,bool $split,string $host,string $pkg): array {
 $plan=[];$same=0;$seen=[];
 foreach($entries as $e){$rel=$e['ruta']??'';if(!is_string($rel)||!preg_match('~^(app/servicios/|public/)[a-zA-Z0-9_./-]+$~D',$rel)||str_contains($rel,'..')||isset($seen[$rel]))fail('Ruta de manifiesto no valida');$seen[$rel]=true;
  $new=$e['despues']??'';$old=$e['antes']??null;if(!preg_match('/^[a-f0-9]{64}$/D',$new)||($old!==null&&!preg_match('/^[a-f0-9]{64}$/D',$old)))fail('Hash de manifiesto invalido');
  $src=$pkg.'/parche/'.$rel;if(digest($src)!==$new)fail('Hash de paquete invalido: '.$rel);
  $dest=[$root.'/'.$rel];
  if($split&&str_starts_with($rel,'public/')){if(str_ends_with($rel,'.php'))verify_bridge($root,$web,$host,$rel);else $dest[]=$web.'/'.substr($rel,7);}
  foreach($dest as $to){directory(dirname($to));$actual=digest($to);if($actual===$new){$same++;continue;}if($actual!==$old)fail('Archivo de version distinta o personalizado: '.$to.'; no se aplicaron cambios.');
   if(!is_writable(dirname($to)))fail('Directorio sin escritura: '.dirname($to));$mode=$actual===null?0644:(fileperms($to)&0777);$plan[]=['origen'=>$src,'destino'=>$to,'antes'=>$actual,'despues'=>$new,'modo'=>$mode];}
 }
 return [$plan,$same];
}
function write_json(string $p,array $a): void {$s=json_encode($a,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);if(file_put_contents($p,$s."\n",LOCK_EX)!==strlen($s)+1)fail('No se pudo registrar '.$p);}
function update_layout(string $web,string $document,string $host): array {
 $web=directory($web);if($web!==realpath($document)||basename($web)!=='public')fail('Abra update.php directamente en el DocumentRoot public.');
 $parent=dirname($web);$home=null;for($d=$parent;$d!==dirname($d);$d=dirname($d)){if(basename($d)==='public_html'){$home=dirname($d);break;}}
 $split=false;$root=$parent;
 if($home!==null&&dirname($parent)===$home.'/public_html'&&preg_match('/^[a-z0-9-]+(?:\.[a-z0-9-]+)+$/D',basename($parent))){
   $candidate=$home.'/huellero_yz_private/'.basename($parent);
   if(is_dir($candidate)){$root=directory($candidate);$split=true;if($host!==basename($parent)||!regular($root.'/.setup-installed'))fail('Dominio o instalacion privada incorrectos.');foreach([dirname($root),$root] as $p)if((fileperms($p)&0077)!==0)fail('Permisos privados incorrectos.');}
 }
 if(!$split&&$home!==null)fail('Este piloto web no actualiza instalaciones tradicionales dentro de public_html. Utilice el actualizador CLI universal.');
 $root=directory($root);foreach(['app/servicios','config','public'] as $d)directory($root.'/'.$d);
 if(!regular($root.'/config/database.php')||!regular($root.'/public/index.php')||!regular($root.'/app/servicios/Base.php'))fail('No se detecta una instalacion completa.');
 if(!$split&&!regular($root.'/.setup-installed'))fail('Este piloto web requiere una instalacion creada por Setup. Para instalaciones historicas use el actualizador CLI.');
 if(!$split&&$web!==$root.'/public')fail('Ruta web incorrecta.');
 return [$root,$web,$split,$host];
}
function run_update(array $layout,string $pkg,bool $apply): array {
 [$root,$web,$split,$host]=$layout;
 if(file_exists($root.'/.setup-in-progress')||is_link($root.'/.setup-in-progress'))fail('Instalacion bloqueada o incompleta. Revise el estado privado antes de continuar.');
 $lock=fopen($root.'/config/database.php','rb');if(!$lock||!flock($lock,LOCK_EX|LOCK_NB))fail('Otro actualizador en curso.');
 try{
 $entries=json_decode((string)file_get_contents($pkg.'/manifest.json'),true,512,JSON_THROW_ON_ERROR);if(!is_array($entries)||count($entries)!==40)fail('Manifiesto incompatible.');
 [$plan,$same]=make_plan($entries,$root,$web,$split,$host,$pkg);
 if(!$apply||!$plan)return ['cambios'=>count($plan),'iguales'=>$same,'mensaje'=>$apply?'R28 ya aplicado.':'Verificacion correcta. No se modificaron archivos.'];
 // El marcador bloquea nuevas peticiones a los puentes cPanel. No cancela peticiones ya iniciadas.
 $backup=dirname($pkg).'/respaldo';if(!mkdir($backup,0700))fail('No se pudo crear respaldo privado.');
 foreach($plan as $i=>$e){if(digest($e['destino'])!==$e['antes'])fail('Archivo modificado durante preparacion.');if($e['antes']!==null){if(!copy($e['destino'],$backup.'/'.$i)||digest($backup.'/'.$i)!==$e['antes']||!chmod($backup.'/'.$i,0600))fail('Respaldo incorrecto.');}}
 write_json($backup.'/plan.json',['raiz'=>$root,'web'=>$web,'archivos'=>$plan]);
 $marker=$root.'/.setup-in-progress';$fp=fopen($marker,'x');if(!$fp)fail('No se pudo adquirir bloqueo de mantenimiento.');fwrite($fp,'UPDATE R28 '.gmdate('c')."\n".$backup);fclose($fp);chmod($marker,0600);
 $done=[];$journal=$backup.'/estado.json';
 try{
 write_json($journal,['estado'=>'aplicando','archivos'=>[]]);
 foreach($plan as $i=>$e){if(digest($e['destino'])!==$e['antes'])fail('Archivo modificado antes de aplicar.');atomic_copy($e['origen'],$e['destino'],$e['modo'],$e['despues']);$done[]=$i;write_json($journal,['estado'=>'aplicando','archivos'=>$done]);if(str_ends_with($e['destino'],'.php')&&function_exists('opcache_invalidate'))@opcache_invalidate($e['destino'],true);}
 foreach($plan as $e)if(digest($e['destino'])!==$e['despues'])fail('Verificacion posterior fallida.');
 write_json($journal,['estado'=>'completo','archivos'=>$done]);if(!unlink($marker))fail('No se pudo retirar bloqueo.');
 return ['cambios'=>count($plan),'iguales'=>$same,'mensaje'=>'R28 aplicado correctamente. Respaldo: '.$backup];
 }catch(Throwable $x){$errors=[];foreach(array_reverse($done) as $i){$e=$plan[$i];try{if(digest($e['destino'])!==$e['despues'])fail('Cambio externo');if($e['antes']===null){if(!unlink($e['destino']))fail('No se pudo retirar archivo nuevo');}else atomic_copy($backup.'/'.$i,$e['destino'],$e['modo'],$e['antes']);if(str_ends_with($e['destino'],'.php')&&function_exists('opcache_invalidate'))@opcache_invalidate($e['destino'],true);}catch(Throwable $y){$errors[]=$i;}}
 if(!$errors){write_json($journal,['estado'=>'revertido','archivos'=>$done]);if(is_file($marker)&&!unlink($marker))$errors[]='bloqueo';}
 if($errors)write_json($journal,['estado'=>'reversion_incompleta','archivos'=>$errors]);fail('Actualizacion fallida. '.($errors?'Reversion incompleta; no retire el bloqueo.':'Cambios del intento revertidos.').' Respaldo: '.$backup);
 }
 }finally{flock($lock,LOCK_UN);fclose($lock);}
}
// La prueba CLI puede cargar las funciones sin ejecutar la interfaz.
if(PHP_SAPI==='cli')return;
ini_set('display_errors','0');ini_set('log_errors','1');umask(0077);
header('Cache-Control: no-store, private');header('X-Content-Type-Options: nosniff');header('Referrer-Policy: no-referrer');header('X-Frame-Options: DENY');$nonce=base64_encode(random_bytes(24));header("Content-Security-Policy: default-src 'none'; style-src 'nonce-$nonce'; script-src 'nonce-$nonce'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
if(empty($_SERVER['HTTPS'])||strtolower((string)$_SERVER['HTTPS'])==='off'){http_response_code(403);exit('HTTPS obligatorio');}
try{$layout=update_layout(__DIR__,(string)($_SERVER['DOCUMENT_ROOT']??''),strtolower((string)($_SERVER['HTTP_HOST']??'')));[$root,$web,$split,$host]=$layout;}catch(Throwable $e){http_response_code(503);exit(esc($e->getMessage()));}
ini_set('error_log',$root.'/.runtime-error.log');
ini_set('session.use_strict_mode','1');ini_set('session.use_only_cookies','1');session_name('HUELLEROYZSESSID');session_set_cookie_params(['lifetime'=>0,'path'=>'/','domain'=>'','httponly'=>true,'secure'=>true,'samesite'=>'Lax']);
if(!session_start()){http_response_code(503);exit('Sesion no disponible.');}
try{require_once $root.'/app/servicios/Base.php';$u=q('SELECT id,rol,password_hash FROM usuarios WHERE id=? AND activo=1',[$_SESSION['uid']??''])->fetch();}catch(Throwable $e){http_response_code(503);exit('No se pudo verificar la cuenta.');}
if(!$u||$u['rol']!=='ROOT'){http_response_code(403);exit('Acceso exclusivo ROOT. Inicie sesion en el dashboard de este servidor y vuelva a abrir update.php.');}
$_SESSION['yz_update_csrf']=$_SESSION['yz_update_csrf']??bin2hex(random_bytes(32));$csrf=$_SESSION['yz_update_csrf'];$result=null;$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
 try{
  if(!is_string($_POST['csrf']??null)||!hash_equals($csrf,$_POST['csrf']))fail('Solicitud invalida.');
  $action=$_POST['action']??'';if(!in_array($action,['verify','apply'],true))fail('Accion no valida.');
  $pw=$_POST['root_password']??'';if(!is_string($pw)||!password_verify($pw,$u['password_hash'])){sleep(1);fail('Contraseña ROOT incorrecta.');}
  unset($pw,$_POST['root_password']);$token=$_POST['github_access']??'';if(!is_string($token)||!preg_match('/^[A-Za-z0-9_]{20,512}$/D',$token))fail('Token GitHub no valido.');unset($_POST['github_access']);
  if($action==='apply'&&(($_POST['confirm']??'')!=='ACTUALIZAR'||($_POST['maintenance']??'')!=='1'))fail('Confirme respaldo y ventana de mantenimiento.');
  if(!function_exists('curl_init')||!class_exists('ZipArchive'))fail('Se requieren cURL y ZIP en PHP.');
  session_write_close();@set_time_limit(180);ignore_user_abort(true);
  if(file_exists($root.'/.setup-in-progress')||is_link($root.'/.setup-in-progress'))fail('Instalacion bloqueada; no reintente.');
  $updates=$root.'/.yz-updates';if(!is_dir($updates)&&!mkdir($updates,0700))fail('No se pudo crear area privada.');directory($updates);if((fileperms($updates)&0077)!==0)fail('Area privada sin permisos restrictivos.');
  $work=$updates.'/r28_'.gmdate('Ymd_His').'_'.bin2hex(random_bytes(6));if(!mkdir($work,0700))fail('No se pudo crear staging.');
  $bytes=yz_fetch(YZ_PATCH,$token,0,'Hosting R28');unset($token);$zip=$work.'/parche.zip';if(file_put_contents($zip,$bytes,LOCK_EX)!==strlen($bytes))fail('No se pudo guardar paquete.');unset($bytes);yz_unpack($zip,$work.'/paquete');
  $result=run_update($layout,$work.'/paquete',$action==='apply');
 }catch(Throwable $e){$error=$e instanceof RuntimeException?$e->getMessage():'Error interno; consulte el registro privado.';}finally{unset($token,$_POST['github_access'],$_POST['root_password']);if(session_status()===PHP_SESSION_ACTIVE)session_write_close();}
}else session_write_close();
?>
<!doctype html><html lang="es"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Huellero YZ | Actualizar</title><style nonce="<?=esc($nonce)?>">*{box-sizing:border-box}body{margin:0;font:16px system-ui;color:#223048;background:#edf1f6}main{max-width:760px;margin:5vh auto;padding:30px;background:#fff;border-radius:18px;box-shadow:0 10px 40px #18243b12}h1{margin:0;color:#27334e}header{margin-bottom:25px}small{color:#657184}label{display:block;margin:18px 0 8px}input:not([type=checkbox]){width:100%;padding:12px;border:1px solid #c7cfdb;border-radius:8px;font:inherit}button{padding:12px 20px;border-radius:8px;border:1px solid #243754;background:#243754;color:white;font:inherit;cursor:pointer;margin:10px 10px 0 0}button.secondary{background:white;color:#243754}.notice{padding:14px;background:#e8f4eb;border-radius:8px;overflow-wrap:anywhere}.error{background:#fbe8e8}.path{overflow-wrap:anywhere;font-size:.85rem}#busy{display:none;margin:18px 0}#busy.active{display:block}progress{width:100%}a{color:#243754}</style><main><header><small>HUELLERO YZ · UPDATE 0.1.0</small><h1>Actualizar hosting a R28</h1><p>Conserva base de datos, configuraciones, usuarios y marcaciones. No ejecuta SQL ni reinstala.</p></header><p class="path">Instalación: <?=esc($root)?><br>Web: <?=esc($web)?></p><p>Release fija: <?=esc(YZ_TAG)?> · Parche verificado por SHA256.</p><?php if($error!==''):?><p class="notice error" role="alert"><?=esc($error)?></p><?php endif;?><?php if($result!==null):?><p class="notice" role="status"><?=esc($result['mensaje'])?><br>Archivos afectados en este paso: <?=esc($result['cambios'])?> · Ya compatibles: <?=esc($result['iguales'])?></p><?php endif;?>
<form method="post" id="f" autocomplete="off"><input type="hidden" name="csrf" value="<?=esc($csrf)?>"><label>Contraseña de la cuenta ROOT</label><input name="root_password" type="password" required autocomplete="current-password"><label>Token temporal GitHub (Contents: Read-only)</label><input name="github_access" type="password" required autocomplete="off"><label><input type="checkbox" name="maintenance" value="1"> Respaldé la instalación y la base, y detuve las operaciones durante mantenimiento.</label><label>Confirmación para aplicar</label><input name="confirm" placeholder="ACTUALIZAR"><button class="secondary" name="action" value="verify">Verificar sin aplicar</button><button name="action" value="apply">Actualizar hosting</button></form><div id="busy" role="status"><progress></progress><p>Procesando en el servidor. No cierre ni reenvíe la solicitud; el indicador no representa un porcentaje real.</p></div><p><a href="/index.php">Volver al dashboard</a></p><small>Prueba preliminar. Si se pierde la conexión, revise el estado privado antes de reintentar. Retire update.php cuando termine.</small></main><script nonce="<?=esc($nonce)?>">document.getElementById('f').addEventListener('submit',e=>{if(e.submitter?.value==='apply'&&(!e.target.maintenance.checked||e.target.confirm.value!=='ACTUALIZAR')){e.preventDefault();alert('Confirme el respaldo, mantenimiento y escriba ACTUALIZAR.');return}document.getElementById('busy').classList.add('active');});</script></html>

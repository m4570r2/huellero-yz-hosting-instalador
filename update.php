<?php
declare(strict_types=1);
// Update universal 1.0.0 — actualización de Releases estables.
function yz_fail(string $s): never {throw new RuntimeException($s);}
function yz_event(string $stage,int $percent,string $message): void { /* No se registran credenciales. */ }
function esc($s): string {return htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function yz_request(string $url,string $accept,string $bearer=''): array {
    $u=parse_url($url); $host=strtolower($u['host']??'');
    if(($u['scheme']??'')!=='https'||isset($u['user'])||isset($u['pass'])||isset($u['port'])||!in_array($host,['api.github.com','release-assets.githubusercontent.com','objects.githubusercontent.com','github-releases.githubusercontent.com'],true)) yz_fail('Destino de descarga no permitido.');
    if($bearer!=='' && $host!=='api.github.com') yz_fail('No se permite enviar credenciales fuera de la API.');
    $headers=['Accept: '.$accept,'User-Agent: HuelleroYZ-Update/1.0.0','X-GitHub-Api-Version: 2022-11-28'];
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
function fail(string $s): never {throw new RuntimeException($s);}
function under(string $p,string $base): bool {return $p===$base||str_starts_with($p,$base.'/');}
function directory(string $p): string {
 $p=rtrim($p,'/'); if($p===''||$p[0]!=='/'||realpath($p)!==$p||!is_dir($p))fail('Directorio absoluto inexistente, no canonico o con enlaces: '.$p);return $p;
}
function regular(string $p): bool {return !is_link($p)&&is_file($p)&&realpath($p)===$p;}
function digest(string $p): ?string {if(!file_exists($p)&&!is_link($p))return null;if(!regular($p))fail('Archivo no regular o enlace: '.$p);$h=hash_file('sha256',$p);if($h===false)fail('No se pudo leer '.$p);return $h;}
function atomic_copy(string $from,string $to,int $mode,string $hash): void {
 directory(dirname($to));$tmp=tempnam(dirname($to),'.yz-update-');if($tmp===false)fail('No se pudo preparar '.$to);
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
// Solo archivos del producto. Prohibido sustituir configuración real, storage,
// setup.php/update.php, claves, sesiones, respaldos y contenido de usuarios.
function yz_managed(string $rel): bool {
 if(!preg_match('~^[A-Za-z0-9_.-]+(?:/[A-Za-z0-9_.-]+)*$~D',$rel)||preg_match('~(?:^|/)\.{1,2}(?:/|$)~',$rel))return false;
 if(in_array($rel,['.htaccess','.gitignore','storage/.htaccess','config/.htaccess'],true))return true;
 if(preg_match('~^README(?:_[A-Za-z0-9_.-]+)?\.md$~D',$rel))return true;
 if(preg_match('~^config/[A-Za-z0-9_-]+\.example\.php$~D',$rel))return true;
 if(preg_match('~^app/(?:[A-Za-z0-9_-]+/)*[A-Za-z0-9_.-]+\.php$~D',$rel))return true;
 if(preg_match('~^(database|scripts|diagnostico|documentacion)/[A-Za-z0-9_./-]+\.(php|sql|js|md|txt|ps1|py|bat|json|yml|yaml)$~D',$rel))return !preg_match('~(?:^|/)\.~',$rel);
 if(str_starts_with($rel,'public/')){
  if(in_array(strtolower($rel),['public/setup.php','public/update.php'],true)||preg_match('~(?:^|/)(uploads?|storage|config|backups?|fotos|\.well-known)(?:/|$)~i',$rel))return false;
  return preg_match('~^public/(?:[A-Za-z0-9_-]+/)*(?:\.htaccess|[A-Za-z0-9_.-]+\.(php|css|js|ico|png|jpg|jpeg|webp|gif|svg|woff2?|ttf|ps1|py))$~D',$rel)===1;
 }
 return false;
}
function yz_check_parent(string $path,string $base): array {
 if(!under($path,$base)||$path===$base)fail('Destino fuera de raiz.');
 $dir=dirname($path);$missing=[];
 while($dir!==$base){if(!under($dir,$base))fail('Destino fuera de raiz.');
  if(file_exists($dir)||is_link($dir))directory($dir);else $missing[]=$dir;
  $dir=dirname($dir);
 }
 directory($base);return array_reverse($missing);
}
function yz_local_token(string $root): string {
 $p=$root.'/.github-read-token';if(!file_exists($p)&&!is_link($p))return '';
 if(!regular($p)||(fileperms($p)&0077)!==0||filesize($p)>514)fail('El token privado requiere archivo regular, permisos 0600 y contenido valido.');
 $t=trim((string)file_get_contents($p));if(!preg_match('/^[A-Za-z0-9_]{20,512}$/D',$t))fail('Credencial GitHub local no valida.');
 return $t;
}
function yz_read_installed(string $root): array {
 $p=$root.'/.setup-installed';if(!regular($p))fail('Falta registro de instalacion.');
 $lines=explode("\n",trim((string)file_get_contents($p)));$tag=trim($lines[0]??'');
 if(!yz_tag($tag))fail('Version instalada no reconocida.');
 // Compatibilidad de lectura con los instaladores anteriores: no es la version objetivo.
 $db=trim($lines[2]??'');
 if($db===''&&preg_match('/^v2026\.12\.(?:14|15)(?:-r(?:27|28)(?:\.[0-9]+)?)?$/D',$tag))$db='v2026.12.14';
 if(!yz_tag($db))fail('Version del esquema instalada desconocida; requiera revision tecnica.');
 return ['tag'=>$tag,'database_tag'=>$db,'hash'=>digest($p)];
}
function yz_add_plan(array &$plan,int &$same,string $to,?string $src,?string $old,?string $new,array $alts,string $base): void {
 $dirs=yz_check_parent($to,$base);$actual=digest($to);
 if($actual===$new){$same++;return;}
 if($actual!==$old&&!in_array($actual,$alts,true))fail('Archivo distinto o personalizado: '.$to.'; no se modificaron archivos.');
 $existing=dirname($to);while(!is_dir($existing))$existing=dirname($existing);
 if(!is_writable($existing))fail('Directorio sin escritura: '.$existing);
 $plan[]=['origen'=>$src,'destino'=>$to,'antes'=>$actual,'despues'=>$new,'modo'=>$actual===null?0644:(fileperms($to)&0777),'dirs'=>$dirs];
}
function make_plan(array $entries,string $root,string $web,bool $split,string $host,string $pkg): array {
 $plan=[];$same=0;$seen=[];
 if(!array_is_list($entries)||count($entries)>1800)fail('Manifiesto de archivos incompatible.');
 foreach($entries as $e){
  $rel=$e['ruta']??'';
  if(!is_array($e)||!is_string($rel)||!yz_managed($rel)||isset($seen[strtolower($rel)])||!array_key_exists('antes',$e)||!array_key_exists('despues',$e))fail('Ruta de manifiesto no permitida, duplicada o incompleta.');
  $seen[strtolower($rel)]=true;$new=$e['despues'];$old=$e['antes'];$alts=$e['alternativos']??[];
  if(($new!==null&&!yz_sha($new))||($old!==null&&!yz_sha($old))||($new===null&&$old===null)||!is_array($alts)||!array_is_list($alts))fail('Hash de manifiesto invalido.');
  foreach($alts as $alt)if($alt!==null&&!yz_sha($alt))fail('Hash alternativo invalido.');
  $src=$new===null?null:$pkg.'/parche/'.$rel;if($src!==null&&digest($src)!==$new)fail('Hash de paquete invalido: '.$rel);
  yz_add_plan($plan,$same,$root.'/'.$rel,$src,$old,$new,$alts,$root);
  if(!$split||!str_starts_with($rel,'public/'))continue;
  $dest=$web.'/'.substr($rel,7);
  if(!str_ends_with(strtolower($rel),'.php')){
   yz_add_plan($plan,$same,$dest,$src,$old,$new,$alts,$web);continue;
  }
  // Los .php públicos son puentes, nunca se expone el código privado.
  $bridge=yz_bridge($root,$web,$host,substr($rel,7));$bh=hash('sha256',$bridge);$actual=digest($dest);
  if($actual!==null){verify_bridge($root,$web,$host,$rel);if($new!==null){$same++;continue;}}
  if($new===null){if($actual!==null)yz_add_plan($plan,$same,$dest,null,$actual,null,[],$web);else $same++;continue;}
  if($old!==null&&!in_array(null,$alts,true))fail('Falta puente PHP existente: '.$dest);
  $bsrc=$pkg.'/bridge-'.hash('sha256',$rel);if(file_put_contents($bsrc,$bridge,LOCK_EX)!==strlen($bridge))fail('No se pudo preparar puente.');
  yz_add_plan($plan,$same,$dest,$bsrc,null,$bh,[],$web);
 }
 return [$plan,$same];
}
function yz_mkdirs(array $dirs,array &$created): void {
 foreach($dirs as $d){if(is_dir($d)){directory($d);continue;}directory(dirname($d));if(is_link($d)||!mkdir($d,0755))fail('No se pudo crear directorio nuevo.');$created[]=$d;}
}
function yz_apply_entry(array $e): void {
 if($e['despues']===null){if(!unlink($e['destino']))fail('No se pudo retirar archivo administrado.');}
 else atomic_copy($e['origen'],$e['destino'],$e['modo'],$e['despues']);
 if(str_ends_with($e['destino'],'.php')&&function_exists('opcache_invalidate'))@opcache_invalidate($e['destino'],true);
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
 if(!$split&&$home!==null)fail('Esta instalación no tiene el aislamiento privado exigido. No se actualizara desde la web.');
 $root=directory($root);foreach(['app/servicios','config','public'] as $d)directory($root.'/'.$d);
 if(!regular($root.'/config/database.php')||!regular($root.'/public/index.php')||!regular($root.'/app/servicios/Base.php'))fail('No se detecta una instalacion completa.');
 if(!$split&&!regular($root.'/.setup-installed'))fail('No se encuentra el registro de una instalacion creada por Setup. Se requiere revision tecnica.');
 if(!$split&&$web!==$root.'/public')fail('Ruta web incorrecta.');
 return [$root,$web,$split,$host];
}
function run_update(array $layout,string $pkg,bool $apply,array $installed,array $catalog): array {
 [$root,$web,$split,$host]=$layout;$target=$catalog['tag'];
 if(file_exists($root.'/.setup-in-progress')||is_link($root.'/.setup-in-progress'))fail('Instalacion bloqueada o incompleta.');
 $lock=fopen($root.'/config/database.php','rb');if(!$lock||!flock($lock,LOCK_EX|LOCK_NB))fail('Otro actualizador en curso.');
 try{
  if(yz_read_installed($root)!==$installed)fail('La version registrada cambio; vuelva a verificar.');
  $entries=json_decode((string)file_get_contents($pkg.'/manifest.json'),true,512,JSON_THROW_ON_ERROR);if(!is_array($entries))fail('Manifiesto incompatible.');
  [$plan,$same]=make_plan($entries,$root,$web,$split,$host,$pkg);
  $changes=count($plan);
  if(!$apply)return ['cambios'=>$changes,'iguales'=>$same,'mensaje'=>$changes?'Actualizacion disponible y compatible. No se modificaron archivos.':'Los archivos del parche ya coinciden. Aplicar registrara la version correcta.'];
  // La versión es parte de la misma transacción de archivos, con respaldo y reversión.
  $meta=$target."\n".gmdate('c')."\n".$catalog['database']['tag']."\n";$metaSrc=$pkg.'/installed-version';
  if(file_put_contents($metaSrc,$meta,LOCK_EX)!==strlen($meta))fail('No se pudo preparar registro de version.');
  yz_add_plan($plan,$same,$root.'/.setup-installed',$metaSrc,$installed['hash'],hash('sha256',$meta),[],$root);
  $backup=dirname($pkg).'/respaldo';if(!mkdir($backup,0700))fail('No se pudo crear respaldo.');
  foreach($plan as $i=>$e){if(digest($e['destino'])!==$e['antes'])fail('Archivo modificado durante preparacion.');if($e['antes']!==null){if(!copy($e['destino'],$backup.'/'.$i)||digest($backup.'/'.$i)!==$e['antes']||!chmod($backup.'/'.$i,0600))fail('Respaldo incorrecto.');}}
  write_json($backup.'/plan.json',['raiz'=>$root,'web'=>$web,'origen'=>$installed['tag'],'destino'=>$target,'archivos'=>$plan]);
  $marker=$root.'/.setup-in-progress';$fp=fopen($marker,'x');if(!$fp)fail('No se pudo adquirir bloqueo de mantenimiento.');fwrite($fp,'UPDATE '.$target.' '.gmdate('c')."\n".$backup);fclose($fp);chmod($marker,0600);
  $done=[];$created=[];$journal=$backup.'/estado.json';
  try{
   write_json($journal,['estado'=>'aplicando','archivos'=>[],'dirs'=>[]]);
   foreach($plan as $i=>$e){
    if(digest($e['destino'])!==$e['antes'])fail('Archivo modificado antes de aplicar.');
    yz_mkdirs($e['dirs'],$created);write_json($journal,['estado'=>'aplicando','archivos'=>$done,'en_curso'=>$i,'dirs'=>$created]);
    yz_apply_entry($e);$done[]=$i;write_json($journal,['estado'=>'aplicando','archivos'=>$done,'dirs'=>$created]);
   }
   foreach($plan as $e)if(digest($e['destino'])!==$e['despues'])fail('Verificacion posterior fallida.');
   write_json($journal,['estado'=>'completo','archivos'=>$done,'dirs'=>$created]);if(!unlink($marker))fail('No se pudo retirar bloqueo.');
   return ['cambios'=>$changes,'iguales'=>$same,'mensaje'=>$target.' aplicado correctamente. Respaldo: '.$backup];
  }catch(Throwable $x){
   $errors=[];
   foreach(array_reverse($done) as $i){$e=$plan[$i];try{
    if(digest($e['destino'])!==$e['despues'])fail('Cambio externo.');
    if($e['antes']===null){if(!unlink($e['destino']))fail('No se pudo retirar archivo nuevo.');}
    else atomic_copy($backup.'/'.$i,$e['destino'],$e['modo'],$e['antes']);
    if(str_ends_with($e['destino'],'.php')&&function_exists('opcache_invalidate'))@opcache_invalidate($e['destino'],true);
   }catch(Throwable $y){$errors[]=$i;}}
   foreach(array_reverse($created) as $d)if(is_dir($d)&&!@rmdir($d))$errors[]=$d;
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
$_SESSION['yz_update_csrf']=$_SESSION['yz_update_csrf']??bin2hex(random_bytes(32));$csrf=$_SESSION['yz_update_csrf'];$result=null;$error='';$latestTag='';$installed=null;try{$installed=yz_read_installed($root);}catch(Throwable $e){$error=$e->getMessage();}
$localToken='';$hasLocal=false;
try{$localToken=yz_local_token($root);$hasLocal=$localToken!=='';}catch(Throwable $e){$error=$e->getMessage();}
if($_SERVER['REQUEST_METHOD']==='GET'&&$hasLocal&&$installed!==null){
 try{[$r,$c]=yz_latest($localToken);$latestTag=$c['tag'];
  if($latestTag===$installed['tag'])$result=['cambios'=>0,'iguales'=>0,'mensaje'=>'Ya esta registrada la ultima Release estable.'];
  elseif(version_compare(yz_version($latestTag),yz_version($installed['tag']),'>'))$result=['cambios'=>0,'iguales'=>0,'mensaje'=>'Hay una nueva Release estable. Busque actualizaciones para comprobar compatibilidad antes de instalar.'];
  else $error='Latest no es posterior a la instalada. No se permite bajar de version.';
 }catch(Throwable $e){$error=$e instanceof RuntimeException?$e->getMessage():'No se pudo consultar GitHub.';}
}
if($_SERVER['REQUEST_METHOD']==='POST'){
 try{
  if($installed===null)fail('No se pudo identificar la version instalada.');
  if(!is_string($_POST['csrf']??null)||!hash_equals($csrf,$_POST['csrf']))fail('Solicitud invalida.');
  $action=$_POST['action']??'';if(!in_array($action,['verify','apply'],true))fail('Accion no valida.');
  $pw=$_POST['root_password']??'';if(!is_string($pw)||!password_verify($pw,$u['password_hash'])){sleep(1);fail('Contraseña ROOT incorrecta.');}
  unset($pw,$_POST['root_password']);$token=$_POST['github_access']??'';if($token===''&&$hasLocal)$token=$localToken;if(!is_string($token)||!preg_match('/^[A-Za-z0-9_]{20,512}$/D',$token))fail('Token GitHub no valido.');unset($_POST['github_access']);
  if($action==='apply'&&(($_POST['confirm']??'')!=='ACTUALIZAR'||($_POST['maintenance']??'')!=='1'))fail('Confirme respaldo y ventana de mantenimiento.');
  if(!function_exists('curl_init')||!class_exists('ZipArchive'))fail('Se requieren cURL y ZIP en PHP.');
  session_write_close();@set_time_limit(180);ignore_user_abort(true);
  if(file_exists($root.'/.setup-in-progress')||is_link($root.'/.setup-in-progress'))fail('Instalacion bloqueada; no reintente.');
  [$release,$catalog]=yz_latest($token);$latestTag=$catalog['tag'];
  if($latestTag===$installed['tag']){
   if($catalog['database']['tag']!==$installed['database_tag'])fail('El esquema del catalogo y el registro instalado son distintos.');
   $result=['cambios'=>0,'iguales'=>0,'mensaje'=>'Ya esta registrada la ultima Release estable: '.$latestTag.'. No hay actualizacion disponible.'];
  }else{
   if(version_compare(yz_version($latestTag),yz_version($installed['tag']),'<='))fail('La Release Latest no es posterior a la instalada. No se permite bajar de version.');
   $spec=yz_route($catalog,$installed['tag'],$installed['database_tag']);
   $updates=$root.'/.yz-updates';if(!is_dir($updates)&&!mkdir($updates,0700))fail('No se pudo crear area privada.');directory($updates);if((fileperms($updates)&0077)!==0)fail('Area privada sin permisos restrictivos.');
   $work=$updates.'/update_'.gmdate('Ymd_His').'_'.bin2hex(random_bytes(6));if(!mkdir($work,0700))fail('No se pudo crear staging.');
   $bytes=yz_asset(YZ_HOSTING_REPO,$release,$spec['asset'],$token,$spec['sha256']);unset($token);$zip=$work.'/parche.zip';if(file_put_contents($zip,$bytes,LOCK_EX)!==strlen($bytes))fail('No se pudo guardar paquete.');unset($bytes);yz_unpack($zip,$work.'/paquete');
   $result=run_update($layout,$work.'/paquete',$action==='apply',$installed,$catalog);
   if($action==='apply')$installed=yz_read_installed($root);
  }
 }catch(Throwable $e){$error=$e instanceof RuntimeException?$e->getMessage():'Error interno; consulte el registro privado.';}finally{unset($token,$localToken,$_POST['github_access'],$_POST['root_password']);if(session_status()===PHP_SESSION_ACTIVE)session_write_close();}
}else{unset($localToken);session_write_close();}
?>
<!doctype html><html lang="es"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Huellero YZ | Actualizar</title><style nonce="<?=esc($nonce)?>">*{box-sizing:border-box}body{margin:0;font:16px system-ui;color:#223048;background:#edf1f6}main{max-width:760px;margin:5vh auto;padding:30px;background:#fff;border-radius:18px;box-shadow:0 10px 40px #18243b12}h1{margin:0;color:#27334e}header{margin-bottom:25px}small{color:#657184}label{display:block;margin:18px 0 8px}input:not([type=checkbox]){width:100%;padding:12px;border:1px solid #c7cfdb;border-radius:8px;font:inherit}button{padding:12px 20px;border-radius:8px;border:1px solid #243754;background:#243754;color:white;font:inherit;cursor:pointer;margin:10px 10px 0 0}button.secondary{background:white;color:#243754}.notice{padding:14px;background:#e8f4eb;border-radius:8px;overflow-wrap:anywhere}.error{background:#fbe8e8}.path{overflow-wrap:anywhere;font-size:.85rem}#busy{display:none;margin:18px 0}#busy.active{display:block}progress{width:100%}a{color:#243754}</style><main><header><small>HUELLERO YZ · UPDATE UNIVERSAL 1.0.0</small><h1>Actualizar hosting</h1><p>Conserva base de datos, configuraciones, usuarios y marcaciones. No ejecuta SQL ni reinstala.</p></header><p class="path">Instalación: <?=esc($root)?><br>Web: <?=esc($web)?></p><p><strong>Versión registrada:</strong> <?=esc($installed['tag']??'Desconocida')?> <br><strong>Última Release estable en GitHub:</strong> <?=esc($latestTag?:'Pendiente de consultar')?></p><p>Consulta dinámica de GitHub. Paquetes verificados por SHA256.</p><?php if($error!==''):?><p class="notice error" role="alert"><?=esc($error)?></p><?php endif;?><?php if($result!==null):?><p class="notice" role="status"><?=esc($result['mensaje'])?><br>Archivos afectados en este paso: <?=esc($result['cambios'])?> · Ya compatibles: <?=esc($result['iguales'])?></p><?php endif;?>
<form method="post" id="f" autocomplete="off"><input type="hidden" name="csrf" value="<?=esc($csrf)?>"><label>Contraseña de la cuenta ROOT</label><input name="root_password" type="password" required autocomplete="current-password"><label>Token temporal GitHub (Contents: Read-only)</label><input name="github_access" type="password" <?= $hasLocal?'':'required'?> autocomplete="off"><?php if($hasLocal):?><small>Se usará la credencial privada de lectura si deja este campo vacío.</small><?php endif;?><label><input type="checkbox" name="maintenance" value="1"> Respaldé la instalación y la base, y detuve las operaciones durante mantenimiento.</label><label>Confirmación para aplicar</label><input name="confirm" placeholder="ACTUALIZAR"><button class="secondary" name="action" value="verify">Buscar actualizaciones</button><button name="action" value="apply">Actualizar hosting</button></form><div id="busy" role="status"><progress></progress><p>Procesando en el servidor. No cierre ni reenvíe la solicitud; el indicador no representa un porcentaje real.</p></div><p><a href="/index.php">Volver al dashboard</a></p><small>Si se pierde la conexión, revise el estado privado antes de reintentar. Puede conservar este acceso ROOT para futuras consultas.</small></main><script nonce="<?=esc($nonce)?>">document.getElementById('f').addEventListener('submit',e=>{if(e.submitter?.value==='apply'&&(!e.target.maintenance.checked||e.target.confirm.value!=='ACTUALIZAR')){e.preventDefault();alert('Confirme el respaldo, mantenimiento y escriba ACTUALIZAR.');return}document.getElementById('busy').classList.add('active');});</script></html>

<?php
$root=getenv('THREETIQ_TEST_ROOT')?:realpath(__DIR__.'/..');$path=rawurldecode(parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH));
$run=function($file)use($root){$_SERVER['SCRIPT_NAME']='/3tiq-admin/'.$file;require $root.'/3tiq-admin/'.$file;};
if(preg_match('~^/3tiq-admin/(?:core\.php|config\.php|(?:site|chrome)\.json|app\.html|login\.html)~',$path)){http_response_code(403);return true;}
if($path==='/3tiq-admin'||$path==='/3tiq-admin/'){$run('index.php');return true;}
if(preg_match('~^/3tiq-admin/(api|index|preview|render|media|data)\.php$~',$path,$m)){$run($m[1].'.php');return true;}
if(preg_match('~^/(?:data|js)/[a-zA-Z0-9_-]+\.json$~',$path)){require_once $root.'/3tiq-admin/core.php';foreach(site_config()['sources']??[] as $p)if('/'.$p['href']===$path){$_GET['file']=$p['href'];$run('data.php');return true;}}
if($path==='/'||preg_match('~\.html$~',$path)){$_GET['page']=$path==='/'?'index.html':ltrim($path,'/');$run('render.php');return true;}
if(preg_match('~\.(png|jpe?g|webp)$~i',$path)){$_GET['asset']=ltrim($path,'/');require_once $root.'/3tiq-admin/core.php';foreach(image_catalog(false) as $i)if($i['id']===$_GET['asset']){$run('media.php');return true;}}
if(str_contains($path,'..')){http_response_code(403);return true;}return false;

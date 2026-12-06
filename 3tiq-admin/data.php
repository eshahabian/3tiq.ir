<?php
require_once __DIR__.'/core.php';
try{$path=$_GET['file']??'';$source=null;foreach(site_config()['sources']??[] as $p)if($p['href']===$path)$source=$p;if(!$source){if(!preg_match('~^(data|js)/[a-zA-Z0-9_-]+\.json$~D',$path)||!is_file(SITE_ROOT.'/'.$path)){http_response_code(404);exit;}header('Content-Type: application/json; charset=utf-8');header('X-Content-Type-Options: nosniff');readfile(SITE_ROOT.'/'.$path);exit;}
header('Content-Type: application/json; charset=utf-8');header('X-Content-Type-Options: nosniff');header('Cache-Control: no-cache');echo json_encode(render_source($source,state()),JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
}catch(Throwable $e){http_response_code(503);echo '{}';}

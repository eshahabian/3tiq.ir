<?php
require_once __DIR__.'/core.php';
try{
 $file=$_GET['page']??'index.html';$page=null;foreach(site_config()['pages'] as $p)if($p['href']===$file)$page=$p;
 if(!$page){http_response_code(404);exit('Page not found');}
 header('Content-Type: text/html; charset=utf-8');header('Cache-Control: no-cache');header('X-Content-Type-Options: nosniff');
 echo render_page($page['id']);
}catch(Throwable $e){
 error_log('ThreeTiq render: '.$e->getMessage());
 $file=$_GET['page']??'index.html';
 $root=realpath(__DIR__.'/..');
 $path=($root && preg_match('~^(?:blog/|peaks/)?[a-zA-Z0-9_-]+\.html$~',$file)) ? realpath($root.DIRECTORY_SEPARATOR.$file) : false;
 $rootNorm=$root ? rtrim(str_replace('\\','/',$root),'/').'/' : '';
 $pathNorm=$path ? str_replace('\\','/',$path) : '';
 if($path && $rootNorm && strpos($pathNorm,$rootNorm)===0 && is_file($path)){
  http_response_code(200);
  header('Content-Type: text/html; charset=utf-8');
  header('Cache-Control: no-cache');
  readfile($path);
  exit;
 }
 http_response_code(503);echo 'سایت موقتاً در دسترس نیست.';
}

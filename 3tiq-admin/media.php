<?php
require_once __DIR__.'/core.php';
try{
 $id=$_GET['asset']??'';$found=false;foreach(image_catalog(false) as $i)if($i['id']===$id){$found=true;break;}
 if(!$found){$real=realpath(SITE_ROOT.'/'.$id);$imageRoot=realpath(SITE_ROOT.'/images');if(!$real||!str_starts_with($real,$imageRoot.DIRECTORY_SEPARATOR)||!preg_match('~\.(png|jpe?g|webp)$~i',$id)){http_response_code(404);exit;}} $s=state();$image=$s['images'][$id]??null;
 $file=$image?data_dir().'/media/'.$image['file']:SITE_ROOT.'/'.$id;
 $types=['png'=>'image/png','jpg'=>'image/jpeg','jpeg'=>'image/jpeg','webp'=>'image/webp'];header('Content-Type: '.($image['mime']??$types[strtolower(pathinfo($id,PATHINFO_EXTENSION))]));header('X-Content-Type-Options: nosniff');header('Cache-Control: no-cache');header('Content-Length: '.filesize($file));readfile($file);
}catch(Throwable $e){
 error_log('ThreeTiq media: '.$e->getMessage());
 $id=$_GET['asset']??'';
 $root=realpath(__DIR__.'/..');
 $path=($root && preg_match('~^(?:images/.+|logo|favicon)\.(?:png|jpe?g|webp)$~i',$id)) ? realpath($root.DIRECTORY_SEPARATOR.$id) : false;
 $rootNorm=$root ? rtrim(str_replace('\\','/',$root),'/').'/' : '';
 $pathNorm=$path ? str_replace('\\','/',$path) : '';
 if($path && $rootNorm && strpos($pathNorm,$rootNorm)===0 && is_file($path)){
  $types=['png'=>'image/png','jpg'=>'image/jpeg','jpeg'=>'image/jpeg','webp'=>'image/webp'];
  http_response_code(200);
  header('Content-Type: '.$types[strtolower(pathinfo($path,PATHINFO_EXTENSION))]);
  header('X-Content-Type-Options: nosniff');
  header('Content-Length: '.filesize($path));
  readfile($path);
  exit;
 }
 http_response_code(500);
}

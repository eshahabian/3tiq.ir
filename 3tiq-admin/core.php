<?php
declare(strict_types=1);
// PHP 7.4 (the live host) has no str_contains / str_starts_with / str_ends_with.
if (!function_exists('str_contains')) {
    function str_contains($haystack, $needle) {
        return $needle === '' || strpos((string)$haystack, (string)$needle) !== false;
    }
}
if (!function_exists('str_starts_with')) {
    function str_starts_with($haystack, $needle) {
        $haystack = (string)$haystack; $needle = (string)$needle;
        return $needle === '' || strncmp($haystack, $needle, strlen($needle)) === 0;
    }
}
if (!function_exists('str_ends_with')) {
    function str_ends_with($haystack, $needle) {
        $haystack = (string)$haystack; $needle = (string)$needle;
        if ($needle === '') return true;
        $len = strlen($needle);
        return substr($haystack, -$len) === $needle;
    }
}
// Runtime data is deliberately outside the public document root and Git checkout.
const SITE_ROOT = __DIR__ . '/..';
function config(): array { static $c; return $c ??= require __DIR__.'/config.php'; }
function data_dir(): string {
    static $dir; if ($dir) return $dir;
    $root=realpath(SITE_ROOT); $public=realpath(($_SERVER['DOCUMENT_ROOT'] ?? '') ?: SITE_ROOT) ?: $root;
    $dir=getenv('THREETIQ_CMS_DATA_DIR') ?: dirname($public).'/.3tiq-cms-'.config()['installation'];
    $candidate=str_replace('\\','/',$dir);$publicPrefix=rtrim(str_replace('\\','/',$public),'/').'/';if(str_starts_with(strtolower($candidate.'/'),strtolower($publicPrefix))||preg_match('~(?:^|/)\.\.(?:/|$)~',$candidate))throw new RuntimeException('Storage must be outside document root');
    if (!is_dir($dir) && !mkdir($dir,0700,true)) throw new RuntimeException('Private storage is not writable');
    $dir=realpath($dir);
    if (!$dir || $dir===$public || str_starts_with(strtolower($dir).DIRECTORY_SEPARATOR,strtolower($public).DIRECTORY_SEPARATOR)) throw new RuntimeException('Storage must be outside document root');
    return $dir;
}
function read_json(string $name,array $default=[]): array { $f=data_dir().'/'.$name.'.json';return is_file($f)?json_decode(file_get_contents($f),true,512,JSON_THROW_ON_ERROR):$default; }
function write_json(string $name,array $value): void {
    $f=data_dir().'/'.$name.'.json'; $tmp=$f.'.'.bin2hex(random_bytes(6)).'.tmp';
    $bytes=json_encode($value,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);if(file_put_contents($tmp,$bytes)!==strlen($bytes)){@unlink($tmp);throw new RuntimeException('Write failed');}
    chmod($tmp,0600);if(!rename($tmp,$f)){@unlink($tmp);throw new RuntimeException('Atomic write failed');}
}
function locked(callable $fn): mixed { $lock=fopen(data_dir().'/write.lock','c');if(!$lock||!flock($lock,LOCK_EX))throw new RuntimeException('Lock failed');try{return $fn();}finally{flock($lock,LOCK_UN);fclose($lock);} }
function initial_state(): array {return ['edits'=>[],'menu'=>[],'images'=>[],'version'=>0];}
function state(): array {return read_json('state',initial_state());}
function commit_state(array $next): void {
    $before=state();$snapshot=$before;unset($snapshot['previous']);$next['previous']=$snapshot;$next['version']=$before['version']+1;write_json('state',$next);
    // Retain images used by the current state and the single undo snapshot.
    $keep=[];foreach([$before,$next] as $s)foreach($s['images'] as $image)$keep[$image['file']]=true;
    foreach(glob(data_dir().'/media/*')?:[] as $file)if(preg_match('~^[a-f0-9]{64}\.(png|jpe?g|webp)$~D',basename($file))&&!isset($keep[basename($file)]))@unlink($file);
}
function site_config(): array {static $s;return $s??=json_decode(file_get_contents(__DIR__.'/site.json'),true,512,JSON_THROW_ON_ERROR);}
function page_config(string $id): array {foreach(array_merge(site_config()['pages'],site_config()['sources']??[]) as $p)if($p['id']===$id)return $p;throw new InvalidArgumentException('صفحه پیدا نشد.');}
function esc(string $s): string {return htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function revision(string $s): string {return hash('sha256',$s);}
function text_scan(string $html,string $page): array {
    $nodes=[['tag'=>'root','path'=>'','counts'=>[],'textCount'=>0,'raw'=>'']];$stack=[0];$fields=[];
    preg_match_all('~<!--[\s\S]*?-->|<![^>]*>|</?[A-Za-z][A-Za-z0-9:-]*(?:"[^"]*"|\x27[^\x27]*\x27|[^\x27">])*>|[^<]+|<~',$html,$matches,PREG_OFFSET_CAPTURE);
    foreach($matches[0] as [$raw,$offset]){
        $parentId=end($stack);$parent=&$nodes[$parentId];
        if(in_array($parent['tag'],['script','style'],true)&&!str_starts_with(strtolower($raw),'</'.$parent['tag']))continue;
        if(str_starts_with($raw,'<!--')||str_starts_with($raw,'<!'))continue;
        if($raw[0]==='<'){
            if(!preg_match('~^<(/?)([\w:-]+)~',$raw,$m))continue;$tag=strtolower($m[2]);
            if($m[1]){for($j=count($stack)-1;$j>0;$j--)if($nodes[$stack[$j]]['tag']===$tag){$nodes[$stack[$j]]['closeStart']=$offset;$stack=array_slice($stack,0,$j);break;}continue;}
            $nth=$parent['counts'][$tag]??0;$parent['counts'][$tag]=$nth+1;
            $node=['tag'=>$tag,'path'=>$parent['path'].'/'.$tag.'['.$nth.']','counts'=>[],'textCount'=>0,'start'=>$offset,'end'=>$offset+strlen($raw),'raw'=>$raw];$nodes[]=$node;$nodeId=count($nodes)-1;
            if(!preg_match('~^(area|base|br|col|embed|hr|img|input|link|meta|param|source|track|wbr)$~',$tag)&&!str_ends_with($raw,'/>'))$stack[]=$nodeId;continue;
        }
        $nth=$parent['textCount']++;$skip=false;$shared=null;$menu=false;$toc=false;
        foreach($stack as $i){$n=$nodes[$i];if(in_array($n['tag'],['head','script','style','noscript','svg'],true)||preg_match('~aria-hidden\s*=\s*["\x27]true~',$n['raw']))$skip=true;if(in_array($n['tag'],['header','footer'],true)&&$shared===null)$shared=$n;if($n['tag']==='nav')$menu=true;if(preg_match('~class=["\x27][^"\x27]*(?:profile-contents|toc|table-of-contents)~',$n['raw']))$toc=true;}
        $value=trim(html_entity_decode($raw,ENT_QUOTES|ENT_HTML5,'UTF-8'));if($skip||!preg_match('~[\p{L}\p{N}]~u',$value))continue;
        $scope=$shared?$shared['tag']:'page';$relative=$shared?substr($parent['path'],strlen($shared['path'])):$parent['path'];
        $key=$shared?'shared:'.$scope.':'.hash('sha256',$value):$page.$relative.'/text['.$nth.']';
        $labels=['h1'=>'عنوان اصلی','h2'=>'عنوان بخش','h3'=>'عنوان فرعی','p'=>'متن','li'=>'گزینهٔ فهرست','a'=>'متن لینک','small'=>'متن کوتاه','strong'=>'متن برجسته','button'=>'متن دکمه'];
        $fields[]=['id'=>$key,'scope'=>$scope,'label'=>$labels[$parent['tag']]??'متن','value'=>$value,'derived'=>$menu||($toc&&$parent['tag']==='a'&&preg_match('~href=["\x27]#~',$parent['raw'])),'menu'=>$menu,'start'=>$offset,'end'=>$offset+strlen($raw),'raw'=>$raw,'parentStart'=>$parent['start'],'parentEnd'=>$parent['end'],'parentPath'=>$relative];
    }
    unset($parent);return ['fields'=>$fields,'nodes'=>$nodes];
}
function patch(string $html,array $replacements): string { $unique=[];foreach($replacements as $r)$unique[$r['start'].':'.$r['end']]=$r;$replacements=array_values($unique);usort($replacements,fn($a,$b)=>$b['start']<=>$a['start']);foreach($replacements as $r)$html=substr($html,0,$r['start']).$r['value'].substr($html,$r['end']);return $html;}
function structure_guard(string $html,string $scope): string {if($scope!=='page'&&preg_match('~<'.$scope.'\b[^>]*>[\s\S]*?</'.$scope.'>~i',$html,$m))$html=$m[0];preg_match_all('~</?[a-z][a-z0-9]*\b[^>]*>~i',$html,$tags);return hash('sha256',implode('',array_map(fn($t)=>preg_replace('~\sdata-i18n(?:-html)?=["\x27][^"\x27]*["\x27]~','',$t),$tags[0])));}
function apply_edits(string $html,string $page,array $edits): string {
    $scan=text_scan($html,$page);$replacements=[];$derived=[];$known=[];
    foreach($scan['fields'] as $f){$known[$f['id']]=true;if($f['derived']||!isset($edits[$f['id']]))continue;$edit=$edits[$f['id']];if($f['scope']==='page'&&isset($edit['guard'])&&$edit['guard']!==structure_guard($html,$f['scope']))continue;if($f['value']!==$edit['original']&&$f['value']!==$edit['value'])continue;
        preg_match('~^\s*~u',$f['raw'],$pre);preg_match('~\s*$~u',$f['raw'],$post);$replacements[]=['start'=>$f['start'],'end'=>$f['end'],'value'=>$pre[0].esc($edit['value']).$post[0]];if(preg_match('~\sdata-i18n(?:-html)?=["\x27][^"\x27]*["\x27]~',$htmlTag=substr($html,$f['parentStart'],$f['parentEnd']-$f['parentStart'])))$replacements[]=['start'=>$f['parentStart'],'end'=>$f['parentEnd'],'value'=>preg_replace('~\sdata-i18n(?:-html)?=["\x27][^"\x27]*["\x27]~','',$htmlTag)];
        foreach($scan['nodes'] as $ancestor)if(isset($ancestor['start'],$ancestor['closeStart'])&&$ancestor['start']<$f['start']&&$ancestor['closeStart']>=$f['end']&&preg_match('~\sdata-i18n(?:-html)?=["\x27][^"\x27]*["\x27]~',$ancestor['raw']))$replacements[]=['start'=>$ancestor['start'],'end'=>$ancestor['end'],'value'=>preg_replace('~\sdata-i18n(?:-html)?=["\x27][^"\x27]*["\x27]~','',$ancestor['raw'])];
        if($f['scope']==='page')$derived[$f['value']]=$edit['value'];
    }
    foreach($scan['fields'] as $f)if($f['derived']&&!$f['menu']&&isset($derived[$f['value']]))$replacements[]=['start'=>$f['start'],'end'=>$f['end'],'value'=>esc($derived[$f['value']])];
    // An emptied text node remains editable even after it disappears from the scanner.
    foreach($edits as $id=>$edit){if(isset($edit['guard'])&&$edit['guard']!==structure_guard($html,$edit['scope']))continue;if(isset($known[$id])||!isset($edit['nodePath'])||$edit['value']==='')continue;if(!str_starts_with($id,$page.'/')&&!str_starts_with($id,'shared:'))continue;
        foreach($scan['nodes'] as $n){$nodeKey=$n['path'];if(str_starts_with($id,'shared:')){$scope=str_starts_with($id,'shared:footer')?'footer':'header';$pos=strpos($nodeKey,'/'.$scope.'[');if($pos===false)continue;$nodeKey=preg_replace('~^/[^/]+~','',substr($nodeKey,$pos));}if($nodeKey!==$edit['nodePath'])continue;$at=($edit['placement']??'tail')==='head'?$n['end']:($n['closeStart']??$n['end']);$replacements[]=['start'=>$at,'end'=>$at,'value'=>esc($edit['value'])];break;}
    }
    return patch($html,$replacements);
}
function menu_group(): string { $id=$_GET['group']??array_key_first(site_config()['menus']);if(!isset(site_config()['menus'][$id]))throw new InvalidArgumentException('منو پیدا نشد.');return $id; }
function menu_items(array $s): array { $group=menu_group();return $s['menu'][$group]??site_config()['menus'][$group]['items']; }
function menu_html(array $items,string $href): string {
 $out='';$depth=0;foreach($items as $index=>$item){$d=min((int)($item['depth']??0),$index===0?0:$depth+1);if($index===0)$out='<ul>';elseif($d>$depth)$out.='<ul class="'.($d===1?'dropdown':'dropdown-sub').'">';else{ $out.='</li>';while($depth>$d){$out.='</ul></li>';$depth--;}}$depth=$d;
 $target=$item['href'];if(!preg_match('~^(https?:|mailto:|tel:)~',$target))$target='/'.$target;
 $next=$items[$index+1]['depth']??0;$class=$next>$d?($d===0?'has-dropdown':'has-dropdown-sub'):'';
 $out.='<li class="'.$class.'"><a href="'.esc($target).'">'.esc($item['label']).'</a>';}
 if($items){$out.='</li>';while($depth-->0)$out.='</ul></li>';$out.='</ul>';}return $out;
}
function source_html(array $p): string {
 $html=file_get_contents(SITE_ROOT.'/'.$p['href']);$chrome=json_decode(file_get_contents(__DIR__.'/chrome.json'),true,512,JSON_THROW_ON_ERROR);
 if(str_contains($html,'js/header-snippet.js')&&!preg_match('~<nav\b~i',$html)){$html=preg_replace('~<header\b[\s\S]*?</header>~i',$chrome['header'],$html,1);$html=str_replace('</body>','<script src="/3tiq-admin/chrome.js?v=1"></script></body>',$html);}
 if(str_contains($html,'js/footer-snippet.js')&&!preg_match('~<footer\b~i',$html))$html=str_replace('</body>',(str_contains($html,'js/peak-chrome.js')?$chrome['peakFooter']:$chrome['footer']).'</body>',$html);
 return $html;
}
function render_page(string $id,?array $s=null): string {
 $s??=state();$p=page_config($id);$html=source_html($p);$original=$html;$html=apply_edits($html,$id,$s['edits']);$headings=[];$oldHeadings=[];preg_match_all('~<h[1-6]\b[^>]*id=["\x27]([^"\x27]+)["\x27][^>]*>([\s\S]*?)</h[1-6]>~i',$original,$old,PREG_SET_ORDER);foreach($old as $h)$oldHeadings[$h[1]]=trim(strip_tags($h[2]));preg_match_all('~<h[1-6]\b[^>]*id=["\x27]([^"\x27]+)["\x27][^>]*>([\s\S]*?)</h[1-6]>~i',$html,$hm,PREG_SET_ORDER);foreach($hm as $h)if(($oldHeadings[$h[1]]??null)!==trim(strip_tags($h[2])))$headings[$h[1]]=trim(strip_tags($h[2]));$html=preg_replace_callback('~(<a\b[^>]*href=["\x27]#([^"\x27]+)["\x27][^>]*>)([^<]*)(</a>)~i',function($m)use($headings){return isset($headings[$m[2]])?$m[1].$headings[$m[2]].$m[4]:$m[0];},$html);
 $index=0;$html=preg_replace_callback('~(<nav\b[^>]*>)([\s\S]*?)(</nav>)~i',function($m)use(&$index,$id,$s,$p){$n=$index++;foreach(site_config()['navs'][$id]??[] as $nav)if($nav['index']===$n&&isset($s['menu'][$nav['group']]))return $m[1].menu_html($s['menu'][$nav['group']],$p['href']).$m[3];return $m[0];},$html);
 return $html;
}
function fields_for(string $html,string $page,array $s): array {
 $source=source_html(page_config($page));$scan=text_scan($source,$page);$fields=[];$seen=[];foreach($scan['fields'] as $f){if($f['derived']||isset($seen[$f['id']]))continue;$seen[$f['id']]=true;$edit=$s['edits'][$f['id']]??null;if($edit&&$f['value']===$edit['original']&&($f['scope']!=='page'||!isset($edit['guard'])||$edit['guard']===structure_guard($source,$f['scope'])))$f['value']=$edit['value'];$fields[]=$f;}return $fields;
}
function image_catalog(bool $withRevision=true): array {
    $found=[];$assets=realpath(SITE_ROOT);
    $collect=function(string $html,string $base,?string $page)use(&$found,$assets){preg_match_all('~(?:src=["\x27]([^"\x27]+)["\x27]|url\(\s*["\x27]?([^\s)\x27";]+))~',$html,$matches,PREG_SET_ORDER|PREG_OFFSET_CAPTURE);foreach($matches as $m){$href=($m[1][0]??'')?:($m[2][0]??'');if(!preg_match('~\.(png|jpe?g|webp)(?:[?#].*)?$~i',$href))continue;$local=preg_split('~[?#]~',$href)[0];if(preg_match('~^https?://3tiq\.ir/~',$local))$local=parse_url($local,PHP_URL_PATH);if(preg_match('~^[a-z]+:|^//~i',$local))continue;$file=realpath(($local[0]==='/'?SITE_ROOT:$base).'/'.ltrim($local,'/'));if(!$file||!str_starts_with($file,$assets.DIRECTORY_SEPARATOR))continue;$id=str_replace(DIRECTORY_SEPARATOR,'/',substr($file,strlen($assets)+1));$label=basename($file);if(($m[1][0]??'')!==''){$start=strrpos(substr($html,0,$m[0][1]),'<');$tag=substr($html,$start,strpos($html,'>',$m[0][1])-$start+1);if(preg_match('~\balt=["\x27]([^"\x27]+)~',$tag,$alt))$label=html_entity_decode($alt[1],ENT_QUOTES|ENT_HTML5,'UTF-8');}if(!isset($found[$id]))$found[$id]=['id'=>$id,'label'=>$label,'pages'=>[]];if($page&&!in_array($page,$found[$id]['pages'],true))$found[$id]['pages'][]=$page;}};
    foreach(site_config()['pages'] as $p)$collect(file_get_contents(SITE_ROOT.'/'.$p['href']),dirname(SITE_ROOT.'/'.$p['href']),$p['id']);
    foreach(glob(SITE_ROOT.'/css/*.css') as $file)$collect(file_get_contents($file),dirname($file),null);foreach(array_merge(glob(SITE_ROOT.'/js/*.js')?:[],glob(SITE_ROOT.'/js/*.json')?:[],glob(SITE_ROOT.'/data/*.json')?:[]) as $file){$raw=file_get_contents($file);preg_match_all('~["\x27](/?images/[^"\x27<>$]+\.(?:png|jpe?g|webp))["\x27]~i',$raw,$refs);foreach($refs[1] as $ref){$usage=null;foreach(site_config()['sources']??[] as $source)if(realpath(SITE_ROOT.'/'.$source['href'])===realpath($file))$usage=$source['preview'];$collect('<img src="'.esc($ref).'">',SITE_ROOT,$usage);}}
    $s=state();foreach($found as $id=>&$item){$file=isset($s['images'][$id])?data_dir().'/media/'.$s['images'][$id]['file']:SITE_ROOT.'/'.$id;if($withRevision)$item['revision']=hash_file('sha256',$file);$item['url']=site_base().'/3tiq-admin/media.php?asset='.rawurlencode($id);$size=@getimagesize($file);$item['width']=$size[0]??0;$item['height']=$size[1]??0;}unset($item);return array_values($found);
}
function site_base(): string {return rtrim(str_replace('\\','/',dirname(dirname($_SERVER['SCRIPT_NAME']))),'/');}
function is_local(): bool {return in_array($_SERVER['REMOTE_ADDR']??'',['127.0.0.1','::1'],true)&&in_array(explode(':',$_SERVER['HTTP_HOST']??'')[0],['127.0.0.1','localhost'],true);}
function https(): bool {return (!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off')||($_SERVER['SERVER_PORT']??'')==='443';}
function session_boot(): void {
    if(PHP_SAPI==='cli')return;
    if(!https()&&!is_local()){http_response_code(403);exit('برای ورود به پنل، سایت را با HTTPS باز کنید.');}
    ini_set('session.use_strict_mode','1');ini_set('session.use_only_cookies','1');ini_set('session.use_trans_sid','0');
    if(!is_dir(data_dir().'/sessions'))mkdir(data_dir().'/sessions',0700);session_save_path(data_dir().'/sessions');session_name('THREETIQ_'.config()['installation']);session_set_cookie_params(['lifetime'=>0,'path'=>site_base().'/3tiq-admin/','secure'=>https(),'httponly'=>true,'samesite'=>'Strict']);session_start();
    if(isset($_SESSION['last'])&&(time()-$_SESSION['last']>1800||time()-($_SESSION['created']??0)>28800))$_SESSION=[];
    $_SESSION['last']=time();$_SESSION['created']??=time();$_SESSION['csrf']??=bin2hex(random_bytes(32));
}
function current_user(): ?array {$id=$_SESSION['uid']??null;if(!$id)return null;$users=read_json('users');$u=$users[$id]??null;return $u&&$u['active']&&($u['version']??0)===($_SESSION['uv']??-1)?$u+['id'=>$id]:null;}
function public_user(array $u): array {return array_intersect_key($u,array_flip(['id','username','role','active','mustChange']));}
function api_json(int $status,array $data): never {http_response_code($status);header('Content-Type: application/json; charset=utf-8');echo json_encode($data,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);exit;}
function audit(string $action): void {$events=read_json('audit');$events[]=['time'=>gmdate('c'),'user'=>current_user()['username']??'setup','action'=>$action];write_json('audit',array_slice($events,-300));}

function source_json(array $p): array {return json_decode(file_get_contents(SITE_ROOT.'/'.$p['href']),true,512,JSON_THROW_ON_ERROR);}
function source_fields(array $p,array $s): array {
 $fields=[];$walk=function($value,array $path)use(&$walk,&$fields,$p,$s){if(is_array($value)){foreach($value as $key=>$child)$walk($child,array_merge($path,[$key]));return;}if(!is_string($value)||!preg_match('~[\x{0600}-\x{06FF}]~u',$value)||str_contains($value,'<')||preg_match('~^(?:https?:|images/)~',$value))return;$id='data:'.$p['id'].':'.json_encode($path,JSON_UNESCAPED_UNICODE);$e=$s['dataEdits'][$id]??null;$fields[]=['id'=>$id,'scope'=>'page','label'=>implode(' / ',array_map('strval',$path)),'value'=>$e&&($e['sourceHash']??'')===hash_file('sha256',SITE_ROOT.'/'.$p['href'])&&$e['original']===$value?$e['value']:$value,'original'=>$value,'path'=>$path];};$walk(source_json($p),[]);return $fields;
}
function source_revision(array $p,array $s): string {return revision(file_get_contents(SITE_ROOT.'/'.$p['href']).json_encode($s['dataEdits']??[]));}
function render_source(array $p,array $s): array {$json=source_json($p);foreach(source_fields($p,$s) as $f){if($f['value']===$f['original'])continue;$node=&$json;foreach($f['path'] as $key)$node=&$node[$key];$node=esc($f['value']);unset($node);}return $json;}

<?php
// Standalone smoke test (no WordPress): php tests/smoke/search.php
define('ABSPATH','x');
function untrailingslashit($s){return rtrim($s,'/');}
function is_wp_error($x){return false;}
function wp_json_encode($x){return json_encode($x,JSON_UNESCAPED_UNICODE);}
$GLOBALS['req']=[];
function wp_remote_request($u,$a){ $GLOBALS['req'][]=[$u,$a]; return ['code'=>200,'body'=>$GLOBALS['resp']];}
function wp_remote_retrieve_body($r){return $r['body'];}
function wp_remote_retrieve_response_code($r){return $r['code'];}
$d=dirname(__DIR__,2).'/src/Search/';
require $d.'TextNormalizer.php'; require $d.'Adapters/SearchAdapter.php'; require $d.'Adapters/AbstractAdapter.php';
foreach(['Meilisearch','Typesense','OpenSearch'] as $c) require $d."Adapters/$c.php";
use WubEngine\Search\TextNormalizer as N; use WubEngine\Search\Adapters as A;
function eq($a,$b,$m){echo ($a===$b?'PASS':'FAIL')." $m\n"; if($a!==$b){var_dump($a,$b);exit(1);}}
eq(N::normalize("  ৫০০  টাকা\u{200D}  Shirt "),"500 টাকা shirt","normalize digits/zwj/case/space");
eq(N::normalize("র\u{200D}্য"),N::normalize("র্য"),"zwj variants match");
$GLOBALS['resp']='{"hits":[{"id":7},{"id":3}]}';
$m=new A\Meilisearch('http://h:7700/','wub',['key'=>'k']);
eq($m->search_ids('shirt',6),[7,3],'meili ids');
eq($GLOBALS['req'][0][0],'http://h:7700/indexes/wub/search','meili url');
eq($GLOBALS['req'][0][1]['headers']['Authorization'],'Bearer k','meili auth');
$hybrid=new A\Meilisearch('http://h:7700','wub',['embedder'=>'shop','semantic_ratio'=>'2']);
$GLOBALS['resp']='{"hits":[{"id":7}]}';
eq($hybrid->search_ids('skin',6),[7],'hybrid ids');
eq(json_decode(end($GLOBALS['req'])[1]['body'],true)['hybrid'],['embedder'=>'shop','semanticRatio'=>1],'bounded ratio');
eq($hybrid->similar(9,3),[7],'similar ids');
eq(end($GLOBALS['req'])[0],'http://h:7700/indexes/wub/similar','similar endpoint');
eq($m->similar(9,3),null,'embedding disabled');
$GLOBALS['resp']='{"hits":[{"document":{"id":"12"}}]}';
$t=new A\Typesense('http://h:8108','wub',['key'=>'k']);
eq($t->search_ids('a b',6),[12],'typesense ids');
eq(end($GLOBALS['req'])[0],'http://h:8108/collections/wub/documents/search?q=a%20b&query_by=title%2Csku%2Csearch_text&per_page=6&include_fields=id','typesense url');
$GLOBALS['resp']='{"hits":{"hits":[{"_id":"9"}]}}';
$o=new A\OpenSearch('http://h:9200','wub',['username'=>'u','password'=>'p']);
eq($o->search_ids('x',6),[9],'opensearch ids');
eq(end($GLOBALS['req'])[1]['headers']['Authorization'],'Basic '.base64_encode('u:p'),'os basic');
$GLOBALS['resp']='{"errors":false}';
eq($o->upsert([['id'=>5,'title'=>'t','sku'=>'','search_text'=>'t']]),true,'os bulk ok');
eq(end($GLOBALS['req'])[1]['body'],"{\"index\":{\"_id\":\"5\"}}\n{\"title\":\"t\",\"sku\":\"\",\"search_text\":\"t\"}\n",'os ndjson');
$GLOBALS['resp']="{\"success\":true}\n{\"success\":false,\"error\":\"x\"}";
eq($t->upsert([['id'=>1,'title'=>'a','sku'=>'','search_text'=>'a']]),false,'typesense partial failure detected');
$GLOBALS['resp']='not json';
eq($m->search_ids('x',6),null,'bad body returns null for fallback');

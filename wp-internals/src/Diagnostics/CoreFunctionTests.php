<?php
namespace UIBMS\WPInternals\Diagnostics;

if (!defined('ABSPATH')) { exit; }
require_once __DIR__.'/Engine.php';
require_once __DIR__.'/CoreReportStore.php';

/** Fixed synthetic native operations; no arbitrary invocation or rendering. */
final class CoreFunctionCheck implements Check
{
    const LOCAL=array('function.json','function.serialization','function.text_html','function.blocks','function.shortcode','function.url_date','function.metadata');
    const CACHE='function.cache';
    const MEDIA='function.media';
    private $id;
    public function __construct(string $id)
    {
        if(!in_array($id,array_merge(self::LOCAL,array(self::CACHE,self::MEDIA)),true))throw new \InvalidArgumentException('Unknown function test');
        $this->id=$id;
    }
    public function id(): string {return $this->id;}
    public function available(): bool
    {
        $required=array(
            'function.json'=>array('wp_json_encode','json_decode'),
            'function.serialization'=>array('maybe_serialize','maybe_unserialize'),
            'function.text_html'=>array('sanitize_text_field','esc_html','wp_kses','wp_check_invalid_utf8'),
            'function.blocks'=>array('parse_blocks','serialize_blocks'),
            'function.shortcode'=>array('shortcode_parse_atts'),
            'function.url_date'=>array('wp_parse_url','add_query_arg','wp_date'),
            'function.metadata'=>array('get_option','get_post_type_object','post_type_supports'),
            self::CACHE=>array('wp_cache_add','wp_cache_get','wp_cache_delete','wp_using_ext_object_cache'),
            self::MEDIA=>array('wp_get_image_editor','wp_image_editor_supports','is_wp_error','getimagesize')
        );
        foreach($required[$this->id] as $fn)if(!function_exists($fn))return false;
        return true;
    }
    private function result(string $status,string $code,array $evidence,int $started): Finding
    {
        $evidence['duration_ms']=round(min(60000,max(0,(hrtime(true)-$started)/1000000)),3);
        return new Finding($this->id,$status,$code,'wordpress_function_test','site',
            in_array($status,array('healthy','warning','information'),true)?'limited':'unknown',$evidence);
    }
    private function roundTrip(bool $ok,int $start): Finding
    {return $this->result($ok?'healthy':'warning',$ok?'function_test_observed':'function_test_mismatch',array('matched'=>$ok),$start);}
    public function run(): Finding
    {
        $start=hrtime(true);
        $fixture=array('n'=>7,'text'=>"UIBMS \xc3\xa9",'flag'=>true,'items'=>array(0,null,false));
        switch($this->id){
            case 'function.json':
                $encoded=wp_json_encode($fixture);
                return $this->roundTrip(is_string($encoded)&&strlen($encoded)<=512&&json_decode($encoded,true,8)===$fixture&&json_last_error()===JSON_ERROR_NONE,$start);
            case 'function.serialization':
                $encoded=maybe_serialize($fixture);
                // Deserialize only the exact serialization of our fixed array.
                return $this->roundTrip(is_string($encoded)&&strlen($encoded)<=512&&$encoded===serialize($fixture)&&maybe_unserialize($encoded)===$fixture,$start);
            case 'function.text_html':
                $plain="UIBMS \xc3\xa9";
                $escaped=esc_html('A < B & C');
                $clean=wp_kses('<p><strong>Test</strong><span onclick="x">safe</span></p>',array('p'=>array(),'strong'=>array(),'span'=>array()));
                $ok=wp_check_invalid_utf8($plain)===$plain&&sanitize_text_field("  <b>".$plain."</b>\n value  ")===$plain.' value'
                    &&$escaped==='A &lt; B &amp; C'&&$clean==='<p><strong>Test</strong><span>safe</span></p>';
                return $this->roundTrip($ok,$start);
            case 'function.blocks':
                $html="<!-- wp:paragraph -->\n<p>Test</p>\n<!-- /wp:paragraph --><!-- wp:heading {\"level\":3} -->\n<h3>Title</h3>\n<!-- /wp:heading -->";
                $blocks=parse_blocks($html);
                if(!is_array($blocks)||count($blocks)!==2)return $this->roundTrip(false,$start);
                if(($blocks[0]['blockName']??null)!=='core/paragraph'||($blocks[1]['blockName']??null)!=='core/heading'||($blocks[1]['attrs']['level']??null)!==3)return $this->roundTrip(false,$start);
                $serialized=serialize_blocks($blocks);
                return $this->roundTrip(is_string($serialized)&&strlen($serialized)<=2048&&parse_blocks($serialized)===$blocks,$start);
            case 'function.shortcode':
                $atts=shortcode_parse_atts('name="alpha" count="2" enabled="yes"');
                return $this->roundTrip($atts===array('name'=>'alpha','count'=>'2','enabled'=>'yes'),$start);
            case 'function.url_date':
                $url='https://example.invalid/path?x=1';
                $parts=wp_parse_url($url);
                $new=add_query_arg('sample','2',$url);
                $ok=is_array($parts)&&($parts['scheme']??null)==='https'&&($parts['host']??null)==='example.invalid'
                    &&($parts['path']??null)==='/path'&&($parts['query']??null)==='x=1'
                    &&$new==='https://example.invalid/path?x=1&sample=2'
                    &&wp_date('Y-m-d H:i:s',946684800,new \DateTimeZone('UTC'))==='2000-01-01 00:00:00';
                return $this->roundTrip($ok,$start);
            case 'function.metadata':
                $option=get_option('blog_public',null);
                $known=in_array($option,array(0,1,'0','1',false,true),true);
                $type=get_post_type_object('post');
                $registered=is_object($type)&&isset($type->name)&&$type->name==='post';
                $support=post_type_supports('post','title');
                return $this->result($known&&$registered&&is_bool($support)?'information':'not_verified',
                    $known&&$registered&&is_bool($support)?'function_test_metadata_observed':'function_test_metadata_unverified',
                    array('option_shape_known'=>$known,'post_type_registered'=>$registered,'title_support_observed'=>is_bool($support)),$start);
            case self::CACHE:return $this->cache($start);
            case self::MEDIA:return $this->media($start);
        }
        throw new \LogicException('Unreachable function test');
    }
    private function cache(int $start): Finding
    {
        $group='uibms_wpi_function_probe';$key='probe_'.bin2hex(random_bytes(16));
        $value=array('probe'=>7,'flag'=>true);
        $added=false;$matched=false;$read=false;$clean=false;$error=false;
        $external=(bool)wp_using_ext_object_cache();
        try{
            $added=wp_cache_add($key,$value,$group,60)===true;
            if($added){
                $found=false;$got=wp_cache_get($key,$group,false,$found);
                $read=true;$matched=$found===true&&$got===$value;
            }
        }catch(\Throwable $e){$error=true;}
        finally{
            // Never delete a key unless this request confirmed ownership by add().
            if($added){
                try{
                    $deleted=wp_cache_delete($key,$group)===true;
                    $found=false;wp_cache_get($key,$group,false,$found);
                    $clean=$deleted&&$found===false;
                }catch(\Throwable $e){$clean=false;}
            }
        }
        $e=array('external_cache'=>$external,'add_confirmed'=>$added,'read_observed'=>$read,'matched'=>$matched);
        if($added)$e['cleanup_verified']=$clean;
        if($added&&!$clean)return $this->result('warning','function_test_cleanup_unverified',$e,$start);
        if(!$added||$error||!$read)return $this->result('not_verified','function_test_cache_unverified',$e,$start);
        return $this->result($matched?'healthy':'warning',$matched?'function_test_observed':'function_test_mismatch',$e,$start);
    }
    private function media(int $start): Finding
    {
        $file=dirname(__DIR__,2).'/assets/fixtures/function-probe.png';
        if(is_link($file)||!is_file($file)||!is_readable($file)||filesize($file)>4096)
            return $this->result('not_verified','function_test_fixture_unverified',array(),$start);
        $size=@getimagesize($file);
        if(!is_array($size)||$size[0]!==16||$size[1]!==16||($size['mime']??'')!=='image/png')
            return $this->result('not_verified','function_test_fixture_unverified',array(),$start);
        if(!wp_image_editor_supports(array('mime_type'=>'image/png')))
            return $this->result('restricted','function_test_editor_unavailable',array(),$start);
        $editor=wp_get_image_editor($file);
        if(is_wp_error($editor)||!is_object($editor))
            return $this->result('not_verified','function_test_editor_unverified',array(),$start);
        try{
            $before=$editor->get_size();
            if(($before['width']??null)!==16||($before['height']??null)!==16)return $this->roundTrip(false,$start);
            $res=$editor->resize(8,8,false);
            if(is_wp_error($res)||$res!==true)return $this->result('not_verified','function_test_resize_unverified',array('decoded'=>true),$start);
            $after=$editor->get_size();$ok=($after['width']??null)===8&&($after['height']??null)===8;
            return $this->result($ok?'healthy':'warning',$ok?'function_test_observed':'function_test_mismatch',array('decoded'=>true,'matched'=>$ok),$start);
        }finally{unset($editor);}
    }
}

/** Explicit, independent native tests and bounded private report slots. */
final class CoreFunctionTests
{
    const GROUPS=array('core_audit_function_tests'=>'function_latest','core_audit_cache_test'=>'function_cache','core_audit_media_test'=>'function_media');
    const CODES=array('function_test_observed','function_test_mismatch','function_test_metadata_observed','function_test_metadata_unverified','function_test_cache_unverified','function_test_cleanup_unverified','function_test_fixture_unverified','function_test_editor_unavailable','function_test_editor_unverified','function_test_resize_unverified','budget_exhausted','prerequisite_unavailable','check_failed');
    const EVIDENCE=array('duration_ms','matched','option_shape_known','post_type_registered','title_support_observed','external_cache','add_confirmed','read_observed','cleanup_verified','decoded','budget_exceeded');
    public static function allowed(): bool {return current_user_can('manage_options')&&(!is_multisite()||is_super_admin());}
    private static function ids(string $slot): array
    {
        if($slot==='function_cache')return array(CoreFunctionCheck::CACHE);
        if($slot==='function_media')return array(CoreFunctionCheck::MEDIA);
        if(in_array($slot,array('function_latest','function_usable'),true))return CoreFunctionCheck::LOCAL;
        throw new \InvalidArgumentException('Unknown function report');
    }
    private static function complete(array $rows): bool
    {
        foreach($rows as $row)if(!in_array($row['status'],array('healthy','information','warning'),true))return false;
        return true;
    }
    public static function validate(string $slot,?array $report): ?array
    {
        try{
            $ids=self::ids($slot);
            if(!is_array($report)||($report['format']??null)!==1||!is_bool($report['complete']??null)||!is_array($report['results']??null)||array_keys($report['results'])!==range(0,count($ids)-1))return null;
            $rows=array();
            foreach($report['results'] as $i=>$row){
                if(!is_array($row))return null;
                $data=Finding::fromRow($row)->data();
                if($data['check_id']!==$ids[$i]||!in_array($data['code'],self::CODES,true)||!in_array($data['source'],array('engine','wordpress_function_test'),true)||$data['scope']!=='site')return null;
                $ev=json_decode($data['evidence'],true);
                if(array_diff(array_keys($ev),self::EVIDENCE))return null;
                foreach($ev as $k=>$v)if($k==='duration_ms'?(!is_numeric($v)||$v<0||$v>60000):!is_bool($v))return null;
                $rows[]=$data;
            }
            if(self::complete($rows)!==$report['complete'])return null;
            if($slot==='function_usable'&&!$report['complete'])return null;
            return array('format'=>1,'complete'=>$report['complete'],'checked_at'=>$rows[count($rows)-1]['measured_at'],'results'=>$rows);
        }catch(\Throwable $e){return null;}
    }
    public static function read(): array
    {
        if(!self::allowed())return array();
        try{
            global $wpdb;$store=new CoreReportStore($wpdb,false,true);$out=array();
            foreach(CoreReportStore::FUNCTION_KEYS as $slot)$out[$slot]=self::validate($slot,$store->get($slot));
            return $out;
        }catch(\Throwable $e){return array();}
    }
    /** Preserve cleanup warning even if the cooperative budget was exceeded. */
    private static function probe(CoreFunctionCheck $check,$db): Finding
    {
        $start=hrtime(true);$queries=(int)$db->num_queries;$memory=memory_get_usage();
        try{$f=$check->available()?$check->run():new Finding($check->id(),'restricted','prerequisite_unavailable','engine','site','unknown',array());}
        catch(\Throwable $e){$f=new Finding($check->id(),'not_verified','check_failed','engine','site','unknown',array());}
        $media=$check->id()===CoreFunctionCheck::MEDIA;
        if((hrtime(true)-$start)/1000000>=($media?2000:500)||(int)$db->num_queries-$queries>=20||memory_get_usage()-$memory>=($media?8388608:1048576)){
            $d=$f->data();$e=json_decode($d['evidence'],true);$e['budget_exceeded']=true;
            return new Finding($check->id(),$d['code']==='function_test_cleanup_unverified'?'warning':'not_verified',
                $d['code']==='function_test_cleanup_unverified'?$d['code']:'budget_exhausted','wordpress_function_test','site','unknown',$e);
        }
        return $f;
    }
    public static function run(string $action): string
    {
        if(!self::allowed()||!isset(self::GROUPS[$action]))return 'restricted';
        try{
            global $wpdb;$slot=self::GROUPS[$action];
            return (new CoreReportStore($wpdb,false,true))->exclusive(static function(CoreReportStore $store)use($wpdb,$slot){
                $ids=self::ids($slot);$rows=array();
                if($slot==='function_latest'){
                    $registry=new Registry();
                    foreach($ids as $id)$registry->add(new CoreFunctionCheck($id));
                    foreach(Runner::execute($registry,$ids,static function()use($wpdb){return $wpdb->num_queries;}) as $finding)$rows[]=$finding->data();
                }else $rows[]=self::probe(new CoreFunctionCheck($ids[0]),$wpdb)->data();
                $report=self::validate($slot,array('format'=>1,'complete'=>self::complete($rows),'results'=>$rows));
                if($report===null)return 'restricted';
                $store->put($slot,$report);
                if($slot==='function_latest'&&$report['complete'])$store->put('function_usable',$report);
                return 'saved';
            });
        }catch(\Throwable $e){return 'restricted';}
    }
}

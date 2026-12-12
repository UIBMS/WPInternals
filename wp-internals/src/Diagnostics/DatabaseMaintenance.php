<?php
namespace UIBMS\WPInternals\Diagnostics;
if(!defined('ABSPATH'))exit;

/** POL-06. Site-local, explicit maintenance. Never invoked on frontend or GET.
 * Preview IDs and hashes only; no row values, raw SQL or DB errors in storage/UI.
 * Native content deletion can run WordPress/plugin hooks. External backup and
 * a quiet maintenance window are required; neither is represented as verified. */
final class DatabaseMaintenance
{
    const PLAN='uibms_wpi_db_maintenance_plan';
    const AUDIT='uibms_wpi_db_maintenance_history';
    const WINDOW=128;
    const BATCH=8;
    const DETAIL_CAP=24;
    const TTL=300;
    const MAX_TABLE_BYTES=33554432;
    const MAX_VALUE_BYTES=1048576;
    const MAX_DEPENDENTS=32;
    const TABLES=array('posts','comments','links','options','postmeta','terms','term_taxonomy','term_relationships','termmeta','commentmeta');
    const CLEAN=array('transients','spam','trash_comments','auto_drafts','trash_posts','revisions','autosaves','orphan_postmeta','orphan_commentmeta','orphan_termmeta','orphan_relationships');
    const MAINT=array('check','analyze','optimize','repair');
    private $db;
    private $prefix;
    private $lock;
    private $deadline;
    public static function permitted(): bool
    {
        return PHP_INT_SIZE>=8&&current_user_can('manage_options')&&current_user_can('view_site_health_checks')&&!is_multisite();
    }
    public function __construct($db)
    {
        if(!self::permitted()||!is_object($db)||get_class($db)!=='wpdb'||(defined('WP_CONTENT_DIR')&&is_file(WP_CONTENT_DIR.'/db.php')))
            throw new \RuntimeException('restricted');
        $prefix=$db->prefix??null;
        if(!is_string($prefix)||!preg_match('/\A[A-Za-z0-9_]+\z/D',$prefix))throw new \RuntimeException('restricted');
        foreach(self::TABLES as $t)if(($db->$t??null)!==$prefix.$t||strlen($prefix.$t)>64)throw new \RuntimeException('restricted');
        if(!empty($GLOBALS['_wp_suspend_cache_invalidation']))throw new \RuntimeException('restricted');
        $this->db=$db;$this->prefix=$prefix;
        $this->lock='wpi_db_'.substr(hash('sha256',(defined('DB_NAME')?DB_NAME:'')."\0".$prefix),0,56);
    }
    private function table(string $key): string
    {
        if(!in_array($key,self::TABLES,true))throw new \RuntimeException('restricted');
        return chr(96).$this->prefix.$key.chr(96);
    }
    private function query(string $sql,array $args=array()): array
    {
        $r=$this->db->get_results($args?$this->db->prepare($sql,$args):$sql,ARRAY_A);
        if(!is_array($r)||$this->db->last_error!=='')throw new \RuntimeException('unavailable');
        return $r;
    }
    private function scalar(string $sql,array $args=array())
    {
        $r=$this->db->get_var($args?$this->db->prepare($sql,$args):$sql);
        if($this->db->last_error!=='')throw new \RuntimeException('unavailable');
        return $r;
    }
    private function change(string $sql,array $args=array()): int
    {
        $r=$this->db->query($args?$this->db->prepare($sql,$args):$sql);
        if(!is_int($r)||$this->db->last_error!=='')throw new \RuntimeException('unavailable');
        return $r;
    }
    public static function id($v): ?int
    {
        if(!(is_string($v)||is_int($v))||!preg_match('/\A[0-9]{1,15}\z/D',(string)$v))return null;
        return (int)$v;
    }
    public static function selection(array $input): array
    {
        $op=$input['operation']??null;$table=$input['table']??'posts';
        $keep=self::id($input['keep']??'5');$cursor=$input['cursor']??'0:0';
        if(!is_string($op)||!in_array($op,array_merge(self::CLEAN,self::MAINT),true)
            ||!is_string($table)||!in_array($table,self::TABLES,true)||$keep===null||$keep<1||$keep>50
            ||!is_string($cursor)||!preg_match('/\A[0-9]{1,15}:[0-9]{1,15}\z/D',$cursor))
            throw new \RuntimeException('invalid');
        if($op!=='orphan_relationships'&&substr($cursor,strpos($cursor,':')+1)!=='0')throw new \RuntimeException('invalid');
        return array('operation'=>$op,'table'=>$table,'keep'=>$keep,'cursor'=>$cursor);
    }
    private static function decoded($raw): ?array
    {
        if(!is_string($raw)||strlen($raw)>32768)return null;
        $r=json_decode($raw,true,24);return is_array($r)?$r:null;
    }
    private function rawOption(string $name)
    {
        return $this->scalar('SELECT option_value FROM '.$this->table('options').' WHERE option_name=%s LIMIT 1',array($name));
    }
    private function store(string $name,array $value): void
    {
        $raw=wp_json_encode($value);
        if(!is_string($raw)||strlen($raw)>32768)throw new \RuntimeException('storage');
        update_option($name,$raw,false);
        if($this->rawOption($name)!==$raw)throw new \RuntimeException('storage');
    }
    private function clearOptionCache(string $name): void
    {
        wp_cache_delete($name,'options');wp_cache_delete('notoptions','options');wp_cache_delete('alloptions','options');
    }
    private function consume(string $raw): void
    {
        // Compare/delete exact durable value, not a transient cache or reusable nonce.
        if($this->change('DELETE FROM '.$this->table('options').' WHERE option_name=%s AND BINARY option_value=%s',array(self::PLAN,$raw))!==1)
            throw new \RuntimeException('stale');
        $this->clearOptionCache(self::PLAN);
    }
    private function locked(callable $fn): array
    {
        if(!self::permitted())throw new \RuntimeException('restricted');
        $old=$this->db->suppress_errors(true);$held=false;
        try{
            if((string)$this->scalar('SELECT GET_LOCK(%s,0)',array($this->lock))!=='1')throw new \RuntimeException('busy');
            $held=true;$this->deadline=microtime(true)+5;
            return $fn();
        }finally{
            if($held){try{$this->scalar('SELECT RELEASE_LOCK(%s)',array($this->lock));}catch(\Throwable $e){}}
            $this->db->suppress_errors($old);
        }
    }
    private function guard(): void
    {
        if(microtime(true)>$this->deadline)throw new \RuntimeException('budget');
        if((string)$this->scalar('SELECT IS_USED_LOCK(%s)=CONNECTION_ID()',array($this->lock))!=='1')throw new \RuntimeException('busy');
    }
    private static function validPlan($r): bool
    {
        return is_array($r)&&is_string($r['token']??null)&&preg_match('/\A[a-f0-9]{48}\z/D',$r['token'])
            &&is_int($r['user']??null)&&is_int($r['at']??null)&&is_array($r['selection']??null)
            &&is_array($r['items']??null)&&count($r['items'])<=self::BATCH&&is_int($r['scanned']??null)
            &&is_string($r['next']??null);
    }
    public static function viewPlan(): ?array
    {
        if(!self::permitted()||!function_exists('get_option')||!function_exists('get_current_user_id'))return null;
        $p=self::decoded(get_option(self::PLAN,false));
        return self::validPlan($p)&&$p['user']===get_current_user_id()&&$p['at']<=time()&&time()-$p['at']<=self::TTL?$p:null;
    }
    public static function history(): array
    {
        if(!self::permitted()||!function_exists('get_option'))return array();
        $rows=self::decoded(get_option(self::AUDIT,false));return self::cleanHistory($rows);
    }
    private static function cleanHistory($rows): array
    {
        $out=array();
        if(!is_array($rows))return $out;
        foreach(array_slice($rows,-20) as $r){
            if(!is_array($r)||!is_string($r['token']??null)||!preg_match('/\A[a-f0-9]{48}\z/D',$r['token'])
                ||!in_array($r['operation']??null,array_merge(self::CLEAN,self::MAINT),true)
                ||!in_array($r['state']??null,array('started','completed','partial','unconfirmed','attention'),true)
                ||!is_int($r['at']??null)||!is_int($r['requested']??null)||!is_int($r['done']??null)
                ||$r['requested']<1||$r['requested']>self::BATCH||$r['done']<0||$r['done']>$r['requested'])continue;
            $out[]=array('token'=>$r['token'],'operation'=>$r['operation'],'state'=>$r['state'],'at'=>$r['at'],
                'requested'=>$r['requested'],'done'=>$r['done'],'table'=>in_array($r['table']??null,self::TABLES,true)?$r['table']:'',
                'corruption'=>($r['corruption']??false)===true,'before'=>self::id($r['before']??null),'after'=>self::id($r['after']??null),
                'signature'=>is_string($r['signature']??null)&&preg_match('/\A[a-f0-9]{64}\z/D',$r['signature'])?$r['signature']:'',
                'user'=>self::id($r['user']??null),'keep'=>self::id($r['keep']??null),
                'next'=>is_string($r['next']??null)&&preg_match('/\A[0-9]{1,15}:[0-9]{1,15}\z/D',$r['next'])?$r['next']:'',
                'targets'=>self::auditTargets($r['targets']??array()));
        }
        return $out;
    }
    private static function auditTargets($targets): array
    {
        if(!is_array($targets)||count($targets)>self::BATCH)return array();
        $out=array();
        foreach($targets as $id){if(!is_string($id)||!preg_match('/\A[0-9]{1,15}:[0-9]{1,15}\z/D',$id))return array();$out[]=$id;}
        return $out;
    }
    private function record(array $r): void
    {
        $raw=$this->rawOption(self::AUDIT);$decoded=self::decoded($raw);
        if($raw!==null&&($decoded===null||count($decoded)>20))throw new \RuntimeException('storage');
        $rows=self::cleanHistory($decoded);
        if($decoded!==null&&count($rows)!==count($decoded))throw new \RuntimeException('storage');
        $rows=array_values(array_filter($rows,static function($x)use($r){return $x['token']!==$r['token'];}));
        $rows[]=$r;$this->store(self::AUDIT,array_slice($rows,-20));
    }
    private static function postOperation(string $op): bool
    {return in_array($op,array('auto_drafts','trash_posts','revisions','autosaves'),true);}
    private static function commentOperation(string $op): bool
    {return in_array($op,array('spam','trash_comments'),true);}
    private static function metaOperation(string $op): ?array
    {
        return array('orphan_postmeta'=>array('postmeta','meta_id','post_id','posts','ID','post_meta'),
            'orphan_commentmeta'=>array('commentmeta','meta_id','comment_id','comments','comment_ID','comment_meta'),
            'orphan_termmeta'=>array('termmeta','meta_id','term_id','terms','term_id','term_meta'))[$op]??null;
    }
    private function window(array $sel): array
    {
        $op=$sel['operation'];list($a,$b)=array_map('intval',explode(':',$sel['cursor']));
        $meta=self::metaOperation($op);
        if(self::postOperation($op)){$table='posts';$pk='ID';$extra=',post_type,post_status';}
        elseif(self::commentOperation($op)){$table='comments';$pk='comment_ID';$extra=',comment_approved';}
        elseif($meta){$table=$meta[0];$pk=$meta[1];$extra='';}
        elseif($op==='transients'){
            if(wp_using_ext_object_cache())throw new \RuntimeException('cache');
            $table='options';$pk='option_id';$extra=",CASE WHEN BINARY LEFT(option_name,19)='_transient_timeout_' THEN 1 ELSE 0 END AS marker";
        }elseif($op==='orphan_relationships'){
            return $this->query('SELECT object_id AS id,term_taxonomy_id AS second FROM '.$this->table('term_relationships').' FORCE INDEX (PRIMARY) WHERE object_id>%d OR (object_id=%d AND term_taxonomy_id>%d) ORDER BY object_id,term_taxonomy_id LIMIT '.self::WINDOW,array($a,$a,$b));
        }else throw new \RuntimeException('invalid');
        return $this->query("SELECT $pk AS id$extra FROM ".$this->table($table)." FORCE INDEX (PRIMARY) WHERE $pk>%d ORDER BY $pk LIMIT ".self::WINDOW,array($a));
    }
    private function plausible(string $op,array $row): bool
    {
        if($op==='transients')return (string)($row['marker']??'')==='1';
        if($op==='spam'||$op==='trash_comments')return ($row['comment_approved']??null)===($op==='spam'?'spam':'trash');
        if($op==='revisions'||$op==='autosaves')return ($row['post_type']??null)==='revision';
        if($op==='auto_drafts'||$op==='trash_posts')return in_array($row['post_type']??null,array('post','page'),true)&&($row['post_status']??null)===($op==='auto_drafts'?'auto-draft':'trash');
        return true;
    }
    private static function item(array $r,int $id,int $second=0): ?array
    {
        $hash=$r['fingerprint']??null;$bytes=self::id($r['bytes']??null);
        if(!is_string($hash)||!preg_match('/\A[a-f0-9]{64}\z/D',$hash)||$bytes===null||$bytes>self::MAX_VALUE_BYTES)return null;
        return array('id'=>$id,'second'=>$second,'hash'=>$hash,'bytes'=>$bytes);
    }
    private function smallDependency(string $table,string $field,int $id): bool
    {
        // Field names below come only from the fixed internal call sites.
        return count($this->query("SELECT $field FROM ".$this->table($table)." WHERE $field=%d LIMIT ".(self::MAX_DEPENDENTS+1),array($id)))<=self::MAX_DEPENDENTS;
    }
    private function post(array $sel,int $id): ?array
    {
        $op=$sel['operation'];$table=$this->table('posts');
        $rows=$this->query("SELECT ID,post_type,post_status,post_parent,post_author,post_name,post_modified_gmt,post_date_gmt,
            OCTET_LENGTH(post_content)+OCTET_LENGTH(post_title)+OCTET_LENGTH(post_excerpt) AS bytes,
            SHA2(CONCAT_WS(CHAR(0),ID,post_type,post_status,post_parent,post_author,post_name,post_modified_gmt,post_date_gmt,post_title,post_content,post_excerpt,post_password),256) AS fingerprint
            FROM $table WHERE ID=%d AND OCTET_LENGTH(post_content)+OCTET_LENGTH(post_title)+OCTET_LENGTH(post_excerpt)<=%d LIMIT 1",array($id,self::MAX_VALUE_BYTES));
        if(count($rows)!==1||!$this->plausible($op,$rows[0]))return null;
        $r=$rows[0];
        if(!in_array($op,array('revisions','autosaves'),true)&&!current_user_can('delete_post',$id))return null;
        $when=max((int)strtotime($r['post_modified_gmt'].' UTC'),(int)strtotime($r['post_date_gmt'].' UTC'));
        if($op==='auto_drafts'&&($when<=0||$when>time()-7*86400))return null;
        if($op==='revisions'||$op==='autosaves'){
            // Core intentionally maps delete_post on revision IDs to do_not_allow.
            // Native pruning is authorized against the actual parent, never
            // by granting a capability or accepting arbitrary revision IDs.
            $parent=self::id($r['post_parent']);if(!$parent||!current_user_can('edit_post',$parent)||!current_user_can('delete_post',$parent))return null;
            if($r['post_status']!=='inherit')return null;
            $p=$this->query("SELECT post_type,post_status FROM $table WHERE ID=%d LIMIT 1",array($parent));
            if(count($p)!==1||!in_array($p[0]['post_type'],array('post','page'),true)||in_array($p[0]['post_status'],array('trash','auto-draft'),true))return null;
            $autosave=strpos((string)$r['post_name'],$parent.'-autosave')!==false;
            if($op==='autosaves'&&(!$autosave||$when<=0||$when>time()-30*86400))return null;
            if($op==='revisions'&&$autosave)return null;
            // Keep at least N newer regular revisions; never count an autosave.
            // Retain latest autosave for each author, even when old. Bounded
            // proof from newer siblings; incomplete evidence means skip.
            $newer=$this->query("SELECT ID,post_name,post_author FROM $table WHERE post_parent=%d AND post_type='revision' AND post_status='inherit' AND ID>%d ORDER BY ID DESC LIMIT ".self::WINDOW,array($parent,$id));
            $n=0;foreach($newer as $x){
                $isAuto=strpos((string)$x['post_name'],$parent.'-autosave')!==false;
                if($op==='revisions'&&!$isAuto)$n++;
                if($op==='autosaves'&&$isAuto&&(string)$x['post_author']===(string)$r['post_author'])$n++;
            }
            if($n<($op==='revisions'?$sel['keep']:1))return null;
        }
        // Bound native cascades. Do not delete a parent with revisions,
        // children/attachments or comments in this workspace; those require
        // separately reviewed native WordPress deletion. Metadata and term
        // relationships are limited to small, known dependency sets.
        if($this->scalar("SELECT ID FROM $table WHERE post_parent=%d LIMIT 1",array($id))!==null
            ||$this->scalar('SELECT comment_ID FROM '.$this->table('comments').' WHERE comment_post_ID=%d LIMIT 1',array($id))!==null
            ||!$this->smallDependency('postmeta','post_id',$id)||!$this->smallDependency('term_relationships','object_id',$id))return null;
        return self::item($r,$id);
    }
    private function comment(array $sel,int $id): ?array
    {
        $table=$this->table('comments');
        $r=$this->query("SELECT comment_approved,OCTET_LENGTH(comment_content) AS bytes,
            SHA2(CONCAT_WS(CHAR(0),comment_ID,comment_post_ID,comment_parent,comment_approved,comment_date_gmt,comment_content,comment_author,comment_author_email,comment_author_url,comment_author_IP,user_id,comment_type),256) AS fingerprint
            FROM $table WHERE comment_ID=%d AND OCTET_LENGTH(comment_content)<=%d LIMIT 1",array($id,self::MAX_VALUE_BYTES));
        if(count($r)!==1||!$this->plausible($sel['operation'],$r[0])||!current_user_can('edit_comment',$id))return null;
        if(!$this->smallDependency('commentmeta','comment_id',$id)||!$this->smallDependency('comments','comment_parent',$id))return null;
        return self::item($r[0],$id);
    }
    private function transient(int $id): ?array
    {
        if(wp_using_ext_object_cache())return null;
        $t=$this->table('options');
        // Only expired, ordinary site-local timeout/value pairs. Do not remove
        // standalone timeouts, site transients, autoloaded values or external cache.
        $r=$this->query("SELECT b.option_id AS second,a.option_name AS marker,b.option_name AS value_name,a.option_value AS expiry,
            OCTET_LENGTH(a.option_value)+OCTET_LENGTH(b.option_value) AS bytes,
            SHA2(CONCAT_WS(CHAR(0),a.option_id,b.option_id,a.option_name,b.option_name,SHA2(a.option_value,256),SHA2(b.option_value,256),a.autoload,b.autoload),256) AS fingerprint
            FROM $t a JOIN $t b ON b.option_name=CONCAT('_transient_',SUBSTRING(a.option_name,20)) AND BINARY b.option_name=BINARY CONCAT('_transient_',SUBSTRING(a.option_name,20))
            WHERE a.option_id=%d AND BINARY LEFT(a.option_name,19)='_transient_timeout_'
            AND a.option_value REGEXP '^[0-9]{1,10}$' AND CAST(a.option_value AS UNSIGNED)>0 AND CAST(a.option_value AS UNSIGNED)<%d
            AND a.autoload IN ('no','off','auto-off') AND b.autoload IN ('no','off','auto-off')
            AND OCTET_LENGTH(b.option_value)<=%d LIMIT 1",array($id,time(),self::MAX_VALUE_BYTES));
        if(count($r)!==1||!self::id($r[0]['second']??null))return null;
        return self::item($r[0],$id,(int)$r[0]['second']);
    }
    private function metadata(array $m,int $id): ?array
    {
        list($table,$pk,$owner,$parent,$parentPk)=$m;
        $t=$this->table($table);$p=$this->table($parent);
        $r=$this->query("SELECT m.$owner AS owner,OCTET_LENGTH(m.meta_value)+OCTET_LENGTH(m.meta_key) AS bytes,
            SHA2(CONCAT_WS(CHAR(0),m.$pk,m.$owner,SHA2(m.meta_key,256),SHA2(m.meta_value,256)),256) AS fingerprint
            FROM $t m LEFT JOIN $p p ON p.$parentPk=m.$owner WHERE m.$pk=%d AND m.$owner>0 AND p.$parentPk IS NULL
            AND OCTET_LENGTH(m.meta_value)+OCTET_LENGTH(m.meta_key)<=%d LIMIT 1",array($id,self::MAX_VALUE_BYTES));
        if(count($r)!==1||!self::id($r[0]['owner']??null))return null;
        return self::item($r[0],$id,(int)$r[0]['owner']);
    }
    private static function postTaxonomy(string $taxonomy): bool
    {
        if(!in_array($taxonomy,array('category','post_tag','post_format'),true))return false;
        $t=get_taxonomy($taxonomy);
        if(!is_object($t)||empty($t->object_type)||!is_array($t->object_type))return false;
        if(!empty($t->update_count_callback)&&$t->update_count_callback!=='_update_post_term_count')return false;
        foreach($t->object_type as $type)if(!is_string($type)||!post_type_exists($type))return false;
        return true;
    }
    private function relationship(int $id,int $second): ?array
    {
        if(!$second)return null;
        $rel=$this->table('term_relationships');$tt=$this->table('term_taxonomy');$posts=$this->table('posts');$terms=$this->table('terms');
        $r=$this->query("SELECT t.taxonomy,0 AS bytes,SHA2(CONCAT_WS(CHAR(0),r.object_id,r.term_taxonomy_id,r.term_order,t.taxonomy,t.term_id),256) AS fingerprint
            FROM $rel r JOIN $tt t ON t.term_taxonomy_id=r.term_taxonomy_id JOIN $terms tm ON tm.term_id=t.term_id
            LEFT JOIN $posts p ON p.ID=r.object_id WHERE r.object_id=%d AND r.term_taxonomy_id=%d AND p.ID IS NULL LIMIT 1",array($id,$second));
        if(count($r)!==1||!self::postTaxonomy((string)$r[0]['taxonomy'])||!$this->smallDependency('term_relationships','term_taxonomy_id',$second))return null;
        return self::item($r[0],$id,$second);
    }
    private function candidate(array $sel,int $id,int $second=0): ?array
    {
        $op=$sel['operation'];
        if(self::postOperation($op))return $this->post($sel,$id);
        if(self::commentOperation($op))return $this->comment($sel,$id);
        if($op==='transients')return $this->transient($id);
        if($op==='orphan_relationships')return $this->relationship($id,$second);
        $m=self::metaOperation($op);return $m?$this->metadata($m,$id):null;
    }
    private function tableInfo(string $key): array
    {
        $r=$this->query("SELECT TABLE_NAME,ENGINE,TABLE_COLLATION,DATA_LENGTH,INDEX_LENGTH,DATA_FREE FROM information_schema.TABLES
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s AND TABLE_TYPE='BASE TABLE' LIMIT 1",array($this->prefix.$key));
        if(count($r)!==1||($r[0]['TABLE_NAME']??null)!==$this->prefix.$key)throw new \RuntimeException('restricted');
        $x=$r[0];$data=self::id($x['DATA_LENGTH']??null);$index=self::id($x['INDEX_LENGTH']??null);
        $engine=strtolower((string)($x['ENGINE']??''));
        if($data===null||$index===null||$data+$index>self::MAX_TABLE_BYTES||!in_array($engine,array('innodb','myisam'),true))
            throw new \RuntimeException('table_limit');
        return array('table'=>$key,'engine'=>$engine,'bytes'=>$data+$index,'free'=>self::id($x['DATA_FREE']??null),
            'collation'=>preg_match('/\A[a-zA-Z0-9_]{1,64}\z/D',(string)($x['TABLE_COLLATION']??''))?$x['TABLE_COLLATION']:'unknown');
    }
    private function tableCandidate(array $sel): array
    {
        $info=$this->tableInfo($sel['table']);
        if($sel['operation']==='repair'){
            if($info['engine']!=='myisam')throw new \RuntimeException('repair_engine');
            $history=self::cleanHistory(self::decoded($this->rawOption(self::AUDIT)));
            $last=null;foreach(array_reverse($history) as $r)if($r['table']===$sel['table']){$last=$r;break;}
            if(!$last||$last['operation']!=='check'||!$last['corruption']||time()-$last['at']>3600||$last['signature']!==hash('sha256',wp_json_encode($info)))
                throw new \RuntimeException('repair_check');
        }
        return $info;
    }
    public function preview(array $input): array
    {
        $sel=self::selection($input);
        return $this->locked(function()use($sel){
            $items=array();$scanned=0;$next='';$detail=0;
            if(in_array($sel['operation'],self::MAINT,true))$items[]=$this->tableCandidate($sel);
            else{
                $rows=$this->window($sel);
                if(count($rows)>self::WINDOW)throw new \RuntimeException('unavailable');
                $last=$sel['cursor'];$complete=true;
                foreach($rows as $r){
                    if(microtime(true)>$this->deadline||count($items)>=self::BATCH||$detail>=self::DETAIL_CAP){$complete=false;break;}
                    $id=self::id($r['id']??null);$second=self::id($r['second']??'0');
                    if(!$id||$second===null)throw new \RuntimeException('unavailable');
                    $last=$id.':'.$second;$scanned++;
                    if(!$this->plausible($sel['operation'],$r))continue;
                    $detail++;$c=$this->candidate($sel,$id,$second);if($c)$items[]=$c;
                }
                if(!$complete||count($rows)===self::WINDOW)$next=$last;
            }
            $p=array('token'=>bin2hex(random_bytes(24)),'user'=>get_current_user_id(),'at'=>time(),'selection'=>$sel,
                'items'=>$items,'scanned'=>$scanned,'next'=>$next);
            $this->guard();$this->store(self::PLAN,$p);return $p;
        });
    }
    private function exists(string $t,string $pk,int $id): bool
    {return $this->scalar('SELECT '.$pk.' FROM '.$this->table($t).' WHERE '.$pk.'=%d LIMIT 1',array($id))!==null;}
    private function remove(array $sel,array $item): bool
    {
        $op=$sel['operation'];$id=$item['id'];$second=$item['second'];$hash=$item['hash'];
        if(self::postOperation($op)){
            // Native hooks, descendant handling and object cache invalidation.
            // Revalidate immediately before call; not a transaction across hooks.
            clean_post_cache($id);
            $r=($op==='revisions'||$op==='autosaves')?wp_delete_post_revision($id):wp_delete_post($id,true);
            return (bool)$r&&!$this->exists('posts','ID',$id);
        }
        if(self::commentOperation($op)){
            clean_comment_cache($id);
            return wp_delete_comment($id,true)&&!$this->exists('comments','comment_ID',$id);
        }
        if($op==='transients'){
            if(wp_using_ext_object_cache())return false;
            $t=$this->table('options');
            $names=$this->query("SELECT option_name FROM $t WHERE option_id IN (%d,%d) LIMIT 2",array($id,$second));
            // Conditional, single statement matching both exact records and
            // current expiry. Mirrors native expired-transient pair cleanup.
            $n=$this->change("DELETE a,b FROM $t a JOIN $t b ON b.option_name=CONCAT('_transient_',SUBSTRING(a.option_name,20)) AND BINARY b.option_name=BINARY CONCAT('_transient_',SUBSTRING(a.option_name,20))
                WHERE a.option_id=%d AND b.option_id=%d AND BINARY LEFT(a.option_name,19)='_transient_timeout_'
                AND a.option_value REGEXP '^[0-9]{1,10}$' AND CAST(a.option_value AS UNSIGNED)>0 AND CAST(a.option_value AS UNSIGNED)<%d
                AND a.autoload IN ('no','off','auto-off') AND b.autoload IN ('no','off','auto-off')
                AND SHA2(CONCAT_WS(CHAR(0),a.option_id,b.option_id,a.option_name,b.option_name,SHA2(a.option_value,256),SHA2(b.option_value,256),a.autoload,b.autoload),256)=%s",
                array($id,$second,time(),$hash));
            foreach($names as $r)if(is_string($r['option_name']??null))$this->clearOptionCache($r['option_name']);
            return $n===2&&!$this->exists('options','option_id',$id)&&!$this->exists('options','option_id',$second);
        }
        $m=self::metaOperation($op);
        if($m){
            list($table,$pk,$owner,$parent,$parentPk,$cache)=$m;$t=$this->table($table);$p=$this->table($parent);
            $n=$this->change("DELETE m FROM $t m LEFT JOIN $p p ON p.$parentPk=m.$owner WHERE m.$pk=%d AND m.$owner=%d
                AND p.$parentPk IS NULL AND SHA2(CONCAT_WS(CHAR(0),m.$pk,m.$owner,SHA2(m.meta_key,256),SHA2(m.meta_value,256)),256)=%s",array($id,$second,$hash));
            wp_cache_delete($second,$cache);return $n===1&&!$this->exists($table,$pk,$id);
        }
        if($op==='orphan_relationships'){
            $rel=$this->table('term_relationships');$tt=$this->table('term_taxonomy');$posts=$this->table('posts');$terms=$this->table('terms');
            $tax=$this->scalar("SELECT taxonomy FROM $tt WHERE term_taxonomy_id=%d LIMIT 1",array($second));
            if(!is_string($tax)||!self::postTaxonomy($tax))return false;
            $n=$this->change("DELETE r FROM $rel r JOIN $tt t ON t.term_taxonomy_id=r.term_taxonomy_id JOIN $terms tm ON tm.term_id=t.term_id
                LEFT JOIN $posts p ON p.ID=r.object_id WHERE r.object_id=%d AND r.term_taxonomy_id=%d AND p.ID IS NULL
                AND BINARY t.taxonomy=%s AND SHA2(CONCAT_WS(CHAR(0),r.object_id,r.term_taxonomy_id,r.term_order,t.taxonomy,t.term_id),256)=%s",array($id,$second,$tax,$hash));
            if($n!==1)return false;
            wp_cache_delete($id,$tax.'_relationships');if(!wp_update_term_count_now(array($second),$tax)||$this->db->last_error!=='')return false;
            return $this->scalar("SELECT object_id FROM $rel WHERE object_id=%d AND term_taxonomy_id=%d LIMIT 1",array($id,$second))===null;
        }
        return false;
    }
    public static function classifyTable(array $rows,string $op): array
    {
        $ok=false;$bad=false;$corrupt=false;
        if(!$rows||count($rows)>32)return array('ok'=>false,'corruption'=>false);
        foreach($rows as $r){
            if(strtolower((string)($r['Op']??''))!==$op)return array('ok'=>false,'corruption'=>false);
            $type=strtolower((string)($r['Msg_type']??''));$msg=(string)($r['Msg_text']??'');
            if(strlen($msg)>4096)return array('ok'=>false,'corruption'=>false);
            if($type==='status'&&strcasecmp(trim($msg),'OK')===0)$ok=true;
            elseif(in_array($type,array('error','warning','status'),true))$bad=true;
            elseif(!in_array($type,array('note','info'),true))$bad=true;
            if($op==='check'&&in_array($type,array('error','warning','status'),true)&&preg_match('/\bcorrupt(?:ed|ion)?\b|marked as crashed|\btable is crashed\b/i',$msg))$corrupt=true;
        }
        return array('ok'=>$ok&&!$bad,'corruption'=>$corrupt);
    }
    private function maintenance(array $sel,array $preview): array
    {
        // Repair evidence was validated immediately before consuming the
        // preview and writing its durable started entry, under the same lock.
        // Our own started entry must not replace that prior check for this
        // operation. Recheck the actual table identity/metadata here.
        $op=$sel['operation'];$table=$this->table($sel['table']);$current=$this->tableInfo($sel['table']);
        if($current!==$preview)throw new \RuntimeException('stale');
        $old=self::id($this->scalar('SELECT @@SESSION.lock_wait_timeout'));
        if($old===null||$old<1)throw new \RuntimeException('restricted');
        $this->change('SET SESSION lock_wait_timeout=3');
        try{
            $this->guard();
            $rows=$this->query(strtoupper($op).' TABLE '.$table.($op==='check'?' QUICK':''));
            foreach($rows as $row){if(!is_string($row['Table']??null)||substr($row['Table'],-strlen('.'.$this->prefix.$sel['table']))!=='.'.$this->prefix.$sel['table'])throw new \RuntimeException('unavailable');}
            $result=self::classifyTable($rows,$op);
            $after=null;try{$after=$this->tableInfo($sel['table'])['bytes'];}catch(\Throwable $e){}
            return array('state'=>$result['ok']?'completed':'attention','done'=>$result['ok']?1:0,'corruption'=>$result['corruption'],'before'=>$preview['bytes'],'after'=>$after,'signature'=>hash('sha256',wp_json_encode($preview)));
        }finally{$this->change('SET SESSION lock_wait_timeout=%d',array($old));}
    }
    public function cancel(string $token): array
    {
        return $this->locked(function()use($token){
            $raw=$this->rawOption(self::PLAN);$p=self::decoded($raw);
            if(!self::validPlan($p)||!hash_equals($p['token'],$token)||$p['user']!==get_current_user_id())
                throw new \RuntimeException('stale');
            $this->guard();$this->consume($raw);return array();
        });
    }
    public function execute(string $token,bool $confirmed,bool $backup): array
    {
        if(!$confirmed||!$backup||!preg_match('/\A[a-f0-9]{48}\z/D',$token))throw new \RuntimeException('confirmation');
        return $this->locked(function()use($token){
            $raw=$this->rawOption(self::PLAN);$p=self::decoded($raw);
            if(!self::validPlan($p)||!hash_equals($p['token'],$token)||$p['user']!==get_current_user_id()
                ||$p['at']>time()||time()-$p['at']>self::TTL||!$p['items'])throw new \RuntimeException('stale');
            $sel=self::selection($p['selection']);$table=in_array($sel['operation'],self::MAINT,true);
            if($table){
                if(count($p['items'])!==1||$this->tableCandidate($sel)!==$p['items'][0])throw new \RuntimeException('stale');
            }else{
                $seen=array();
                foreach($p['items'] as $item){
                    $this->guard();
                    if(!is_array($item)||!is_int($item['id']??null)||!is_int($item['second']??null))throw new \RuntimeException('stale');
                    $key=$item['id'].':'.$item['second'];if(isset($seen[$key]))throw new \RuntimeException('stale');$seen[$key]=true;
                    if($this->candidate($sel,$item['id'],$sel['operation']==='orphan_relationships'?$item['second']:0)!==$item)
                        throw new \RuntimeException('stale');
                }
            }
            $this->guard();
            // Consume prior to any mutation and write a durable started record.
            // Unconfirmed interruption is never replayed automatically.
            $this->consume($raw);
            $r=array('token'=>$token,'operation'=>$sel['operation'],'state'=>'started','at'=>time(),'requested'=>count($p['items']),
                'done'=>0,'table'=>$table?$sel['table']:'','corruption'=>false,'before'=>null,'after'=>null,
                'user'=>$p['user'],'keep'=>$sel['keep'],'next'=>$p['next'],'signature'=>'',
                'targets'=>$table?array():array_map(static function($item){return $item['id'].':'.$item['second'];},$p['items']));
            $this->record($r);
            try{
                if($table){$r=array_merge($r,$this->maintenance($sel,$p['items'][0]));}
                else{
                    foreach($p['items'] as $item){
                        $this->guard();
                        if($this->candidate($sel,$item['id'],$sel['operation']==='orphan_relationships'?$item['second']:0)!==$item)
                            throw new \RuntimeException('stale');
                        if(!$this->remove($sel,$item))throw new \RuntimeException('unconfirmed');
                        $r['done']++;
                        // Persist confirmed progress after each target.
                        $this->record($r);
                    }
                    $r['state']='completed';
                }
            }catch(\Throwable $e){$r['state']=$r['done']?'partial':'unconfirmed';}
            $this->record($r);return $r;
        });
    }
}

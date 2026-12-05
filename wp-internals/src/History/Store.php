<?php
namespace UIBMS\WPInternals\History;
if (!defined('ABSPATH')) { exit; }
require_once __DIR__.'/Contract.php';
require_once dirname(__DIR__).'/Diagnostics/Storage.php';
require_once dirname(__DIR__).'/Diagnostics/CoreAccess.php';

use UIBMS\WPInternals\Diagnostics\Finding;
use UIBMS\WPInternals\Diagnostics\Storage;
use UIBMS\WPInternals\Diagnostics\CoreAccess;

/** Companion ledger; manual values remain solely in the original findings table. */
final class Store
{
    const OPTION='uibms_wpi_history_schema';
    const MANUAL_CAP=500;
    const SCHEDULED_CAP=900;
    const LANE_CAP=30;
    const PRUNE=20;
    const EVICT=8;
    const RETENTION=2592000;
    const MAX_QUERIES=20;
    const MAX_MS=250;
    const MAX_MEMORY=1048576;
    private $db;
    private $prefix;
    private $site;
    private $table;
    private $source;
    private $lock;
    private $suffix;
    public function __construct($db)
    {
        $prefix=$db->prefix;
        if(!is_string($prefix)||!preg_match('/\A[A-Za-z0-9_]+\z/D',$prefix)||
            strlen($prefix.'uibms_diagnostics')>64||strlen($prefix.'uibms_wpi_history')>64)
            throw new \RuntimeException('Unsupported history prefix');
        $this->db=$db;$this->prefix=$prefix;$this->site=(int)get_current_blog_id();
        if($this->site<1)throw new \RuntimeException('Invalid site context');
        $this->table=$prefix.'uibms_wpi_history';$this->source=$prefix.'uibms_diagnostics';
        $this->suffix=substr(hash('sha256',DB_NAME.':'.$prefix),0,60);$this->lock='wph:'.$this->suffix;
    }
    private function sameSite(): bool {return $this->db->prefix===$this->prefix&&(int)get_current_blog_id()===$this->site;}
    private function rows(string $sql): array
    {
        $r=$this->db->get_results($sql,ARRAY_A);
        if(!is_array($r)||$this->db->last_error!=='')throw new \RuntimeException('History read unavailable');
        return $r;
    }
    private function scalar(string $sql)
    {
        $r=$this->db->get_var($sql);
        if($this->db->last_error!=='')throw new \RuntimeException('History read unavailable');
        return $r;
    }
    private function query(string $sql)
    {
        $r=$this->db->query($sql);
        if($r===false||$this->db->last_error!=='')throw new \RuntimeException('History write unavailable');
        return $r;
    }
    private function table(): string {return "\x60$this->table\x60";}
    private function source(): string {return "\x60$this->source\x60";}
    public static function initialized(): bool
    {
        $v=get_option(self::OPTION,false);
        if($v===false)return false;
        if(!in_array($v,array(1,'1'),true))throw new \RuntimeException('Unsupported history schema');
        return true;
    }
    public static function allowed(string $id): bool
    {
        if(!Contract::registered($id)||!current_user_can('manage_options'))return false;
        if(strpos($id,'components.')===0){require_once dirname(__DIR__).'/Diagnostics/ComponentAccess.php';return \UIBMS\WPInternals\Diagnostics\ComponentAccess::allowed($id);}
        if(strpos($id,'health.')===0&&!current_user_can('view_site_health_checks'))return false;
        if(in_array($id,CoreAccess::NETWORK_CHECKS,true)&&!CoreAccess::network())return false;
        if(in_array($id,array('core.audit_roles','core.audit_security','core.audit_multisite'),true)&&
            (!CoreAccess::network()||!current_user_can('list_users')))return false;
        return true;
    }
    public static function visible(array $row): bool {return self::allowed($row['check_id'])&&CoreAccess::visible($row);}
    private function guard(string $kind): string
    {
        $names=$kind==='manual'?array('wpi:'):array('wpa:','wpc:','wpi:','wpt:','wpf:');
        $parts=array();
        foreach($names as $name)$parts[]=$this->db->prepare('IS_USED_LOCK(%s)=CONNECTION_ID()',$name.$this->suffix);
        $parts[]=$this->db->prepare('IS_USED_LOCK(%s)=CONNECTION_ID()',$this->lock);
        return '('.implode(' AND ',$parts).')';
    }
    private function owns(string $guard): bool {return $this->sameSite()&&(string)$this->scalar("SELECT $guard")==='1';}
    private function ensure(): void
    {
        $exists=self::initialized();$table=$this->table();
        if(!$exists){
            $charset=$this->db->get_charset_collate();
            $this->query("CREATE TABLE IF NOT EXISTS $table (
                id bigint unsigned NOT NULL AUTO_INCREMENT,
                site_id bigint unsigned NOT NULL,
                kind varchar(10) NOT NULL,
                run_id char(32) NOT NULL,
                check_id varchar(64) NOT NULL,
                lane varchar(16) NOT NULL,
                sapi varchar(16) NOT NULL,
                method varchar(24) NOT NULL,
                revision smallint unsigned NOT NULL,
                complete tinyint unsigned NOT NULL,
                measured_at datetime NOT NULL,
                captured_at datetime NOT NULL,
                status varchar(20) NOT NULL,
                code varchar(64) NOT NULL,
                source varchar(64) NOT NULL,
                scope varchar(24) NOT NULL,
                confidence varchar(12) NOT NULL,
                evidence varchar(1024) NOT NULL,
                PRIMARY KEY(id),
                UNIQUE KEY source_identity(kind,run_id,check_id),
                KEY lane_history(kind,check_id,lane,measured_at,id),
                KEY age(measured_at,id)
            ) ENGINE=InnoDB $charset");
        }
        $status=$this->rows($this->db->prepare('SHOW TABLE STATUS LIKE %s',$this->db->esc_like($this->table)));
        if(count($status)!==1||$status[0]['Name']!==$this->table||strcasecmp((string)$status[0]['Engine'],'InnoDB')!==0)throw new \RuntimeException('History engine unavailable');
        $columns=array('id'=>'bigint(?:\(20\))? unsigned','site_id'=>'bigint(?:\(20\))? unsigned','kind'=>'varchar\(10\)',
            'run_id'=>'char\(32\)','check_id'=>'varchar\(64\)','lane'=>'varchar\(16\)','sapi'=>'varchar\(16\)','method'=>'varchar\(24\)',
            'revision'=>'smallint(?:\(5\))? unsigned','complete'=>'tinyint(?:\(3\))? unsigned',
            'measured_at'=>'datetime','captured_at'=>'datetime','status'=>'varchar\(20\)','code'=>'varchar\(64\)',
            'source'=>'varchar\(64\)','scope'=>'varchar\(24\)','confidence'=>'varchar\(12\)','evidence'=>'varchar\(1024\)');
        $actual=$this->rows("SHOW COLUMNS FROM $table");
        if(array_column($actual,'Field')!==array_keys($columns))throw new \RuntimeException('History schema mismatch');
        foreach($actual as $col){
            if($col['Null']!=='NO'||!preg_match('/\A'.$columns[$col['Field']].'\z/D',strtolower($col['Type']))||
                ($col['Field']==='id'&&$col['Extra']!=='auto_increment'))throw new \RuntimeException('History column mismatch');
        }
        $indexes=array('PRIMARY'=>array(0,array('id')),'source_identity'=>array(0,array('kind','run_id','check_id')),
            'lane_history'=>array(1,array('kind','check_id','lane','measured_at','id')),'age'=>array(1,array('measured_at','id')));
        $keys=array();
        foreach($this->rows("SHOW INDEX FROM $table") as $row){
            if(!isset($indexes[$row['Key_name']])||(int)$row['Non_unique']!==$indexes[$row['Key_name']][0]||$row['Sub_part']!==null)
                throw new \RuntimeException('History index mismatch');
            $keys[$row['Key_name']][(int)$row['Seq_in_index']]=$row['Column_name'];
        }
        foreach($indexes as $key=>$expected){
            if(!isset($keys[$key]))throw new \RuntimeException('History index missing');
            ksort($keys[$key]);if(array_values($keys[$key])!==$expected[1])throw new \RuntimeException('History index mismatch');
        }
        if(!$exists){
            if($this->scalar("SELECT id FROM $table LIMIT 1")!==null)throw new \RuntimeException('Orphaned history schema');
            add_option(self::OPTION,1,'','no');
            if(!self::initialized())throw new \RuntimeException('History schema marker unavailable');
        }
    }

    /** Source writer calls only after confirming its own commit; history is optional.
     * Always acquire the history lock last. Never call a source writer from here. */
    public function capture(string $kind,string $run,string $producer,string $lane,array $findings,bool $complete,callable $authorized): string
    {
        if(!in_array($kind,array('manual','scheduled'),true)||!Contract::token($run)||!$this->sameSite()||
            !in_array($lane,$kind==='manual'?array('manual_web','manual_cli'):array('scheduled_cron','scheduled_cli'),true)||
            count($findings)>8||!$findings||!$authorized())return 'restricted';
        $sapi=Contract::sapi();if($sapi==='unknown')return 'restricted';
        $records=array();$at=gmdate('Y-m-d H:i:s');
        foreach($findings as $raw){
            $r=$raw instanceof Finding?$raw->data():$raw;
            if(!is_array($r))return 'restricted';
            $r=Finding::fromRow($r)->data();
            $id=$r['check_id'];
            $method=$kind==='manual'?Contract::method($producer,$id):Contract::scheduledMethod($producer,$id);
            if($method===null)continue;
            if(isset($records[$id]))return 'restricted';
            // Exact source identity and UTC measurement, no actor/site inputs.
            $verified=$complete&&Contract::complete($r,$method);
            $payload=$kind==='scheduled'?array($r['status'],$r['code'],$r['source'],$r['scope'],$r['confidence'],$r['evidence']):array('','','','','','');
            $records[$id]=array_merge(array($this->site,$kind,$run,$id,$lane,$sapi,$method,Contract::REVISION,(int)$verified,$r['measured_at'],$at),$payload);
        }
        if(!$records)return 'skipped';
        if($kind==='scheduled'&&array_keys($records)!==(Contract::PROFILES[$producer]??array()))return 'restricted';
        $previous=$this->db->suppress_errors(true);$locked=false;$transaction=false;
        $first=false;$started=hrtime(true);$queries=$this->db->num_queries;$memory=memory_get_usage();
        $guard=$this->guard($kind);$table=$this->table();
        $budget=function()use($started,$queries,$memory,&$first): bool {
            // DDL, initial schema marker and its verification have a separate, bounded first-use path.
            return ($this->db->num_queries-$queries)<($first?32:17)&&
                (hrtime(true)-$started)/1000000<($first?1000:self::MAX_MS)&&
                memory_get_usage()-$memory<self::MAX_MEMORY;
        };
        try{
            $r=$this->scalar($this->db->prepare('SELECT GET_LOCK(%s,0)',$this->lock));
            if((string)$r!=='1')return (string)$r==='0'?'busy':'restricted';
            $locked=true;
            if(!$this->owns($guard)||!$authorized())return 'restricted';
            $first=!self::initialized();
            $this->ensure();
            if(!$budget()||!$authorized())return 'restricted';
            // A sentinel bounds any subsequent query against our own known-size ledger.
            if($this->scalar("SELECT id FROM $table ORDER BY id LIMIT 1 OFFSET ".(self::MANUAL_CAP+self::SCHEDULED_CAP))!==null)
                return 'capacity';
            $this->query('START TRANSACTION');$transaction=true;
            $cutoff=gmdate('Y-m-d H:i:s',time()-self::RETENTION);
            $source=$this->source();
            $expired=$this->db->prepare('measured_at<%s',$cutoff);
            $schema=get_option(Storage::OPTION,false);
            $orphan=in_array($schema,array(1,'1'),true)
                ?" OR (kind='manual' AND NOT EXISTS (SELECT 1 FROM $source d WHERE d.run_id=$table.run_id AND d.check_id=$table.check_id))":'';
            // Delete only companion rows, at most 20. Protected source evidence remains untouched.
            $this->query("DELETE FROM $table WHERE site_id=".(int)$this->site." AND ($expired$orphan) AND $guard ORDER BY id LIMIT ".self::PRUNE);
            $counts=array('manual'=>0,'scheduled'=>0);
            foreach($this->rows("SELECT kind,COUNT(*) AS n FROM $table GROUP BY kind") as $c){
                if(!isset($counts[$c['kind']])||!preg_match('/\A[0-9]{1,4}\z/D',(string)$c['n']))throw new \RuntimeException('Invalid history capacity');
                $counts[$c['kind']]=(int)$c['n'];
            }
            if($counts['manual']>self::MANUAL_CAP||$counts['scheduled']>self::SCHEDULED_CAP)return 'capacity';
            // Refuse replay before eviction, including an uncertain prior commit.
            if($this->scalar($this->db->prepare("SELECT id FROM $table WHERE kind=%s AND run_id=%s LIMIT 1",$kind,$run))!==null)return 'restricted';
            if($kind==='manual'){
                if($counts['manual']+count($records)>self::MANUAL_CAP)return 'capacity';
            }else{
                $ids=array_keys($records);$params=array_merge(array($lane),$ids);
                $placeholders=implode(',',array_fill(0,count($ids),'%s'));
                $rows=$this->rows($this->db->prepare("SELECT id,check_id FROM $table
                    WHERE kind='scheduled' AND lane=%s AND check_id IN ($placeholders)
                    ORDER BY id ASC LIMIT ".(self::LANE_CAP*count($ids)+1),$params));
                $lanes=array_fill_keys($ids,array());$evict=array();
                foreach($rows as $row){
                    if(!isset($lanes[$row['check_id']])||!Contract::sequence((string)$row['id']))throw new \RuntimeException('Malformed history lane');
                    $lanes[$row['check_id']][]=(string)$row['id'];
                }
                foreach($lanes as $ids){
                    if(count($ids)>self::LANE_CAP)return 'capacity';
                    if(count($ids)===self::LANE_CAP)$evict[]=$ids[0];
                }
                if(count($evict)>self::EVICT||$counts['scheduled']-count($evict)+count($records)>self::SCHEDULED_CAP)return 'capacity';
                if($evict){
                    $where=$this->db->prepare('id IN ('.implode(',',array_fill(0,count($evict),'%s')).')',$evict);
                    if($this->query("DELETE FROM $table WHERE $where AND site_id=".(int)$this->site." AND $guard")!==count($evict))throw new \RuntimeException('History eviction unconfirmed');
                }
            }
            if(!$budget()||!$this->sameSite()||!$authorized())return 'restricted';
            // One guarded insert, at most eight rows. Manual rows never contain source payload.
            $selects=array();$args=array();
            foreach($records as $record){
                $selects[]="SELECT %d,%s,%s,%s,%s,%s,%s,%d,%d,%s,%s,%s,%s,%s,%s,%s,%s WHERE $guard";
                $args=array_merge($args,$record);
            }
            $sql="INSERT INTO $table (site_id,kind,run_id,check_id,lane,sapi,method,revision,complete,measured_at,captured_at,status,code,source,scope,confidence,evidence) ".implode(' UNION ALL ',$selects);
            if($this->query($this->db->prepare($sql,$args))!==count($records)||!$this->owns($guard)||!$authorized()||!$budget())
                throw new \RuntimeException('History commit unavailable');
            $this->query('COMMIT');$transaction=false;
            return (int)$this->scalar($this->db->prepare("SELECT COUNT(*) FROM $table WHERE kind=%s AND run_id=%s",$kind,$run))===count($records)?'saved':'restricted';
        }catch(\Throwable $error){return 'restricted';}
        finally{
            try{if($transaction)$this->db->query('ROLLBACK');}
            finally{try{if($locked)$this->db->get_var($this->db->prepare('SELECT RELEASE_LOCK(%s)',$this->lock));}
                finally{$this->db->suppress_errors($previous);}}
        }
    }
    private function point(array $row,bool $scheduled): ?array
    {
        $f=Finding::fromRow($row)->data();
        if(!self::visible($f))return null;
        $run=$row['run_id'];$seq=(string)$row['id'];
        if(!$scheduled&&($row['h_id']??null)===null)return Contract::point($f,$run,$seq,'legacy','unknown','unknown',0,false);
        $lane=$scheduled?$row['lane']:$row['h_lane'];
        $sapi=$scheduled?$row['sapi']:$row['h_sapi'];
        $method=$scheduled?$row['method']:$row['h_method'];
        $revision=(string)($scheduled?$row['revision']:$row['h_revision']);
        $complete=(string)($scheduled?$row['complete']:$row['h_complete']);
        $site=(string)($scheduled?$row['site_id']:$row['h_site']);
        $measured=$scheduled?$row['measured_at']:$row['h_measured'];
        $captured=$scheduled?$row['captured_at']:$row['h_captured'];
        if($site!==(string)$this->site||$measured!==$f['measured_at']||!Contract::utc($captured)||
            !in_array($revision,array('1'),true)||!in_array($complete,array('0','1'),true)||
            !in_array($lane,$scheduled?array('scheduled_cron','scheduled_cli'):array('manual_web','manual_cli'),true))throw new \RuntimeException('Invalid history provenance');
        $p=Contract::point($f,$run,$seq,$lane,$sapi,$method,(int)$revision,$complete==='1');
        $p['captured_at']=$captured;return $p;
    }
    public function manual(string $id,string $lane): array
    {
        if(!$this->sameSite()||!self::allowed($id)||!in_array($lane,array('manual_web','manual_cli','legacy'),true))
            return array('state'=>'restricted','points'=>array());
        $previous=$this->db->suppress_errors(true);
        try{
            $schema=get_option(Storage::OPTION,false);
            if($schema===false)return array('state'=>'uninitialized','points'=>array());
            if(!in_array($schema,array(1,'1'),true))throw new \RuntimeException('Unknown source schema');
            $ready=self::initialized();$source=$this->source();$table=$this->table();
            if(!$ready&&$lane!=='legacy')return array('state'=>'uninitialized','points'=>array());
            $cols='d.id,d.run_id,d.check_id,d.status,d.code,d.source,d.scope,d.confidence,d.evidence,d.measured_at';
            $join='';$where=$this->db->prepare('d.check_id=%s',$id);
            if($ready){
                $cols.=',h.id AS h_id,h.site_id AS h_site,h.lane AS h_lane,h.sapi AS h_sapi,h.method AS h_method,
                    h.revision AS h_revision,h.complete AS h_complete,h.measured_at AS h_measured,h.captured_at AS h_captured';
                $join=" LEFT JOIN $table h ON h.kind='manual' AND h.run_id=d.run_id AND h.check_id=d.check_id";
                $where.=$lane==='legacy'?' AND h.id IS NULL':$this->db->prepare(' AND h.lane=%s',$lane);
            }
            $base="SELECT $cols FROM $source d$join WHERE $where";
            $rows=$this->rows("$base ORDER BY d.id DESC LIMIT ".Storage::HISTORY_LIMIT);
            $usable=$this->rows("$base AND d.status NOT IN ('restricted','not_verified') ORDER BY d.id DESC LIMIT 1");
            if($usable&&!in_array($usable[0],$rows,true)){if(count($rows)>=Storage::HISTORY_LIMIT)array_pop($rows);$rows[]=$usable[0];}
            $points=array();
            foreach($rows as $row){
                $p=$this->point($row,false);if($p!==null)$points[]=$p;
            }
            if(!$this->sameSite())throw new \RuntimeException('History site changed');
            return array('state'=>'ready','points'=>$points);
        }catch(\Throwable $error){return array('state'=>'restricted','points'=>array());}
        finally{$this->db->suppress_errors($previous);}
    }
    public function scheduled(string $id,string $lane): array
    {
        if(!$this->sameSite()||!self::allowed($id)||!Contract::eligible($id)||!in_array($lane,array('scheduled_cron','scheduled_cli'),true))
            return array('state'=>'restricted','points'=>array());
        $previous=$this->db->suppress_errors(true);
        try{
            if(!self::initialized())return array('state'=>'uninitialized','points'=>array());
            $table=$this->table();$cutoff=gmdate('Y-m-d H:i:s',time()-self::RETENTION);
            $rows=$this->rows($this->db->prepare("SELECT * FROM $table WHERE kind='scheduled' AND check_id=%s AND lane=%s
                AND measured_at>=%s ORDER BY id DESC LIMIT %d",$id,$lane,$cutoff,self::LANE_CAP+1));
            if(count($rows)>self::LANE_CAP)throw new \RuntimeException('History lane capacity exceeded');
            $points=array();
            foreach($rows as $row){$p=$this->point($row,true);if($p!==null)$points[]=$p;}
            if(!$this->sameSite())throw new \RuntimeException('History site changed');
            return array('state'=>'ready','points'=>$points);
        }catch(\Throwable $error){return array('state'=>'restricted','points'=>array());}
        finally{$this->db->suppress_errors($previous);}
    }
}

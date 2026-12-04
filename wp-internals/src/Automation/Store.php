<?php
namespace UIBMS\WPInternals\Automation;
if (!defined('ABSPATH')) { exit; }
require_once __DIR__.'/State.php';

/** Fixed site-local state row and indexed bounded notification inbox. */
final class Store
{
    const OPTION='uibms_wpi_automation_schema';
    const MAX_ALERTS=100;
    const RETENTION=2592000;
    const PRUNE=20;
    private $db;
    private $state;
    private $alerts;
    private $lock;
    private $site;
    private $prefix;
    private $locked=false;
    public function __construct($db)
    {
        $prefix=$db->prefix;
        if(!is_string($prefix)||!preg_match('/\A[A-Za-z0-9_]+\z/D',$prefix)||strlen($prefix.'uibms_wpi_schedule')>64)
            throw new \RuntimeException('Unsupported automation prefix');
        $this->db=$db;$this->state=$prefix.'uibms_wpi_schedule';$this->alerts=$prefix.'uibms_wpi_alerts';
        $this->site=(int)get_current_blog_id();$this->prefix=$prefix;
        $this->lock='wpa:'.substr(hash('sha256',DB_NAME.':'.$prefix),0,60);
    }
    private function sameSite(): bool {return $this->db->prefix===$this->prefix&&(int)get_current_blog_id()===$this->site;}
    private function query(string $sql)
    {
        $v=$this->db->query($sql);
        if($v===false||$this->db->last_error!=='')throw new \RuntimeException('Automation storage unavailable');
        return $v;
    }
    private function scalar(string $sql)
    {
        $v=$this->db->get_var($sql);
        if($this->db->last_error!=='')throw new \RuntimeException('Automation storage unavailable');
        return $v;
    }
    private function rows(string $sql): array
    {
        $v=$this->db->get_results($sql,ARRAY_A);
        if(!is_array($v)||$this->db->last_error!=='')throw new \RuntimeException('Automation storage unavailable');
        return $v;
    }
    public static function initialized(): bool
    {
        $v=get_option(self::OPTION,false);
        if($v===false)return false;
        if(!in_array($v,array(1,'1'),true))throw new \RuntimeException('Unknown automation schema');
        return true;
    }
    private function verify(string $table,array $columns,array $indexes): void
    {
        $status=$this->rows($this->db->prepare('SHOW TABLE STATUS LIKE %s',$this->db->esc_like($table)));
        if(count($status)!==1||$status[0]['Name']!==$table||strcasecmp((string)$status[0]['Engine'],'InnoDB')!==0)throw new \RuntimeException('Automation engine unavailable');
        $actual=$this->rows("SHOW COLUMNS FROM \x60$table\x60");
        if(array_column($actual,'Field')!==array_keys($columns))throw new \RuntimeException('Automation schema mismatch');
        foreach($actual as $col)if($col['Null']!=='NO'||!preg_match($columns[$col['Field']],strtolower($col['Type'])))throw new \RuntimeException('Automation column mismatch');
        $keys=array();
        foreach($this->rows("SHOW INDEX FROM \x60$table\x60") as $row){
            if($row['Key_name']==='PRIMARY'&&(int)$row['Non_unique']!==0)throw new \RuntimeException('Automation primary key mismatch');
            $keys[$row['Key_name']][(int)$row['Seq_in_index']]=$row['Column_name'];
        }
        foreach($indexes as $key=>$expected){
            if(!isset($keys[$key]))throw new \RuntimeException('Automation index missing');
            ksort($keys[$key]);
            if(array_values($keys[$key])!==$expected)throw new \RuntimeException('Automation index mismatch');
        }
    }
    private function ensure(bool $create): void
    {
        $exists=self::initialized();
        if(!$exists){
            if(!$create)throw new \RuntimeException('Automation not initialized');
            require_once __DIR__.'/Grant.php';
            if(!current_user_can('manage_options')||!Grant::account(get_current_user_id()))throw new \RuntimeException('Automation initialization not authorized');
            $charset=$this->db->get_charset_collate();
            $this->query("CREATE TABLE IF NOT EXISTS \x60$this->state\x60 (
                slot varchar(16) NOT NULL, payload mediumtext NOT NULL, PRIMARY KEY(slot)
            ) ENGINE=InnoDB $charset");
            $this->query("CREATE TABLE IF NOT EXISTS \x60$this->alerts\x60 (
                id char(32) NOT NULL, profile varchar(16) NOT NULL, check_id varchar(64) NOT NULL,
                code varchar(64) NOT NULL, severity varchar(12) NOT NULL, run_id char(32) NOT NULL, context varchar(4) NOT NULL,
                created_at bigint unsigned NOT NULL, state varchar(12) NOT NULL, delivery varchar(12) NOT NULL,
                PRIMARY KEY(id), KEY created_at(created_at,id), KEY delivery(delivery,created_at,id)
            ) ENGINE=InnoDB $charset");
        }
        $this->verify($this->state,array('slot'=>'/^varchar\(16\)$/D','payload'=>'/^mediumtext$/D'),array('PRIMARY'=>array('slot')));
        $this->verify($this->alerts,array('id'=>'/^char\(32\)$/D','profile'=>'/^varchar\(16\)$/D',
            'check_id'=>'/^varchar\(64\)$/D','code'=>'/^varchar\(64\)$/D','severity'=>'/^varchar\(12\)$/D','run_id'=>'/^char\(32\)$/D','context'=>'/^varchar\(4\)$/D',
            'created_at'=>'/^bigint(?:\(20\))? unsigned$/D','state'=>'/^varchar\(12\)$/D','delivery'=>'/^varchar\(12\)$/D'),
            array('PRIMARY'=>array('id'),'created_at'=>array('created_at','id'),'delivery'=>array('delivery','created_at','id')));
        if(!$exists){
            // Do not recover orphaned/ambiguous state by silently restarting old grants.
            if( $this->scalar("SELECT slot FROM \x60$this->state\x60 LIMIT 1")!==null||
                $this->scalar("SELECT id FROM \x60$this->alerts\x60 LIMIT 1")!==null)throw new \RuntimeException('Orphaned automation storage');
            $this->save(State::defaults($this->site));
            add_option(self::OPTION,1,'','no');
            if(!self::initialized())throw new \RuntimeException('Automation schema marker unavailable');
        }
    }
    public function owns(): bool
    {
        return $this->sameSite()&&$this->locked&&(string)$this->scalar($this->db->prepare('SELECT IS_USED_LOCK(%s)=CONNECTION_ID()',$this->lock))==='1';
    }
    public function exclusive(callable $fn,bool $create=false)
    {
        if(!$this->sameSite())return 'restricted';
        $previous=$this->db->suppress_errors(true);
        try{
            $r=$this->scalar($this->db->prepare('SELECT GET_LOCK(%s,0)',$this->lock));
            if((string)$r!=='1')return (string)$r==='0'?'busy':'restricted';
            $this->locked=true;
            $this->ensure($create);
            return $fn($this);
        }catch(\Throwable $e){return 'restricted';}
        finally{
            try{if($this->locked)$this->db->get_var($this->db->prepare('SELECT RELEASE_LOCK(%s)',$this->lock));}
            finally{$this->locked=false;$this->db->suppress_errors($previous);}
        }
    }
    /** GET does not initialize, migrate, prune, repair or schedule. */
    public function load(): array
    {
        if(!$this->sameSite())throw new \RuntimeException('Automation site context changed');
        $previous=$this->db->suppress_errors(true);
        try{
            if(!self::initialized())return State::defaults($this->site);
            $payload=$this->scalar("SELECT IF(OCTET_LENGTH(payload)<=".State::MAX_BYTES.",payload,NULL) FROM \x60$this->state\x60 WHERE slot='state'");
            if(!is_string($payload)||strlen($payload)>State::MAX_BYTES)throw new \RuntimeException('Missing automation state');
            $s=json_decode($payload,true,12);
            if(!is_array($s)||!State::validate($s,$this->site))throw new \RuntimeException('Invalid automation state');
            return $s;
        }finally{$this->db->suppress_errors($previous);}
    }
    public function save(array $s): void
    {
        if(!$this->owns()||!State::validate($s,$this->site))throw new \RuntimeException('Invalid automation write');
        $payload=json_encode($s);
        $this->query($this->db->prepare("INSERT INTO \x60$this->state\x60 (slot,payload)
            SELECT 'state',%s WHERE IS_USED_LOCK(%s)=CONNECTION_ID() ON DUPLICATE KEY UPDATE payload=VALUES(payload)",$payload,$this->lock));
        if(!$this->owns()||$this->scalar("SELECT payload FROM \x60$this->state\x60 WHERE slot='state'")!==$payload)throw new \RuntimeException('Automation write unconfirmed');
    }
    public function atomic(callable $fn)
    {
        if(!$this->owns())throw new \RuntimeException('Automation lock lost');
        $this->query('START TRANSACTION');
        $committed=false;
        try{
            $r=$fn();
            if(!$this->owns())throw new \RuntimeException('Automation lock lost');
            $this->query('COMMIT');$committed=true;
            return $r;
        }finally{if(!$committed)$this->db->query('ROLLBACK');}
    }
    public function inbox(): array
    {
        if(!$this->sameSite())throw new \RuntimeException('Automation site context changed');
        if(!self::initialized())return array();
        $previous=$this->db->suppress_errors(true);
        try{
            $rows=$this->rows("SELECT id,profile,check_id,code,severity,run_id,context,created_at,state,delivery FROM \x60$this->alerts\x60 ORDER BY created_at DESC,id DESC LIMIT 101");
            if(count($rows)>self::MAX_ALERTS)throw new \RuntimeException('Automation alert capacity exceeded');
            foreach($rows as $r){
                if(!State::validToken($r['id'])||!State::validToken($r['run_id'])||!isset(State::PROFILES[$r['profile']])
                    ||!in_array($r['check_id'],State::PROFILES[$r['profile']],true)||!is_string($r['code'])
                    ||!\UIBMS\WPInternals\Diagnostics\Finding::validIdentifier($r['code'])
                    ||!preg_match('/\A[1-9][0-9]{0,11}\z/D',(string)$r['created_at'])||!in_array($r['context'],array('cron','cli'),true)||!in_array($r['severity'],array('warning','critical'),true)||!in_array($r['state'],array('unread','read','dismissed'),true)
                    ||!in_array($r['delivery'],array('pending','claimed','accepted','failed','unknown','suppressed'),true))
                    throw new \RuntimeException('Malformed automation alert');
            }
            return $rows;
        }finally{$this->db->suppress_errors($previous);}
    }
    public function prune(int $now): void
    {
        if(!$this->owns())throw new \RuntimeException('Automation lock lost');
        $this->query($this->db->prepare("DELETE FROM \x60$this->alerts\x60 WHERE created_at<%d AND IS_USED_LOCK(%s)=CONNECTION_ID()
            ORDER BY created_at,id LIMIT %d",max(0,$now-self::RETENTION),$this->lock,self::PRUNE));
    }
    /** Returns false on full inbox. Do not silently evict recent alerts. */
    public function insert(string $profile,array $finding,string $run,int $now,bool $mail,string $context): bool
    {
        if(!$this->owns()||!in_array($context,array('cron','cli'),true))throw new \RuntimeException('Automation lock or context unavailable');
        if($this->scalar("SELECT id FROM \x60$this->alerts\x60 ORDER BY created_at,id LIMIT 1 OFFSET ".(self::MAX_ALERTS-1))!==null)return false;
        $id=State::token();
        if($this->query($this->db->prepare("INSERT INTO \x60$this->alerts\x60
            (id,profile,check_id,code,severity,run_id,context,created_at,state,delivery)
            SELECT %s,%s,%s,%s,%s,%s,%s,%d,'unread',%s WHERE IS_USED_LOCK(%s)=CONNECTION_ID()",
            $id,$profile,$finding['check_id'],$finding['code'],$finding['status'],$run,$context,$now,$mail?'pending':'suppressed',$this->lock))!==1)throw new \RuntimeException('Alert insertion unconfirmed');
        return true;
    }
    public function mark(string $id,string $state): void
    {
        if(!State::validToken($id)||!in_array($state,array('read','dismissed'),true)||!$this->owns())throw new \RuntimeException('Invalid inbox action');
        if($this->query($this->db->prepare("UPDATE \x60$this->alerts\x60 SET state=%s,delivery=CASE WHEN %s='dismissed' AND delivery='pending' THEN 'suppressed' ELSE delivery END WHERE id=%s AND state!='dismissed' AND IS_USED_LOCK(%s)=CONNECTION_ID()",$state,$state,$id,$this->lock))!==1)throw new \RuntimeException('Notification action not confirmed');
    }
    public function delivery(array $ids,string $from,string $to): void
    {
        if(!$this->owns()||count($ids)>self::MAX_ALERTS||!in_array($from,array('pending','claimed'),true)||!in_array($to,array('claimed','accepted','failed','unknown','suppressed'),true))throw new \RuntimeException('Invalid delivery transition');
        if(!$ids)return;
        foreach($ids as $id)if(!State::validToken($id))throw new \RuntimeException('Invalid notification identity');
        $placeholders=implode(',',array_fill(0,count($ids),'%s'));
        $args=array_merge(array($to,$from,$this->lock),$ids);
        $this->query($this->db->prepare("UPDATE \x60$this->alerts\x60 SET delivery=%s WHERE delivery=%s AND IS_USED_LOCK(%s)=CONNECTION_ID() AND id IN ($placeholders)",$args));
    }
}

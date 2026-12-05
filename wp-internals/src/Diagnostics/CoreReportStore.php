<?php
namespace UIBMS\WPInternals\Diagnostics;

if (!defined('ABSPATH')) { exit; }

/** A fixed number of private, site-scoped report slots; no autoloaded payloads. */
final class CoreReportStore
{
    const KEYS=array('session','working','integrity','integrity_previous','vulnerabilities','vulnerabilities_previous','cron','updates');
    const ADVISORY_KEYS=array('advisory_work','probe_wpvulnerability','probe_nvd','vulnerabilities_wpv','vulnerabilities_nvd');
    const FILE_KEYS=array('file_work','file_latest','file_baseline','file_usable');
    const RUN_KEYS=array('quick_latest');
    const SECURITY_KEYS=array('security_latest','security_usable');
    const CRON_KEYS=array('cron_test');
    const FUNCTION_KEYS=array('function_latest','function_usable','function_cache','function_media');
    const MAX_BYTES=2097152;
    const COMPONENT_KEYS=array('inventory_latest','inventory_usable','files_latest','files_usable');
    const COMPONENT_WORK_KEYS=array('maintenance','advisory_latest','advisory_usable');
    const COMPONENT_WORK_BYTES=524288;
    private $componentWorkOnly;
    private $componentWorkTable;
    private $componentOnly;
    private $componentTable;
    private $componentPrefix;
    private $componentSite;
    private $db;
    private $table;
    private $advisoryTable;
    private $advisoryReady=false;
    private $fileTable;
    private $fileReady=false;
    private $runTable;
    private $runReady=false;
    private $securityTable;
    private $securityReady=false;
    private $cronTable;
    private $cronOnly;
    private $functionOnly;
    private $functionTable;
    private $lock;
    private $locked=false;
    public function __construct($db,bool $cronOnly=false,bool $functionOnly=false,bool $componentOnly=false,bool $componentWorkOnly=false)
    {
        $prefix=$db->prefix;
        if (!is_string($prefix)||!preg_match('/\A[A-Za-z0-9_]+\z/D',$prefix)||strlen($prefix.'uibms_core_advisory')>64) { throw new \RuntimeException('Unsupported prefix'); }
        $this->db=$db; $this->table=$prefix.'uibms_core_reports'; $this->advisoryTable=$prefix.'uibms_core_advisory';$this->fileTable=$prefix.'uibms_core_files';$this->runTable=$prefix.'uibms_core_runs';$this->securityTable=$prefix.'uibms_core_security';
        if((int)$cronOnly+(int)$functionOnly+(int)$componentOnly+(int)$componentWorkOnly>1)throw new \InvalidArgumentException('Conflicting report scope');
        $this->cronOnly=$cronOnly;$this->cronTable=$prefix.'uibms_core_cron';
        $this->functionOnly=$functionOnly;$this->functionTable=$prefix.'uibms_core_function';
        $this->componentOnly=$componentOnly;$this->componentTable=$prefix.'uibms_wpi_components';$this->componentPrefix=$prefix;
        $this->componentWorkOnly=$componentWorkOnly;$this->componentWorkTable=$prefix.'uibms_wpi_compwork';
        $this->componentSite=($componentOnly||$componentWorkOnly)?(int)get_current_blog_id():0;
        if($componentWorkOnly&&strlen($this->componentWorkTable)>64)throw new \RuntimeException('Unsupported component work prefix');
        if($componentOnly&&strlen($this->componentTable)>64)throw new \RuntimeException('Unsupported component prefix');
        $this->lock=($componentWorkOnly?'wpw:':($componentOnly?'wpm:':($functionOnly?'wpf:':($cronOnly?'wpt:':'wpc:')))).substr(hash('sha256',DB_NAME.':'.$prefix),0,60);
    }
    private function query(string $sql)
    {
        $r=$this->db->query($sql);
        if ($r===false||$this->db->last_error!=='') { throw new \RuntimeException('Report storage unavailable'); }
        return $r;
    }
    private function scalar(string $sql)
    {
        $r=$this->db->get_var($sql);
        if ($this->db->last_error!=='') { throw new \RuntimeException('Report read unavailable'); }
        return $r;
    }
    private function rows(string $sql): array
    {
        $r=$this->db->get_results($sql,ARRAY_A);
        if (!is_array($r)||$this->db->last_error!=='') { throw new \RuntimeException('Report schema unavailable'); }
        return $r;
    }
    private function componentAllowed(): bool
    {
        if(!$this->componentOnly&&!$this->componentWorkOnly)return true;
        require_once __DIR__.'/ComponentAccess.php';
        return $this->db->prefix===$this->componentPrefix&&(int)get_current_blog_id()===$this->componentSite&&ComponentAccess::any();
    }
    private function limit(string $key): int
    {return $this->componentWorkOnly?($key==='maintenance'?16384:self::COMPONENT_WORK_BYTES):($this->componentOnly?(strpos($key,'inventory_')===0?131072:16384):($this->functionOnly?16384:($this->cronOnly?1024:self::MAX_BYTES)));}
    private function validKey(string $key): void
    { if (!in_array($key,$this->componentWorkOnly?self::COMPONENT_WORK_KEYS:($this->componentOnly?self::COMPONENT_KEYS:($this->functionOnly?self::FUNCTION_KEYS:($this->cronOnly?self::CRON_KEYS:array_merge(self::KEYS,self::ADVISORY_KEYS,self::FILE_KEYS,self::RUN_KEYS,self::SECURITY_KEYS)))),true)) { throw new \InvalidArgumentException('Unknown report slot'); } }
    private function tableFor(string $key): string
    { if($this->componentWorkOnly)return $this->componentWorkTable;if($this->componentOnly)return $this->componentTable;if($this->functionOnly)return $this->functionTable;if($this->cronOnly)return $this->cronTable;return in_array($key,self::SECURITY_KEYS,true)?$this->securityTable:(in_array($key,self::RUN_KEYS,true)?$this->runTable:(in_array($key,self::FILE_KEYS,true)?$this->fileTable:(in_array($key,self::ADVISORY_KEYS,true)?$this->advisoryTable:$this->table))); }
    private function ensureTable(string $name,array $keys): void
    {
        $table="\x60$name\x60";
        $charset=$this->db->get_charset_collate();
        $this->query("CREATE TABLE IF NOT EXISTS $table (report_key varchar(32) NOT NULL, payload mediumtext NOT NULL, updated_at datetime NOT NULL, PRIMARY KEY (report_key)) ENGINE=InnoDB $charset");
        $status=$this->rows($this->db->prepare('SHOW TABLE STATUS LIKE %s',$this->db->esc_like($name)));
        if (count($status)!==1||$status[0]['Name']!==$name||strcasecmp((string)$status[0]['Engine'],'InnoDB')!==0) throw new \RuntimeException('Unexpected report table engine');
        $columns=$this->rows("SHOW COLUMNS FROM $table");
        if (array_column($columns,'Field')!==array('report_key','payload','updated_at')||array_map('strtolower',array_column($columns,'Type'))!==array('varchar(32)','mediumtext','datetime')||array_column($columns,'Null')!==array('NO','NO','NO')) throw new \RuntimeException('Unexpected report schema');
        $indexes=$this->rows("SHOW INDEX FROM $table");
        if (count($indexes)!==1||$indexes[0]['Key_name']!=='PRIMARY'||$indexes[0]['Column_name']!=='report_key'||(int)$indexes[0]['Non_unique']!==0) throw new \RuntimeException('Unexpected report index');
        if($this->componentOnly||$this->componentWorkOnly){
            $observed=$this->rows("SELECT report_key FROM $table LIMIT 5");
            if(count($observed)>count($keys)||array_diff(array_column($observed,'report_key'),$keys))throw new \RuntimeException('Unexpected component slots');
            return;
        }
        $count=$this->scalar("SELECT COUNT(*) FROM $table");
        if ((int)$count>count($keys)) throw new \RuntimeException('Unexpected report capacity');
    }
    public function exclusive(callable $work): string
    {
        if(!$this->componentAllowed())return 'restricted';
        $previous=$this->db->suppress_errors(true);
        try {
            $locked=$this->scalar($this->db->prepare('SELECT GET_LOCK(%s,0)',$this->lock));
            if ((string)$locked!=='1') return (string)$locked==='0'?'busy':'restricted';
            $this->locked=true;
            if($this->componentWorkOnly){
                if(!$this->componentAllowed())return 'restricted';
                $this->ensureTable($this->componentWorkTable,self::COMPONENT_WORK_KEYS);
            }elseif($this->componentOnly){
                if(!$this->componentAllowed()||(string)$this->scalar($this->db->prepare('SELECT IS_USED_LOCK(%s)=CONNECTION_ID()', 'wpi:'.substr(hash('sha256',DB_NAME.':'.$this->componentPrefix),0,60)))!=='1')return 'restricted';
                $this->ensureTable($this->componentTable,self::COMPONENT_KEYS);
            }elseif($this->functionOnly)$this->ensureTable($this->functionTable,self::FUNCTION_KEYS);
            else $this->ensureTable($this->cronOnly?$this->cronTable:$this->table,$this->cronOnly?self::CRON_KEYS:self::KEYS);
            $this->advisoryReady=false;$this->fileReady=false;$this->runReady=false;$this->securityReady=false;
            return $work($this);
        } catch (\Throwable $e) { return 'restricted'; }
        finally {
            if ($this->locked) { $this->db->get_var($this->db->prepare('SELECT RELEASE_LOCK(%s)',$this->lock));$this->locked=false; }
            $this->db->suppress_errors($previous);
        }
    }
    /** GET does not initialize schema, write, or fetch remote data. */
    public function get(string $key): ?array
    {
        $this->validKey($key);
        if(!$this->componentAllowed())return null;
        $table=$this->tableFor($key);
        $previous=$this->db->suppress_errors(true);
        try {
            $payload=$this->scalar($this->db->prepare("SELECT payload FROM \x60$table\x60 WHERE report_key=%s AND OCTET_LENGTH(payload)<=%d",$key,$this->limit($key)));
            if (!is_string($payload)||strlen($payload)>$this->limit($key)) {
                if(($this->componentOnly||$this->componentWorkOnly)&&$this->locked&&$this->scalar($this->db->prepare("SELECT report_key FROM \x60$table\x60 WHERE report_key=%s",$key))!==null)throw new \RuntimeException('Component payload unreadable');
                return null;
            }
            $data=json_decode($payload,true,16);
            if(!is_array($data)||json_last_error()!==JSON_ERROR_NONE){if(($this->componentOnly||$this->componentWorkOnly)&&$this->locked)throw new \RuntimeException('Component payload invalid');return null;}
            return $data;
        } catch (\Throwable $e) { if(($this->componentOnly||$this->componentWorkOnly)&&$this->locked)throw $e;return null; }
        finally { $this->db->suppress_errors($previous); }
    }
    /** Only the locked probe can distinguish an absent row from unreadable data. */
    public function cronSlotExists(): bool
    {
        if(!$this->cronOnly||!$this->locked)throw new \RuntimeException('Cron slot check requires its lock');
        return (int)$this->scalar($this->db->prepare("SELECT COUNT(*) FROM \x60{$this->cronTable}\x60 WHERE report_key=%s",'cron_test'))===1;
    }
    public function put(string $key,array $data): void
    {
        $this->validKey($key);
        if (!$this->locked||!$this->componentAllowed()) throw new \RuntimeException('Report write requires lock');
        $table=$this->tableFor($key);
        if($table===$this->advisoryTable&&!$this->advisoryReady){$this->ensureTable($table,self::ADVISORY_KEYS);$this->advisoryReady=true;}
        if($table===$this->fileTable&&!$this->fileReady){$this->ensureTable($table,self::FILE_KEYS);$this->fileReady=true;}
        if($table===$this->runTable&&!$this->runReady){$this->ensureTable($table,self::RUN_KEYS);$this->runReady=true;}
        if($table===$this->securityTable&&!$this->securityReady){$this->ensureTable($table,self::SECURITY_KEYS);$this->securityReady=true;}
        $payload=json_encode($data,JSON_UNESCAPED_SLASHES|JSON_PRESERVE_ZERO_FRACTION);
        if (!is_string($payload)||strlen($payload)>$this->limit($key)) throw new \RuntimeException('Report size limit reached');
        $guard='IS_USED_LOCK(%s)=CONNECTION_ID()';
        if($this->componentOnly)$guard.=$this->db->prepare(' AND IS_USED_LOCK(%s)=CONNECTION_ID()','wpi:'.substr(hash('sha256',DB_NAME.':'.$this->componentPrefix),0,60));
        $sql=$this->db->prepare("INSERT INTO \x60$table\x60 (report_key,payload,updated_at)
            SELECT %s,%s,%s WHERE $guard
            ON DUPLICATE KEY UPDATE payload=VALUES(payload),updated_at=VALUES(updated_at)",
            $key,$payload,gmdate('Y-m-d H:i:s'),$this->lock);
        $this->query($sql);
        if ((string)$this->scalar($this->db->prepare('SELECT IS_USED_LOCK(%s)=CONNECTION_ID()',$this->lock))!=='1') throw new \RuntimeException('Report lock lost');
        $stored=$this->scalar($this->db->prepare("SELECT SHA2(payload,256) FROM \x60$table\x60 WHERE report_key=%s",$key));
        if (!is_string($stored)||!hash_equals(hash('sha256',$payload),strtolower($stored))) throw new \RuntimeException('Report verification failed');
    }
    public function rotate(string $key,array $data): void
    {
        if (!in_array($key,array('integrity','vulnerabilities'),true)) throw new \InvalidArgumentException('Unknown rotating report');
        $old=$this->get($key);
        // Retry after a failed summary write must not rotate the same report twice.
        if ($old!==null && ($old['scan_id']??null)!==($data['scan_id']??null)) {
            $usable=$key==='integrity' ? (!empty($old['inventory_complete'])&&isset($old['counts'],$old['expected_count'])&&array_sum($old['counts'])===$old['expected_count']&&($old['counts']['unverified']??1)===0) : (!empty($old['fresh'])&&($old['malformed']??1)===0&&empty($old['partial']));
            if ($usable) $this->put($key.'_previous',$old);
        }
        $this->put($key,$data);
    }
}

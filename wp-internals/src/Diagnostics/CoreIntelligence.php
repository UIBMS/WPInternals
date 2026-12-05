<?php
namespace UIBMS\WPInternals\Diagnostics;

if (!defined('ABSPATH')) { exit; }
require_once __DIR__.'/Engine.php';
require_once __DIR__.'/CoreIntegrityScan.php';

/** One explicit request per operation. Version-specific advisory data; never exploit a site. */
final class CoreIntelligence
{
    const MAX_RESPONSE=1048576;
    const MAX_ADVISORIES=1200;
    const FRESH_SECONDS=604800;
    const PROVIDERS=array('wpvulnerability','nvd');
    const NVD_PAGE=50;
    const NVD_MAX_PAGES=10;
    const NVD_PAGE_INTERVAL=6;
    private static function options(): array
    {
        return array('timeout'=>3,'redirection'=>0,'sslverify'=>true,'limit_response_size'=>self::MAX_RESPONSE,'user-agent'=>'WP Internals/0.0.24','cookies'=>array());
    }
    private static function body($response): ?array
    {
        if (is_wp_error($response)||(int)wp_remote_retrieve_response_code($response)!==200) return null;
        $body=wp_remote_retrieve_body($response);
        if (!is_string($body)||strlen($body)>=self::MAX_RESPONSE) return null;
        $data=json_decode($body,true,16);
        return is_array($data)&&json_last_error()===JSON_ERROR_NONE?$data:null;
    }
    private static function text($v,int $limit): ?string
    {
        if (!is_string($v)||strlen($v)>8192) return null;
        $v=trim(wp_strip_all_tags($v,true));
        $v=preg_replace('/[\x00-\x1f\x7f]/u',' ',$v);
        if (!is_string($v)||$v==='') return null;
        if (strlen($v)>$limit) $v=substr($v,0,$limit);
        $v=wp_check_invalid_utf8($v,true);
        return $v!==''?$v:null;
    }
    private static function link($v): ?string
    {
        if (!is_string($v)||strlen($v)>512||preg_match('/[\x00-\x20\x7f]/',$v)) return null;
        $p=wp_parse_url($v);
        if (!is_array($p)||($p['scheme']??'')!=='https'||empty($p['host'])||isset($p['user'])||isset($p['pass'])||isset($p['port'])) return null;
        return $v;
    }
    private static function stable($version): bool
    { return is_string($version)&&preg_match('/\A\d{1,3}\.\d{1,3}(?:\.\d{1,3})?\z/D',$version)===1; }
    /** Optional provider ranges are compared locally; otherwise the version-specific endpoint scopes results. */
    private static function applicability(array $entry,string $version,bool $component=false): array
    {
        if (!array_key_exists('operator',$entry)||$entry['operator']===null) return array($component?null:true,null,null,null,null);
        $op=$entry['operator'];
        if (!is_array($op)) return array(null,null,null,null,null);
        $ok=true;$bounds=0;$values=array();
        foreach (array('min','max') as $side) {
            $operator=$op[$side.'_operator']??null;$value=$op[$side.'_version']??null;
            if (($operator===null||$operator==='')&&($value===null||$value==='')) { $values[]=null;$values[]=null;continue; }
            if (!is_string($operator)||!in_array($operator,array('lt','le','eq','ne','gt','ge'),true)||!($component?ComponentInventory::stable($value):self::stable($value))) return array(null,null,null,null,null);
            ++$bounds;$ok=$ok&&version_compare($version,$value,$operator);$values[]=$operator;$values[]=$value;
        }
        if ($bounds===0) return array($component?null:true,null,null,null,null);
        return array_merge(array($ok),$values);
    }
    private static function cvss(array $entry): ?float
    {
        // Accept an explicit CVSS score only. No estimation from a vulnerability title.
        $impact=$entry['impact']??array();
        if (!is_array($impact)) return null;
        $cvss=$impact['cvss']??array();
        $candidates=array($impact['cvss_score']??null);
        if (is_array($cvss)) {
            foreach (array('score','base_score','baseScore') as $key) $candidates[]=$cvss[$key]??null;
            foreach (array('v3','v3.0','v3.1','cvss3','cvss31','cvss_v3') as $key) if (isset($cvss[$key])&&is_array($cvss[$key])) {
                foreach (array('score','base_score','baseScore') as $field) $candidates[]=$cvss[$key][$field]??null;
            }
        }
        // Current WPVulnerability API supplies top-level version-specific CVSS blocks.
        foreach (array('cvss3','cvss4') as $key) if (isset($impact[$key])&&is_array($impact[$key])) {
            foreach (array('score','base_score','baseScore') as $field) $candidates[]=$impact[$key][$field]??null;
        }
        $scores=array();
        foreach ($candidates as $v) if ((is_int($v)||is_float($v)||(is_string($v)&&preg_match('/\A\d{1,2}(?:\.\d{1,2})?\z/D',$v)))&&is_finite((float)$v)&&(float)$v>=0&&(float)$v<=10) $scores[]=(float)$v;
        return $scores?max($scores):null;
    }
    /** Closed vocabulary only: never retain a provider error message or raw payload. */
    public static function wpvIssue(array $response,string $version): ?string
    {
        if(!self::stable($version))return 'unsupported_version';
        if(!array_key_exists('error',$response)||!in_array($response['error'],array(0,'0',1,'1'),true))return 'invalid_envelope';
        if(!in_array($response['error'],array(0,'0'),true))return 'provider_error';
        if(!array_key_exists('data',$response)||!is_array($response['data']))return 'missing_product_data';
        $data=$response['data'];
        $confirmed=false;
        foreach(array('version','core') as $field)if(array_key_exists($field,$data)){
            if(!is_string($data[$field])||!self::stable($data[$field])||version_compare($data[$field],$version,'!='))return 'version_mismatch';
            $confirmed=true;
        }
        if(!array_key_exists('vulnerability',$data))return 'missing_advisory_list';
        $updated=$response['updated']??null;
        if(!is_int($updated)&&!(is_string($updated)&&preg_match('/\A\d{1,10}\z/D',$updated)))return 'invalid_timestamp';
        if((int)$updated<=0||(int)$updated>time()+300)return 'invalid_timestamp';
        // A successful HTTP/API envelope with a matching product but no list is
        // a distinct observation. It is not a verified empty array or clean scan.
        if($data['vulnerability']===null)return $confirmed?'null_advisory_list':'unconfirmed_product';
        if(!is_array($data['vulnerability']))return 'invalid_advisory_list';
        if(count($data['vulnerability'])>self::MAX_ADVISORIES)return 'record_limit';
        return null;
    }
    public static function providerIssueState(?string $reason): string
    { return $reason==='null_advisory_list'?'no_advisory_list':'invalid_response'; }
    public static function decodeProviderBody($body): array
    {
        if(!is_string($body)||$body==='')return array('empty_body',null);
        if(strlen($body)>=self::MAX_RESPONSE)return array('response_limit',null);
        $data=json_decode($body,true,16);
        if(!is_array($data)||json_last_error()!==JSON_ERROR_NONE)return array('invalid_json',null);
        return array(null,$data);
    }
    public static function parseVulnerabilities(array $response,string $version,string $scanId): ?array
    {
        if(self::wpvIssue($response,$version)!==null)return null;
        return self::parseWpvRows($response,$version,$scanId,false);
    }
    private static function parseWpvRows(array $response,string $version,string $scanId,bool $component): array
    {
        $data=$response['data'];$updated=(int)$response['updated'];
        $records=array();$malformed=0;$notApplicable=0;
        foreach ($data['vulnerability'] as $entry) {
            if (!is_array($entry)) { ++$malformed;continue; }
            $name=self::text($entry['name']??null,200);
            if ($name===null) { ++$malformed;continue; }
            list($applies,$minOp,$min,$maxOp,$max)=self::applicability($entry,$version,$component);
            if ($applies===null) { ++$malformed;continue; }
            if (!$applies) { ++$notApplicable;continue; }
            $link=self::link($entry['link']??null);
            $sources=array();$cves=array();$origins=array();
            $source=$entry['source']??array();
            if (is_array($source)) foreach (array_slice($source,0,20,true) as $key=>$value) {
                if (is_string($key)) { $origin=self::origin($key);if($origin!==null)$origins[$origin]=true; }
                if (is_string($key)&&preg_match('/\ACVE-\d{4}-\d{4,10}\z/iD',$key)) $cves[strtoupper($key)]=true;
                if (is_string($value)) { $url=self::link($value); if ($url!==null) $sources[$url]=true; }
                elseif (is_array($value)) {
                    foreach (array('source','name','type') as $field) if(is_string($value[$field]??null)) { $origin=self::origin($value[$field]);if($origin!==null)$origins[$origin]=true; }
                    foreach (array('link','url') as $field) { $url=self::link($value[$field]??null); if ($url!==null) $sources[$url]=true; }
                    foreach (array('cve','id','name') as $field) if (isset($value[$field])&&is_string($value[$field])&&preg_match_all('/\bCVE-\d{4}-\d{4,10}\b/i',$value[$field],$matches)) foreach ($matches[0] as $cve) $cves[strtoupper($cve)]=true;
                }
            }
            foreach (array_merge(array($link??''),array_keys($sources)) as $reference) {
                $origin=self::origin($reference);if($origin!==null)$origins[$origin]=true;
                if(preg_match_all('/\bCVE-\d{4}-\d{4,10}\b/i',$reference,$matches))foreach($matches[0] as $cve)$cves[strtoupper($cve)]=true;
            }
            $impact=is_array($entry['impact']??null)?$entry['impact']:array();
            $kevId=$impact['kev']['cveID']??null;
            $kev=is_string($kevId)&&preg_match('/\ACVE-\d{4}-\d{4,10}\z/iD',$kevId)===1;
            if($kev)$cves[strtoupper($kevId)]=true;
            $epss=self::probability($impact['epss']??null);
            foreach (array($name,$link??'') as $candidate) if (preg_match_all('/\bCVE-\d{4}-\d{4,10}\b/i',$candidate,$matches)) foreach ($matches[0] as $cve) $cves[strtoupper($cve)]=true;
            $ids=array_slice(array_keys($cves),0,20);sort($ids,SORT_STRING);
            $id=hash('sha256',$ids?implode(',',$ids):$name.'|'.($link??''));
            $score=self::cvss($entry);
            $unfixed=null;
            if (isset($entry['operator'])&&is_array($entry['operator'])&&array_key_exists('unfixed',$entry['operator'])) {
                $v=$entry['operator']['unfixed']; if (in_array($v,array(0,1,'0','1',false,true),true)) $unfixed=(bool)$v;
            }
            $record=array('name'=>$name,'cves'=>$ids,'link'=>$link,'references'=>array_slice(array_keys($sources),0,5),'score'=>$score,'min_operator'=>$minOp,'min_version'=>$min,'max_operator'=>$maxOp,'max_version'=>$max,'unfixed'=>$unfixed,'providers'=>array('WPVulnerability'),'origins'=>array_keys($origins),'kev'=>$kev,'epss'=>$epss);
            if (!isset($records[$id])) $records[$id]=$record;
            else $records[$id]=self::mergeRecord($records[$id],$record);
        }
        $records=array_values($records);
        usort($records,static function($a,$b){return ($b['score']??-1)<=>($a['score']??-1);});
        $counts=array('critical'=>0,'high'=>0,'medium'=>0,'low'=>0,'unscored'=>0);
        foreach ($records as $record) {
            $s=$record['score'];
            ++$counts[$s===null?'unscored':($s>=9?'critical':($s>=7?'high':($s>=4?'medium':'low')))];
        }
        $bounded=array();$bytes=0;
        foreach($records as $record){$size=strlen((string)json_encode($record));if($bytes+$size+1>1400000)break;$bounded[]=$record;$bytes+=$size+1;}
        $partial=count($bounded)!==count($records);$records=$bounded;$counts=self::countRecords($records);
        return array('partial'=>$partial,'scan_id'=>$scanId,'version'=>$version,'provider'=>'WPVulnerability','source_updated'=>$updated,'checked_at'=>gmdate('Y-m-d H:i:s'),'fresh'=>time()-$updated<=self::FRESH_SECONDS,'counts'=>$counts,'malformed'=>$malformed,'not_applicable'=>$notApplicable,'advisories'=>$records);
    }

    /** Slug endpoints are not version-specific. Validate identity and require
     * an explicit range for every applicable or excluded advisory. */
    public static function componentWpvIssue(array $response,string $kind,string $slug,string $version): ?string
    {
        require_once __DIR__.'/ComponentInventory.php';
        if(!in_array($kind,array('plugin','theme'),true)||!preg_match('/\A[a-z0-9][a-z0-9-]{0,63}\z/D',$slug)||!ComponentInventory::stable($version))return 'unsupported_identity';
        if(!in_array($response['error']??null,array(0,'0'),true))return 'provider_error';
        $data=$response['data']??null;if(!is_array($data))return 'missing_product_data';
        $confirmed=false;
        foreach(array('slug',$kind) as $key)if(array_key_exists($key,$data)){
            if(!is_string($data[$key])||$data[$key]!==$slug)return 'product_mismatch';
            $confirmed=true;
        }
        // Some provider responses identify the directory product only by link.
        $link=$data['link']??null;
        if(is_string($link)&&in_array(rtrim($link,'/'),array('https://wordpress.org/'.$kind.'s/'.$slug,'https://wordpress.org/'.$kind.'s/'.$slug.'/'),true))$confirmed=true;
        if(!$confirmed)return 'unconfirmed_product';
        $updated=$response['updated']??null;
        if((!is_int($updated)&&!(is_string($updated)&&preg_match('/\A\d{1,10}\z/D',$updated)))||(int)$updated<=0||(int)$updated>time()+300)return 'invalid_timestamp';
        if(!array_key_exists('vulnerability',$data))return 'missing_advisory_list';
        if($data['vulnerability']===null)return 'null_advisory_list';
        if(!is_array($data['vulnerability'])||array_values($data['vulnerability'])!==$data['vulnerability'])return 'invalid_advisory_list';
        if(count($data['vulnerability'])>self::MAX_ADVISORIES)return 'record_limit';
        return null;
    }
    public static function parseComponentVulnerabilities(array $response,string $kind,string $slug,string $version,string $scanId): ?array
    {
        if(self::componentWpvIssue($response,$kind,$slug,$version)!==null)return null;
        return self::parseWpvRows($response,$version,$scanId,true);
    }
    public static function queryComponent(string $kind,string $slug,string $version): array
    {
        require_once __DIR__.'/ComponentInventory.php';
        if(!in_array($kind,array('plugin','theme'),true)||!preg_match('/\A[a-z0-9][a-z0-9-]{0,63}\z/D',$slug)||!ComponentInventory::stable($version))return array('unverified',null);
        $url='https://www.wpvulnerability.net/'.$kind.'/'.rawurlencode($slug).'/';
        $response=wp_safe_remote_get($url,self::options());
        if(is_wp_error($response))return array('unreachable',null);
        $status=(int)wp_remote_retrieve_response_code($response);
        if($status!==200)return array($status===429?'rate_limited':'unreachable',null);
        list($reason,$data)=self::decodeProviderBody(wp_remote_retrieve_body($response));
        if($reason!==null)return array('unverified',null);
        $reason=self::componentWpvIssue($data,$kind,$slug,$version);
        if($reason!==null)return array($reason==='null_advisory_list'?'no_advisory_list':'unverified',null);
        $report=self::parseComponentVulnerabilities($data,$kind,$slug,$version,bin2hex(random_bytes(16)));
        if(!$report)return array('unverified',null);
        return array(!$report['fresh']?'stale':($report['malformed']||$report['partial']?'partial':'recorded'),$report);
    }

    /** Attribution from actual source codes or reference hostnames, not from the
     * fact that an aggregator supports a source in general. */
    private static function origin(string $value): ?string
    {
        $codes=array('WFN'=>'Wordfence','WORDFENCE'=>'Wordfence','PAT'=>'Patchstack','PATCHSTACK'=>'Patchstack','WPS'=>'WPScan','WPSCAN'=>'WPScan','CVE'=>'CVE/NVD','NVD'=>'CVE/NVD','EUVD'=>'EUVD','JVN'=>'JVN');
        $code=strtoupper(trim($value));if(isset($codes[$code]))return $codes[$code];
        if(preg_match('/\ACVE-\d{4}-\d{4,10}\z/D',$code))return 'CVE/NVD';
        $host=strtolower((string)wp_parse_url($value,PHP_URL_HOST));
        foreach(array('wordfence.com'=>'Wordfence','patchstack.com'=>'Patchstack','wpscan.com'=>'WPScan','cve.org'=>'CVE/NVD','mitre.org'=>'CVE/NVD','nist.gov'=>'CVE/NVD','enisa.europa.eu'=>'EUVD','jvn.jp'=>'JVN','cisa.gov'=>'CISA') as $domain=>$name){
            if($host===$domain||substr($host,-strlen('.'.$domain))==='.' .$domain)return $name;
        }
        return null;
    }
    private static function probability($value): ?float
    {
        if(!(is_int($value)||is_float($value)||(is_string($value)&&preg_match('/\A(?:0|1)(?:\.\d{1,8})?\z/D',$value))))return null;
        $n=(float)$value;return is_finite($n)&&$n>=0&&$n<=1?$n:null;
    }
    private static function mergeRecord(array $a,array $b): array
    {
        foreach(array('cves','references','providers','origins') as $key){
            $values=array_merge($a[$key]??array(),$b[$key]??array());
            if($key==='references'&&isset($b['link'])&&is_string($b['link']))$values[]=$b['link'];
            $a[$key]=array_slice(array_values(array_unique($values)),0,$key==='cves'?20:($key==='references'?8:12));
        }
        if(($b['score']??null)!==null&&(($a['score']??null)===null||$b['score']>$a['score']))$a['score']=$b['score'];
        if(empty($a['link'])&&!empty($b['link']))$a['link']=$b['link'];
        $a['kev']=!empty($a['kev'])||!empty($b['kev']);
        if(($b['epss']??null)!==null&&(($a['epss']??null)===null||$b['epss']>$a['epss']))$a['epss']=$b['epss'];
        // A disagreement about remediation cannot be resolved by a numeric score.
        if(!empty($a['remediation_conflict'])||!empty($b['remediation_conflict'])){$a['unfixed']=null;$a['remediation_conflict']=true;}
        elseif(($a['unfixed']??null)===null)$a['unfixed']=$b['unfixed']??null;
        elseif(($b['unfixed']??null)!==null&&$a['unfixed']!==$b['unfixed']){$a['unfixed']=null;$a['remediation_conflict']=true;}
        return $a;
    }
    private static function countRecords(array $rows): array
    {
        $counts=array('critical'=>0,'high'=>0,'medium'=>0,'low'=>0,'unscored'=>0);
        foreach($rows as $record){$s=$record['score']??null;++$counts[$s===null?'unscored':($s>=9?'critical':($s>=7?'high':($s>=4?'medium':'low')))];}
        return $counts;
    }
    /** The NVD product query supplies a version-level candidate, not an evaluation
     * of deployment prerequisites. Check a positive core CPE and explicit bounds. */
    private static function nvdMatch(array $node,string $version,int $depth,int &$budget): bool
    {
        if($depth>6||--$budget<0||!empty($node['negate']))return false;
        foreach(is_array($node['cpeMatch']??null)?$node['cpeMatch']:array() as $match){
            if(--$budget<0)return false;
            if(!is_array($match)||($match['vulnerable']??null)!==true||!is_string($match['criteria']??null))continue;
            $parts=explode(':',$match['criteria']);
            if(count($parts)!==13||array_slice($parts,0,5)!==array('cpe','2.3','a','wordpress','wordpress'))continue;
            if($parts[5]!=='*'&&(!self::stable($parts[5])||version_compare($version,$parts[5],'!=')))continue;
            $valid=true;
            foreach(array('versionStartIncluding'=>'ge','versionStartExcluding'=>'gt','versionEndIncluding'=>'le','versionEndExcluding'=>'lt') as $field=>$op){
                if(array_key_exists($field,$match)&&(!self::stable($match[$field])||!version_compare($version,$match[$field],$op))){$valid=false;break;}
            }
            if($valid)return true;
        }
        foreach(array('nodes','children') as $field)foreach(is_array($node[$field]??null)?$node[$field]:array() as $child){
            if(is_array($child)&&self::nvdMatch($child,$version,$depth+1,$budget))return true;
            if($budget<0)return false;
        }
        return false;
    }
    public static function nvdUrl(string $version,int $startIndex=0): string
    {
        return 'https://services.nvd.nist.gov/rest/json/cves/2.0?cpeName='.rawurlencode('cpe:2.3:a:wordpress:wordpress:'.$version.':*:*:*:*:*:*:*').'&isVulnerable&noRejected&resultsPerPage='.self::NVD_PAGE.'&startIndex='.$startIndex;
    }
    public static function parseNvd(array $response,string $version,string $scanId,int $startIndex=0): ?array
    {
        if(!self::stable($version)||($response['format']??null)!=='NVD_CVE'||($response['version']??null)!=='2.0'||($response['startIndex']??null)!==$startIndex||!is_int($response['totalResults']??null)||$response['totalResults']<0||!is_array($response['vulnerabilities']??null)||count($response['vulnerabilities'])>self::NVD_PAGE||$startIndex<0||$startIndex>=$response['totalResults']&&$startIndex!==0||$startIndex+count($response['vulnerabilities'])>$response['totalResults'])return null;
        if(isset($response['resultsPerPage'])&&(!is_int($response['resultsPerPage'])||$response['resultsPerPage']!==count($response['vulnerabilities'])))return null;
        $timestamp=$response['timestamp']??null;
        if(!is_string($timestamp)||!preg_match('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?(?:Z)?\z/D',$timestamp))return null;
        $updated=strtotime(rtrim($timestamp,'Z').' UTC');
        if($updated===false||$updated<=0||$updated>time()+300)return null;
        $rows=array();$seen=array();$malformed=0;$notApplicable=0;
        foreach($response['vulnerabilities'] as $entry){
            $cve=is_array($entry)?($entry['cve']??null):null;
            $id=is_array($cve)?($cve['id']??null):null;
            if(!is_string($id)||!preg_match('/\ACVE-\d{4}-\d{4,10}\z/D',$id)){++$malformed;continue;}
            if(isset($seen[$id])){++$malformed;continue;}$seen[$id]=true;
            if(($cve['vulnStatus']??null)==='Rejected'){++$notApplicable;continue;}
            $matched=false;$budget=1000;
            foreach(is_array($cve['configurations']??null)?$cve['configurations']:array() as $config){
                if(is_array($config)&&self::nvdMatch($config,$version,0,$budget)){$matched=true;break;}
                if($budget<0)break;
            }
            // An unconfirmed product criterion is incomplete coverage, not an exclusion.
            if(!$matched){++$malformed;continue;}
            $score=null;
            foreach(array('cvssMetricV40','cvssMetricV31','cvssMetricV30') as $metric){
                foreach(is_array($cve['metrics'][$metric]??null)?array_slice($cve['metrics'][$metric],0,16):array() as $m){
                    $value=$m['cvssData']['baseScore']??null;
                    if((is_int($value)||is_float($value))&&is_finite((float)$value)&&$value>=0&&$value<=10)$score=$score===null?(float)$value:max($score,(float)$value);
                }
            }
            $date=$cve['cisaExploitAdd']??null;$kev=is_string($date)&&preg_match('/\A\d{4}-\d{2}-\d{2}\z/D',$date)===1;
            $record=array('name'=>$id,'cves'=>array($id),'link'=>'https://nvd.nist.gov/vuln/detail/'.$id,'references'=>array(),'score'=>$score,'min_operator'=>null,'min_version'=>null,'max_operator'=>null,'max_version'=>null,'unfixed'=>null,'providers'=>array('NVD'),'origins'=>array('CVE/NVD'),'kev'=>$kev,'epss'=>null);
            $rows[$id]=isset($rows[$id])?self::mergeRecord($rows[$id],$record):$record;
        }
        $rows=array_values($rows);
        $received=count($response['vulnerabilities']);$next=$startIndex+$received;
        $partial=$next!==$response['totalResults']||$startIndex!==0;
        return array('start_index'=>$startIndex,'page_received'=>$received,'received'=>$received,'next_index'=>$next,'pages'=>1,'seen_ids'=>array_keys($seen),'pagination_state'=>$next===$response['totalResults']?'last_page':($received===0?'inconsistent':'more_pages'),'scan_id'=>$scanId,'version'=>$version,'provider'=>'NVD','source_updated'=>$updated,'timestamp_kind'=>'response_generated','checked_at'=>gmdate('Y-m-d H:i:s'),'fresh'=>time()-$updated<=self::FRESH_SECONDS,'counts'=>self::countRecords($rows),'malformed'=>$malformed,'not_applicable'=>$notApplicable,'advisories'=>$rows,'partial'=>$partial,'provider_total'=>$response['totalResults']);
    }
    /** Incremental normalized pages. Never claim completeness after a changed
     * total, duplicate CVE, unexpected offset, stalled cursor or bounded stop.
     * API timestamps describe response generation, not database refresh. */
    public static function appendNvd(?array $prior,array $page): array
    {
        if($prior===null){
            $out=$page;
            if($page['start_index']!==0){$out['partial']=true;$out['pagination_state']='inconsistent';return $out;}
        }else{
            $out=$prior;
            if(($prior['pagination_state']??'')!=='more_pages'||$prior['next_index']!==$page['start_index']||$prior['provider_total']!==$page['provider_total']||$prior['scan_id']!==$page['scan_id']||$prior['version']!==$page['version']||array_intersect($prior['seen_ids'],$page['seen_ids'])){
                $out['partial']=true;$out['pagination_state']='inconsistent';return $out;
            }
            $out['pages']=(int)$prior['pages']+1;
            $out['received']=(int)$prior['received']+$page['page_received'];
            $out['next_index']=$page['next_index'];
            $out['seen_ids']=array_merge($prior['seen_ids'],$page['seen_ids']);
            $out['advisories']=array_merge($prior['advisories'],$page['advisories']);
            $out['malformed']=(int)$prior['malformed']+$page['malformed'];
            $out['not_applicable']=(int)$prior['not_applicable']+$page['not_applicable'];
            $out['counts']=self::countRecords($out['advisories']);
            $out['fresh']=!empty($prior['fresh'])&&!empty($page['fresh']);
            $out['source_updated']=min($prior['source_updated'],$page['source_updated']);
            $out['checked_at']=$page['checked_at'];
        }
        if($page['pagination_state']==='inconsistent'||$out['received']>$out['provider_total']){
            $out['partial']=true;$out['pagination_state']='inconsistent';
        }elseif($out['received']===$out['provider_total']){
            $out['partial']=false;$out['pagination_state']='complete';
        }elseif($out['pages']>=self::NVD_MAX_PAGES){
            $out['partial']=true;$out['pagination_state']='page_limit';
        }else{
            $out['partial']=true;$out['pagination_state']='more_pages';
        }
        return $out;
    }

    public static function usable(?array $report): bool
    { return $report!==null&&!empty($report['fresh'])&&($report['malformed']??1)===0&&empty($report['partial']); }

    /** One explicit bounded request; safe status only, no raw response/error retained. */
    public static function queryProvider(string $provider,?string $version,string $scanId,int $startIndex=0): array
    {
        $attempt=array('provider'=>$provider,'version'=>$version,'checked_at'=>gmdate('Y-m-d H:i:s'),'attempt_id'=>bin2hex(random_bytes(16)),'state'=>'unsupported_version');
        if(!in_array($provider,self::PROVIDERS,true)||!self::stable($version))return array($attempt,null);
        if($startIndex<0||$startIndex>=self::NVD_PAGE*self::NVD_MAX_PAGES||($provider!=='nvd'&&$startIndex!==0))return array($attempt,null);
        $url=$provider==='nvd'?self::nvdUrl($version,$startIndex):'https://www.wpvulnerability.net/core/'.rawurlencode($version).'/';
        $response=wp_safe_remote_get($url,self::options());
        if(is_wp_error($response)){$attempt['state']='unreachable';return array($attempt,null);}
        $status=(int)wp_remote_retrieve_response_code($response);
        $attempt['http_status']=$status;
        if($status!==200){$attempt['state']=$status===429?'rate_limited':'http_error';return array($attempt,null);}
        list($reason,$data)=self::decodeProviderBody(wp_remote_retrieve_body($response));
        if($reason===null&&$provider==='wpvulnerability')$reason=self::wpvIssue($data,$version);
        $report=$reason!==null?null:($provider==='nvd'?self::parseNvd($data,$version,$scanId,$startIndex):self::parseVulnerabilities($data,$version,$scanId));
        if($report===null){
            $attempt['state']=self::providerIssueState($reason);$attempt['reason']=$reason??'invalid_nvd_page';
            if($attempt['state']==='no_advisory_list')$attempt['source_updated']=(int)$data['updated'];
            return array($attempt,null);
        }
        $attempt['state']=!empty($report['fresh'])?(self::usable($report)?'parsed':'partial'):'stale';
        $attempt['matches']=count($report['advisories']);
        $attempt['source_updated']=$report['source_updated'];
        if($provider==='nvd'){$attempt['received']=$report['received'];$attempt['total']=$report['provider_total'];$attempt['pages']=1;if($report['partial'])$attempt['reason']=$report['pagination_state'];}
        return array($attempt,$report);
    }

    /** Keep source-specific completeness visible. A second source outage cannot
     * turn a first-source match into a clean report or erase prior usable data. */
    public static function combine(?array $wpv,?array $nvd,array $attempts,string $version,string $scanId): ?array
    {
        if($wpv===null&&$nvd===null)return null;
        $records=array();$cveIndex=array();$otherIndex=array();$partial=false;$malformed=0;$excluded=0;$responded=0;$complete=0;
        foreach(array($wpv,$nvd) as $report){
            if($report===null){$partial=true;continue;}
            ++$responded;if(self::usable($report))++$complete;else $partial=true;
            $malformed+=(int)$report['malformed'];$excluded+=(int)$report['not_applicable'];
            foreach($report['advisories'] as $row){
                $indexes=array();
                foreach($row['cves'] as $cve)if(isset($cveIndex[$cve]))$indexes[$cveIndex[$cve]]=true;
                $other=hash('sha256',$row['name'].'|'.($row['link']??''));
                if(!$row['cves']&&isset($otherIndex[$other]))$indexes[$otherIndex[$other]]=true;
                if(!$indexes){$index=count($records);while(isset($records[$index]))++$index;$records[$index]=$row;}
                else{
                    $ids=array_keys($indexes);$index=array_shift($ids);$records[$index]=self::mergeRecord($records[$index],$row);
                    foreach($ids as $old){if(!isset($records[$old]))continue;$records[$index]=self::mergeRecord($records[$index],$records[$old]);unset($records[$old]);foreach($cveIndex as $key=>$v)if($v===$old)$cveIndex[$key]=$index;}
                }
                foreach($records[$index]['cves'] as $cve)$cveIndex[$cve]=$index;
                if(!$row['cves'])$otherIndex[$other]=$index;
            }
        }
        $records=array_values($records);
        usort($records,static function($a,$b){$k=(int)!empty($b['kev'])<=>(int)!empty($a['kev']);return $k!==0?$k:(($b['score']??-1)<=>($a['score']??-1));});
        // Reserve headroom for metadata and preserve the highest-priority records.
        $retained=array();$bytes=0;
        foreach($records as $row){$size=strlen((string)json_encode($row));if($bytes+$size+1>1500000||count($retained)>=self::MAX_ADVISORIES){$partial=true;break;}$retained[]=$row;$bytes+=$size+1;}
        return array('scan_id'=>$scanId,'version'=>$version,'provider'=>'WPVulnerability + NVD','source_updated'=>$wpv['source_updated']??null,'checked_at'=>gmdate('Y-m-d H:i:s'),'fresh'=>$complete===2,'counts'=>self::countRecords($retained),'malformed'=>$malformed,'not_applicable'=>$excluded,'advisories'=>$retained,'partial'=>$partial,'providers_responded'=>$responded,'providers_complete'=>$complete,'provider_attempts'=>$attempts,'omitted_records'=>count($records)-count($retained));
    }
    public static function vulnerabilities(string $version,string $scanId): ?array
    {
        if (!self::stable($version)) return null;
        list(,$report)=self::queryProvider('wpvulnerability',$version,$scanId);
        return $report;
    }
    public static function vulnerabilityFinding(?array $report): Finding
    {
        if ($report===null) return new Finding('core.audit_vulnerabilities','not_verified','core_audit_vulnerability_unavailable','wpvulnerability','site','unknown',array());
        $c=$report['counts'];$total=array_sum($c);
        $e=array('vulnerability_count'=>$total,'critical_vulnerabilities'=>$c['critical'],'high_vulnerabilities'=>$c['high'],'medium_vulnerabilities'=>$c['medium'],'low_vulnerabilities'=>$c['low'],'unscored_vulnerabilities'=>$c['unscored'],'advisory_malformed'=>$report['malformed'],'advisory_not_applicable'=>$report['not_applicable'],'advisory_data_fresh'=>$report['fresh']);
        if(is_int($report['source_updated']??null))$e['advisory_updated_at']=$report['source_updated'];
        if(isset($report['providers_responded'],$report['providers_complete'])) {
            $e['providers_responded']=$report['providers_responded'];$e['providers_complete']=$report['providers_complete'];$e['advisory_omitted']=$report['omitted_records']??0;
        }
        $e['known_exploited']=count(array_filter($report['advisories'],static function($row){return !empty($row['kev']);}));
        $status=$total>0?($c['critical']>0?'critical':'warning'):(self::usable($report)?'information':'not_verified');
        return new Finding('core.audit_vulnerabilities',$status,$total>0?'core_audit_vulnerability_matches':($status==='information'?'core_audit_vulnerability_none_reported':'core_audit_vulnerability_incomplete'),(isset($report['providers_responded'])?'core_advisory_sources':'wpvulnerability'),'site','limited',$e);
    }
    /** Explicit official version-check request with minimal version/locale/PHP metadata;
     * does not modify native updater cache, schedule events, or download a package. */
    public static function updates(string $version,string $locale,string $scanId): ?array
    {
        if (!self::stable($version)||!preg_match('/\A[A-Za-z0-9_]{2,20}\z/D',$locale)) return null;
        $url='https://api.wordpress.org/core/version-check/1.7/?'.http_build_query(array('version'=>$version,'locale'=>$locale,'php'=>PHP_VERSION),'','&',PHP_QUERY_RFC3986);
        $options=self::options();$options['body']=array('translations'=>'[]');
        $data=self::body(wp_safe_remote_post($url,$options));
        if ($data===null||!isset($data['offers'])||!is_array($data['offers'])||!$data['offers']||count($data['offers'])>32) return null;
        $offers=array();$known=false;
        foreach ($data['offers'] as $offer) {
            if (!is_array($offer)||!is_string($offer['response']??null)) continue;
            $response=$offer['response'];$v=$offer['version']??($offer['current']??null);
            if (!in_array($response,array('latest','upgrade','autoupdate','development'),true)||!self::stable($v)) continue;
            if ($response==='latest'||($response==='upgrade'&&version_compare($v,$version,'>'))) $known=true;
            $offers[]=array('type'=>$response,'version'=>$v);
        }
        if (!$known) return null;
        return array('scan_id'=>$scanId,'version'=>$version,'locale'=>$locale,'checked_at'=>gmdate('Y-m-d H:i:s'),'offers'=>$offers);
    }
    public static function updateFinding(?array $report,?string $version): Finding
    {
        $e=array('fresh_version_response'=>$report!==null);
        if ($version!==null) { $parts=explode('.',$version);$e['major']=(int)$parts[0];$e['minor']=(int)$parts[1];$e['patch']=(int)($parts[2]??0); }
        if ($report===null) return new Finding('core.audit_version','not_verified','core_audit_update_unavailable','wordpress','site','unknown',$e);
        $updates=0;
        foreach ($report['offers'] as $offer) if ($offer['type']==='upgrade'&&version_compare($offer['version'],$report['version'],'>')) ++$updates;
        $e['available_core_updates']=$updates;
        return new Finding('core.audit_version',$updates>0?'warning':'information',$updates>0?'core_audit_update_available':'core_audit_update_none_reported','wordpress','site','limited',$e);
    }
}

<?php
namespace UIBMS\WPInternals\Diagnostics;

if (!defined('ABSPATH')) { exit; }
require_once __DIR__.'/CoreAudit.php';
require_once __DIR__.'/CoreSecurityAudit.php';
require_once __DIR__.'/CoreReportStore.php';
require_once __DIR__.'/CoreIntegrityScan.php';
require_once __DIR__.'/CoreFilesystemSurvey.php';
require_once __DIR__.'/CoreIntelligence.php';
require_once __DIR__.'/Storage.php';
require_once __DIR__.'/CoreAccess.php';

/** One explicit, resumable site-local scan; each POST advances one bounded stage. */
final class CoreWorkflow
{
    const ACTIONS=array('core_audit_quick','core_audit_custom','core_audit_deep','core_audit_continue','core_audit_cancel','core_audit_refresh','core_audit_provider_probe','core_audit_cron_test_start','core_audit_cron_test_cancel','core_audit_function_tests','core_audit_cache_test','core_audit_media_test');
    const ACTIVE=array('quick_a','quick_b','security_audit','updates','manifest','hash','inventory','finalize','file_survey','file_finalize','vulnerabilities','vulnerability_nvd');
    private static $reason='storage_unavailable';
    public static function reason(): string { return self::$reason; }
    private static function refused(string $reason): string { self::$reason=$reason;return 'restricted'; }
    public static function active(?array $session): bool
    { return $session!==null&&in_array($session['phase']??'',self::ACTIVE,true); }
    private static function saveFinding(Finding $finding): string
    {
        global $wpdb;
        return (new Storage($wpdb))->record(static function() use ($finding){return array($finding);},$finding->data()['check_id'] === 'core.audit_version'?'core_official':'');
    }
    private static function collect(array $ids,CoreReportStore $reports,?array &$stats=null): string
    {
        global $wpdb;
        $registry=new Registry();$checks=array();$results=array();
        foreach ($ids as $id) { $check=new CoreAudit($id);$registry->add($check);$checks[$id]=$check; }
        $out=(new Storage($wpdb))->record(static function() use($registry,$ids,$wpdb,&$results){
            $results=Runner::execute($registry,$ids,static function()use($wpdb){return $wpdb->num_queries;});return $results;
        },'core_local');
        if($out==='saved'&&$stats!==null){
            foreach($results as $finding){
                $row=$finding->data();++$stats['recorded'];
                // Warning and coverage are independent: a sampled issue must
                // not hide an incomplete observation from scan accounting.
                $e=json_decode($row['evidence'],true);
                $partial=($row['check_id']==='core.audit_cron'&&isset($e['cron_sample_complete'])&&!$e['cron_sample_complete'])
                    ||($row['check_id']==='core.audit_permissions'&&(($e['permission_unknown']??0)>0||($e['paths_unreadable']??0)>0));
                if($partial||in_array($row['status'],array('not_verified','restricted'),true))++$stats['unavailable'];
            }
        }
        if ($out==='saved'&&isset($checks['core.audit_cron'])) {
            $details=$checks['core.audit_cron']->cronDetails();
            foreach ($results as $finding) {
                $d=$finding->data();
                if ($d['check_id']==='core.audit_cron'&&$details!==null&&strpos($d['code'],'core_audit_cron_')===0) {
                    $reports->put('cron',array('checked_at'=>$d['measured_at'],'metrics'=>json_decode($d['evidence'],true),'events'=>$details,'execution_context'=>$checks['core.audit_cron']->cronObservation()));break;
                }
            }
        }
        return $out;
    }
    private static function commitSession(CoreReportStore $reports,array $session,string $phase): string
    {
        $session['phase']=$phase;$session['updated_at']=gmdate('Y-m-d H:i:s');
        if(!in_array($phase,array('cancelled','invalidated'),true))$session['saved_steps']=(int)($session['saved_steps']??0)+1;
        $reports->put('session',$session);return 'saved';
    }
    public static function continuationDelay(?array $session): int
    {
        if(($session['phase']??'')!=='vulnerability_nvd')return 0;
        return max(0,min(CoreIntelligence::NVD_PAGE_INTERVAL,(int)($session['nvd_next_at']??0)-time()));
    }
    private static function newSession(string $mode,string $phase): array
    {
        return array('scan_id'=>bin2hex(random_bytes(16)),'mode'=>$mode,'phase'=>$phase,
            'version'=>CoreIntegrityScan::version(),'locale'=>CoreIntegrityScan::locale(),'started_at'=>gmdate('Y-m-d H:i:s'),
            'updated_at'=>gmdate('Y-m-d H:i:s'),'saved_steps'=>0,'completed_stages'=>0,'expected'=>0,'processed'=>0,'inventory_entries'=>0,'unavailable_stages'=>0);
    }
    private static function nextAfterIntegrity(array $session): string
    { return 'file_survey'; }
    private static function unavailableIntegrity(): Finding
    { return new Finding('core.audit_integrity','not_verified','core_audit_integrity_unavailable','wordpress_checksums','site','unknown',array()); }

    /** Separate latest/last-complete slots, even if a later Quick check writes
     * a smaller category summary. No heavy inspection from a GET. */
    private static function security(CoreReportStore $reports,?array &$result=null): string
    {
        if(!CoreSecurityAudit::allowed())return self::refused('capability');
        global $wpdb;
        $result=CoreSecurityAudit::inspect($wpdb);
        if($result===null)return self::refused('capability');
        $findings=CoreSecurityAudit::findings($result);
        $reports->put('security_latest',$result);
        if($result['complete'])$reports->put('security_usable',$result);
        return (new Storage($wpdb))->record(static function()use($findings){return $findings;});
    }
    private static function advance(CoreReportStore $reports,array $session): string
    {
        if (!self::active($session)||!CoreAudit::networkAccess()) return 'restricted';
        // Never combine results from a core version/locale change midway through a scan.
        if ($session['version']!==CoreIntegrityScan::version()||$session['locale']!==CoreIntegrityScan::locale()) return self::commitSession($reports,$session,'invalidated');
        $version=$session['version'];$locale=$session['locale'];$id=$session['scan_id'];
        switch ($session['phase']) {
            case 'quick_a':
            case 'quick_b':
                $first=$session['phase']==='quick_a';
                $stats=array('recorded'=>0,'unavailable'=>0);
                $out=self::collect($first?CoreAudit::QUICK_A:CoreAudit::QUICK_B,$reports,$stats);
                if ($out!=='saved') return $out;
                ++$session['completed_stages'];if($stats['unavailable']>0)++$session['unavailable_stages'];
                return self::commitSession($reports,$session,$first?'quick_b':(!empty($session['security_plan'])?'security_audit':'updates'));
            case 'security_audit':
                if(!CoreSecurityAudit::allowed()) { ++$session['completed_stages'];++$session['unavailable_stages'];return self::commitSession($reports,$session,'updates'); }
                $result=null;$out=self::security($reports,$result);
                if($out!=='saved')return $out;
                ++$session['completed_stages'];if(empty($result['complete']))++$session['unavailable_stages'];
                return self::commitSession($reports,$session,'updates');
            case 'updates':
                $result=$version!==null&&$locale!==null?CoreIntelligence::updates($version,$locale,$id):null;
                if ($result!==null) $reports->put('updates',$result);
                $out=self::saveFinding(CoreIntelligence::updateFinding($result,$version));
                if ($out!=='saved') return $out;
                ++$session['completed_stages'];if ($result===null) ++$session['unavailable_stages'];
                return self::commitSession($reports,$session,$session['mode']==='deep'?'manifest':'complete');
            case 'manifest':
                $manifest=$version!==null&&$locale!==null?CoreIntegrityScan::manifest($version,$locale):null;
                if ($manifest===null) {
                    $out=self::saveFinding(self::unavailableIntegrity());
                    if ($out!=='saved') return $out;
                    ++$session['unavailable_stages'];++$session['completed_stages'];
                    return self::commitSession($reports,$session,self::nextAfterIntegrity($session));
                }
                $work=CoreIntegrityScan::start($id,$version,$locale,$manifest);
                $reports->put('working',$work);
                $session['expected']=count($manifest['expected']);
                return self::commitSession($reports,$session,'hash');
            case 'hash':
            case 'inventory':
                $work=$reports->get('working');
                if ($work===null||($work['scan_id']??null)!==$id||($work['version']??null)!==$version||($work['locale']??null)!==$locale) return self::refused('working_state_missing');
                // A failed session metadata write after a successful working-state write is recoverable.
                if (in_array($work['phase']??'',array('hash','inventory'),true)) {
                    $next=CoreIntegrityScan::slice($work);
                    if($next===$work)return self::refused('no_progress');
                    $work=$next;
                }
                $reports->put('working',$work);
                $session['processed']=$work['cursor'];$session['expected']=count($work['expected']);$session['inventory_entries']=$work['inventory_count'];$session['checksum_bytes']=$work['bytes'];
                return self::commitSession($reports,$session,in_array($work['phase'],array('hash','inventory'),true)?$work['phase']:'finalize');
            case 'finalize':
                $work=$reports->get('working');
                if ($work===null||($work['scan_id']??null)!==$id||!in_array($work['phase']??'',array('complete','unavailable'),true)) return 'restricted';
                $result=CoreIntegrityScan::report($work);
                $reports->rotate('integrity',$result);
                $finding=CoreIntegrityScan::finding($result);
                $out=self::saveFinding($finding);
                if ($out!=='saved') return $out;
                ++$session['completed_stages'];if (!CoreIntegrityScan::complete($result)) ++$session['unavailable_stages'];
                return self::commitSession($reports,$session,self::nextAfterIntegrity($session));
            case 'file_survey':
                $work=$reports->get('file_work');
                if(!is_array($work)||($work['scan_id']??null)!==$id)$work=CoreFilesystemSurvey::start($id,$version,$locale);
                if(($work['format']??null)!==CoreFilesystemSurvey::FORMAT||($work['version']??null)!==$version||($work['locale']??null)!==$locale)return 'restricted';
                if($work['phase']==='survey'){
                    $next=CoreFilesystemSurvey::slice($work);
                    if($next===$work)return self::refused('no_progress');
                    $work=$next;
                }
                $reports->put('file_work',$work);
                $session['file_entries']=$work['visited'];$session['file_bytes']=$work['bytes'];$session['file_dirs_done']=$work['dir_index'];
                return self::commitSession($reports,$session,$work['phase']==='complete'?'file_finalize':'file_survey');
            case 'file_finalize':
                $work=$reports->get('file_work');
                if(!is_array($work)||($work['scan_id']??null)!==$id||($work['phase']??null)!=='complete')return self::refused('working_state_missing');
                $result=$reports->get('file_latest');
                if(!is_array($result)||($result['scan_id']??null)!==$id){
                    $result=CoreFilesystemSurvey::summarize($work,$reports->get('file_baseline'));
                    $sample=(new CoreAudit('core.audit_permissions'))->run()->data();
                    $result['fixed_path_sample']=json_decode($sample['evidence'],true);
                    $reports->put('file_latest',$result);
                }
                if($result['complete']){
                    $reports->put('file_usable',$result);
                    $reports->put('file_baseline',CoreFilesystemSurvey::baseline($work,$result));
                }
                $out=self::saveFinding(CoreFilesystemSurvey::finding($result));
                if($out!=='saved')return $out;
                ++$session['completed_stages'];if(!$result['complete'])++$session['unavailable_stages'];
                return self::commitSession($reports,$session,$session['mode']==='deep'?'vulnerabilities':'complete');
            case 'vulnerabilities':
                list($attempt,$result)=CoreIntelligence::queryProvider('wpvulnerability',$version,$id);
                $reports->put('probe_wpvulnerability',$attempt);
                if(CoreIntelligence::usable($result))$reports->put('vulnerabilities_wpv',$result);
                $reports->put('advisory_work',array('scan_id'=>$id,'version'=>$version,'wpv'=>$result,'attempt'=>$attempt));
                ++$session['completed_stages'];if(!CoreIntelligence::usable($result))++$session['unavailable_stages'];
                return self::commitSession($reports,$session,'vulnerability_nvd');
            case 'vulnerability_nvd':
                $work=$reports->get('advisory_work');
                if(!is_array($work)||($work['scan_id']??null)!==$id||($work['version']??null)!==$version)return 'restricted';
                // The existing work slot is version/scan scoped; old v0.0.26 work is
                // compatible. Persist each page before requesting another one.
                $nvd=$work['nvd']??null;
                if(empty($work['nvd_done'])){
                    $notBefore=(int)($work['nvd_next_at']??0);
                    if($notBefore>time()){
                        if((int)($session['nvd_next_at']??0)!==$notBefore){
                            $session['nvd_next_at']=$notBefore;$session['nvd_pages']=$nvd['pages']??0;$session['nvd_received']=$nvd['received']??0;$session['nvd_total']=$nvd['provider_total']??0;
                            return self::commitSession($reports,$session,'vulnerability_nvd');
                        }
                        return 'saved';
                    }
                    $offset=is_array($nvd)?(int)$nvd['next_index']:0;
                    list($attempt,$page)=CoreIntelligence::queryProvider('nvd',$version,$id,$offset);
                    if($page!==null)$nvd=CoreIntelligence::appendNvd($nvd,$page);
                    elseif(is_array($nvd)){
                        $nvd['partial']=true;$nvd['pagination_state']='page_failed';
                        $attempt['last_page_state']=$attempt['state'];
                        $attempt['state']='partial';$attempt['reason']='page_failed';
                    }
                    if(is_array($nvd)){
                        $attempt['matches']=count($nvd['advisories']);
                        $attempt['received']=$nvd['received'];$attempt['total']=$nvd['provider_total'];$attempt['pages']=$nvd['pages'];
                        if($page!==null){
                            $attempt['state']=CoreIntelligence::usable($nvd)?'parsed':(!empty($nvd['fresh'])?'partial':'stale');
                            $attempt['reason']=$nvd['pagination_state'];
                        }
                    }
                    $more=is_array($nvd)&&$nvd['pagination_state']==='more_pages';
                    $work['nvd']=$nvd;$work['nvd_attempt']=$attempt;$work['nvd_done']=!$more;
                    $work['nvd_next_at']=$more?time()+CoreIntelligence::NVD_PAGE_INTERVAL:0;
                    // Bound the entire persisted normalized work, including older WPV results.
                    if(strlen((string)json_encode($work,JSON_UNESCAPED_SLASHES|JSON_PRESERVE_ZERO_FRACTION))>CoreReportStore::MAX_BYTES){
                        if(!is_array($nvd))return 'restricted';
                        $nvd['partial']=true;$nvd['pagination_state']='storage_limit';
                        $nvd['seen_ids']=array();
                        while($nvd['advisories']&&strlen((string)json_encode(array_merge($work,array('nvd'=>$nvd)),JSON_UNESCAPED_SLASHES|JSON_PRESERVE_ZERO_FRACTION))>CoreReportStore::MAX_BYTES){
                            array_pop($nvd['advisories']);
                        }
                        $nvd['counts']=array('critical'=>0,'high'=>0,'medium'=>0,'low'=>0,'unscored'=>0);
                        foreach($nvd['advisories'] as $row){$s=$row['score']??null;++$nvd['counts'][$s===null?'unscored':($s>=9?'critical':($s>=7?'high':($s>=4?'medium':'low')))];}
                        $attempt['state']='partial';$attempt['reason']='storage_limit';$attempt['matches']=count($nvd['advisories']);
                        $work['nvd']=$nvd;$work['nvd_attempt']=$attempt;$work['nvd_done']=true;$work['nvd_next_at']=0;$more=false;
                    }
                    $reports->put('advisory_work',$work);
                    $reports->put('probe_nvd',$attempt);
                    $session['nvd_pages']=$nvd['pages']??0;$session['nvd_received']=$nvd['received']??0;$session['nvd_total']=$nvd['provider_total']??0;
                    $session['nvd_next_at']=$work['nvd_next_at'];
                    if($more)return self::commitSession($reports,$session,'vulnerability_nvd');
                }else{
                    $attempt=$work['nvd_attempt']??null;
                    if(!is_array($attempt))return 'restricted';
                    $reports->put('probe_nvd',$attempt);
                }
                $session['nvd_pages']=$nvd['pages']??0;$session['nvd_received']=$nvd['received']??0;$session['nvd_total']=$nvd['provider_total']??0;$session['nvd_next_at']=0;
                if(CoreIntelligence::usable($nvd))$reports->put('vulnerabilities_nvd',$nvd);
                $result=$version!==null?CoreIntelligence::combine($work['wpv']??null,$nvd,array($work['attempt'],$attempt),$version,$id):null;
                if($result!==null)$reports->rotate('vulnerabilities',$result);
                $finding=CoreIntelligence::vulnerabilityFinding($result);
                $out=self::saveFinding($finding);
                if($out!=='saved')return $out;
                ++$session['completed_stages'];if(!CoreIntelligence::usable($nvd))++$session['unavailable_stages'];
                return self::commitSession($reports,$session,'complete');
        }
        return 'restricted';
    }

    public static function run(string $action,string $choice='',string $scanId=''): string
    {
        self::$reason='storage_unavailable';
        if (!current_user_can('manage_options')||!in_array($action,self::ACTIONS,true)) return self::refused('capability');
        if ($action==='core_audit_custom'&&!in_array($choice,CoreAudit::CATEGORIES,true)) return 'restricted';
        if(in_array($action,array('core_audit_function_tests','core_audit_cache_test','core_audit_media_test'),true)){
            require_once __DIR__.'/CoreFunctionTests.php';
            if(!CoreFunctionTests::allowed())return self::refused('capability');
            return CoreFunctionTests::run($action);
        }
        if(in_array($action,array('core_audit_cron_test_start','core_audit_cron_test_cancel'),true)){
            require_once __DIR__.'/CoreCronProbe.php';
            if(!CoreCronProbe::allowed())return self::refused('capability');
            return $action==='core_audit_cron_test_start'?CoreCronProbe::start():CoreCronProbe::cancel($choice);
        }
        if (!CoreAccess::network() && (in_array($action,array('core_audit_deep','core_audit_continue','core_audit_cancel','core_audit_refresh','core_audit_provider_probe'),true) || ($action==='core_audit_custom' && in_array($choice,CoreAccess::NETWORK_CHECKS,true)))) return self::refused('capability');
        try {
            global $wpdb;
            return (new CoreReportStore($wpdb))->exclusive(static function(CoreReportStore $reports)use($action,$choice,$scanId){
                $session=$reports->get('session');
                // Independent explicit provider test: no scan advancement, findings or report replacement.
                if($action==='core_audit_provider_probe'){
                    if(!CoreAudit::networkAccess()||!in_array($choice,CoreIntelligence::PROVIDERS,true))return 'restricted';
                    list($attempt,)=CoreIntelligence::queryProvider($choice,CoreIntegrityScan::version(),bin2hex(random_bytes(16)));
                    $reports->put('probe_'.$choice,$attempt);
                    return 'saved';
                }
                if (in_array($action,array('core_audit_continue','core_audit_cancel'),true)) {
                    if (!CoreAudit::networkAccess())return self::refused('capability');
                    if(!self::active($session)||!preg_match('/\A[a-f0-9]{32}\z/D',$scanId)||($session['scan_id']??null)!==$scanId)return self::refused('session_changed');
                    if ($action==='core_audit_cancel') return self::commitSession($reports,$session,'cancelled');
                    return self::advance($reports,$session);
                }
                // The same request lock serializes quick and deep work. A quick
                // check never replaces the long-scan session.
                if ($action==='core_audit_quick') {
                    $quick=array('scan_id'=>bin2hex(random_bytes(16)),'started_at'=>gmdate('Y-m-d H:i:s'),'updated_at'=>gmdate('Y-m-d H:i:s'),'state'=>'running','recorded'=>0,'unavailable'=>0,'intended'=>count(CoreAudit::QUICK_A)+count(CoreAudit::QUICK_B));
                    $reports->put('quick_latest',$quick);
                    $out=self::collect(CoreAudit::QUICK_A,$reports,$quick);
                    if($out==='saved')$out=self::collect(CoreAudit::QUICK_B,$reports,$quick);
                    $quick['updated_at']=gmdate('Y-m-d H:i:s');
                    $quick['state']=$out!=='saved'?'incomplete':($quick['unavailable']>0||$quick['recorded']!==$quick['intended']?'partial':'complete');
                    $reports->put('quick_latest',$quick);
                    return $out;
                }
                if (CoreAccess::network() && self::active($session)) return 'busy';
                if($action==='core_audit_custom'&&in_array($choice,array('core.audit_security','core.audit_roles'),true)&&CoreSecurityAudit::allowed())return self::security($reports);
                if ($action==='core_audit_custom'&&!in_array($choice,array('core.audit_integrity','core.audit_permissions','core.audit_vulnerabilities'),true)) return self::collect(array($choice),$reports);
                if (!CoreAudit::networkAccess()) return 'restricted';
                if ($action==='core_audit_deep') { $session=self::newSession('deep','quick_a');$session['security_plan']=true; }
                elseif ($action==='core_audit_refresh') $session=self::newSession('updates','updates');
                elseif ($choice==='core.audit_permissions') $session=self::newSession('permissions','file_survey');
                elseif ($choice==='core.audit_integrity') $session=self::newSession('integrity','manifest');
                elseif ($choice==='core.audit_vulnerabilities') $session=self::newSession('vulnerabilities','vulnerabilities');
                else return 'restricted';
                $reports->put('session',$session);
                return self::advance($reports,$session);
            });
        } catch (\Throwable $e) { return 'restricted'; }
    }

    private static function securitySlots(): array { return CoreReportStore::SECURITY_KEYS; }
    public static function read(string $detail='',string $history=''): array
    {
        if (!current_user_can('manage_options')) return array();
        try {
            global $wpdb;
            $out=array();
            $reports=new CoreReportStore($wpdb);
            $out['quick']=$reports->get('quick_latest');
            if (CoreAudit::networkAccess()) {
                $out['session']=$reports->get('session');
                $out['providers']=array();
                foreach(CoreIntelligence::PROVIDERS as $provider)$out['providers'][$provider]=$reports->get('probe_'.$provider);
                if (in_array($detail,array('integrity','integrity_previous','vulnerabilities','vulnerabilities_previous','vulnerabilities_wpv','vulnerabilities_nvd','cron','updates','file_latest','file_usable'),true)) {
                    $out['detail_key']=$detail;$out['detail']=$reports->get($detail);
                }
            } elseif ($detail==='cron') { $out['detail_key']='cron';$out['detail']=$reports->get('cron'); }
            if($detail==='functions'&&CoreAudit::networkAccess()){
                require_once __DIR__.'/CoreFunctionTests.php';
                if(CoreFunctionTests::allowed()){
                    $out['detail_key']='functions';$out['function_reports']=CoreFunctionTests::read();
                    $out['function_related']=array();
                    $saved=(new Storage($wpdb))->recent();
                    foreach($saved['findings']??array() as $row){
                        $id=$row['check_id']??'';
                        if(in_array($id,array('database.connection','health.rest_availability','health.loopback_requests','health.dotorg_communication'),true))$out['function_related'][$id]=$row;
                    }
                }
            }
            if($detail==='cron'&&CoreAudit::networkAccess()){
                require_once __DIR__.'/CoreCronProbe.php';$out['cron_probe']=CoreCronProbe::read();
            }
            if(CoreSecurityAudit::allowed()&&in_array($detail,self::securitySlots(),true)) { $out['detail_key']=$detail;$out['detail']=$reports->get($detail); }
            if (in_array($history,CoreAudit::CATEGORIES,true)) { $out['history_key']=$history;$out['history']=(new Storage($wpdb))->history($history);$out['history']=array_values(array_filter($out['history'],array(CoreAccess::class,'visible'))); }
            return $out;
        } catch (\Throwable $e) { return array(); }
    }
}

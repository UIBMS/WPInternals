<?php
namespace UIBMS\WPInternals\Diagnostics;

if (!defined('ABSPATH')) { exit; }
require_once __DIR__.'/CoreAudit.php';
require_once __DIR__.'/CoreReportStore.php';
require_once __DIR__.'/CoreIntegrityScan.php';
require_once __DIR__.'/CoreIntelligence.php';
require_once __DIR__.'/Storage.php';

/** One explicit, resumable site-local scan; each POST advances one bounded stage. */
final class CoreWorkflow
{
    const ACTIONS=array('core_audit_quick','core_audit_custom','core_audit_deep','core_audit_continue','core_audit_cancel','core_audit_refresh','core_audit_provider_probe');
    const ACTIVE=array('quick_a','quick_b','updates','manifest','hash','inventory','finalize','vulnerabilities','vulnerability_nvd');
    public static function active(?array $session): bool
    { return $session!==null&&in_array($session['phase']??'',self::ACTIVE,true); }
    private static function saveFinding(Finding $finding): string
    {
        global $wpdb;
        return (new Storage($wpdb))->record(static function() use ($finding){return array($finding);});
    }
    private static function collect(array $ids,CoreReportStore $reports): string
    {
        global $wpdb;
        $registry=new Registry();$checks=array();$results=array();
        foreach ($ids as $id) { $check=new CoreAudit($id);$registry->add($check);$checks[$id]=$check; }
        $out=(new Storage($wpdb))->record(static function() use($registry,$ids,$wpdb,&$results){
            $results=Runner::execute($registry,$ids,static function()use($wpdb){return $wpdb->num_queries;});return $results;
        });
        if ($out==='saved'&&isset($checks['core.audit_cron'])) {
            $details=$checks['core.audit_cron']->cronDetails();
            foreach ($results as $finding) {
                $d=$finding->data();
                if ($d['check_id']==='core.audit_cron'&&$details!==null&&strpos($d['code'],'core_audit_cron_')===0) {
                    $reports->put('cron',array('checked_at'=>$d['measured_at'],'metrics'=>json_decode($d['evidence'],true),'events'=>$details));break;
                }
            }
        }
        return $out;
    }
    private static function commitSession(CoreReportStore $reports,array $session,string $phase): string
    {
        $session['phase']=$phase;$session['updated_at']=gmdate('Y-m-d H:i:s');
        $reports->put('session',$session);return 'saved';
    }
    private static function newSession(string $mode,string $phase): array
    {
        return array('scan_id'=>bin2hex(random_bytes(16)),'mode'=>$mode,'phase'=>$phase,
            'version'=>CoreIntegrityScan::version(),'locale'=>CoreIntegrityScan::locale(),'started_at'=>gmdate('Y-m-d H:i:s'),
            'updated_at'=>gmdate('Y-m-d H:i:s'),'completed_stages'=>0,'expected'=>0,'processed'=>0,'inventory_entries'=>0,'unavailable_stages'=>0);
    }
    private static function nextAfterIntegrity(array $session): string
    { return $session['mode']==='deep'?'vulnerabilities':'complete'; }
    private static function unavailableIntegrity(): Finding
    { return new Finding('core.audit_integrity','not_verified','core_audit_integrity_unavailable','wordpress_checksums','site','unknown',array()); }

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
                $out=self::collect($first?CoreAudit::QUICK_A:CoreAudit::QUICK_B,$reports);
                if ($out!=='saved') return $out;
                ++$session['completed_stages'];
                return self::commitSession($reports,$session,$first?'quick_b':'updates');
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
                if ($work===null||($work['scan_id']??null)!==$id||($work['version']??null)!==$version||($work['locale']??null)!==$locale) return 'restricted';
                // A failed session metadata write after a successful working-state write is recoverable.
                if (in_array($work['phase']??'',array('hash','inventory'),true)) $work=CoreIntegrityScan::slice($work);
                $reports->put('working',$work);
                $session['processed']=$work['cursor'];$session['expected']=count($work['expected']);$session['inventory_entries']=$work['inventory_count'];
                return self::commitSession($reports,$session,in_array($work['phase'],array('hash','inventory'),true)?$work['phase']:'finalize');
            case 'finalize':
                $work=$reports->get('working');
                if ($work===null||($work['scan_id']??null)!==$id||!in_array($work['phase']??'',array('complete','unavailable'),true)) return 'restricted';
                $result=CoreIntegrityScan::report($work);
                $reports->rotate('integrity',$result);
                $finding=CoreIntegrityScan::finding($result);
                $out=self::saveFinding($finding);
                if ($out!=='saved') return $out;
                ++$session['completed_stages'];if ($finding->data()['status']==='not_verified') ++$session['unavailable_stages'];
                return self::commitSession($reports,$session,self::nextAfterIntegrity($session));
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
                list($attempt,$nvd)=CoreIntelligence::queryProvider('nvd',$version,$id);
                $reports->put('probe_nvd',$attempt);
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
        if (!current_user_can('manage_options')||!in_array($action,self::ACTIONS,true)) return 'restricted';
        if ($action==='core_audit_custom'&&!in_array($choice,CoreAudit::CATEGORIES,true)) return 'restricted';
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
                    if (!CoreAudit::networkAccess()||!self::active($session)||!preg_match('/\A[a-f0-9]{32}\z/D',$scanId)||($session['scan_id']??null)!==$scanId) return 'restricted';
                    if ($action==='core_audit_cancel') return self::commitSession($reports,$session,'cancelled');
                    return self::advance($reports,$session);
                }
                if (self::active($session)) return 'busy';
                if ($action==='core_audit_quick') {
                    $out=self::collect(CoreAudit::QUICK_A,$reports);
                    return $out==='saved'?self::collect(CoreAudit::QUICK_B,$reports):$out;
                }
                if ($action==='core_audit_custom'&&!in_array($choice,array('core.audit_integrity','core.audit_vulnerabilities'),true)) return self::collect(array($choice),$reports);
                if (!CoreAudit::networkAccess()) return 'restricted';
                if ($action==='core_audit_deep') $session=self::newSession('deep','quick_a');
                elseif ($action==='core_audit_refresh') $session=self::newSession('updates','updates');
                elseif ($choice==='core.audit_integrity') $session=self::newSession('integrity','manifest');
                elseif ($choice==='core.audit_vulnerabilities') $session=self::newSession('vulnerabilities','vulnerabilities');
                else return 'restricted';
                $reports->put('session',$session);
                return self::advance($reports,$session);
            });
        } catch (\Throwable $e) { return 'restricted'; }
    }

    public static function read(string $detail='',string $history=''): array
    {
        if (!current_user_can('manage_options')) return array();
        try {
            global $wpdb;
            $out=array();
            $reports=new CoreReportStore($wpdb);
            if (CoreAudit::networkAccess()) {
                $out['session']=$reports->get('session');
                $out['providers']=array();
                foreach(CoreIntelligence::PROVIDERS as $provider)$out['providers'][$provider]=$reports->get('probe_'.$provider);
                if (in_array($detail,array('integrity','integrity_previous','vulnerabilities','vulnerabilities_previous','vulnerabilities_wpv','vulnerabilities_nvd','cron','updates'),true)) {
                    $out['detail_key']=$detail;$out['detail']=$reports->get($detail);
                }
            } elseif ($detail==='cron') { $out['detail_key']='cron';$out['detail']=$reports->get('cron'); }
            if (in_array($history,CoreAudit::CATEGORIES,true)) { $out['history_key']=$history;$out['history']=(new Storage($wpdb))->history($history); }
            return $out;
        } catch (\Throwable $e) { return array(); }
    }
}

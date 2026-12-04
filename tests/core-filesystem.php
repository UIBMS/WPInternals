<?php
// WPDI-02 isolated filesystem fixtures. No live paths, content or network.
$root=sys_get_temp_dir().'/wpi-files-'.bin2hex(random_bytes(6));mkdir($root);mkdir($root.'/wp-admin');mkdir($root.'/wp-includes');mkdir($root.'/wp-includes/nested');mkdir($root.'/wp-content');
define('ABSPATH',$root.'/');
require dirname(__DIR__).'/wp-internals/src/Diagnostics/CoreFilesystemSurvey.php';
use UIBMS\WPInternals\Diagnostics\CoreFilesystemSurvey as Survey;
function fexpect($ok,$msg){if(!$ok){fwrite(STDERR,"FAIL: ".$msg.PHP_EOL);exit(1);}}
function runSurvey($id,$version='6.4.3'){
    $w=Survey::start($id,$version,'en_US');
    for($i=0;$i<150&&$w['phase']==='survey';++$i)$w=json_decode(json_encode(Survey::slice($w)),true);
    fexpect($w['phase']==='complete','Bounded survey completed');
    return $w;
}
try{
    file_put_contents($root.'/wp-settings.php','core');
    file_put_contents($root.'/wp-includes/nested/change.php','initial');
    file_put_contents($root.'/wp-includes/nested/remove.php','old');
    file_put_contents($root.'/wp-admin/mode.php','same');
    file_put_contents($root.'/wp-config.php','PRIVATE_CONFIG_CONTENT');
    file_put_contents($root.'/wp-content/private.php','PRIVATE_UPLOAD');
    file_put_contents($root.'/private.sql','PRIVATE_BACKUP');
    chmod($root.'/wp-admin/mode.php',0644);
    for($i=0;$i<115;++$i)file_put_contents($root.'/wp-includes/nested/fixture-'.$i.'.php','fixture');
    $w=Survey::start(str_repeat('a',32),'6.4.3','en_US');$w=Survey::slice($w);
    fexpect($w['phase']==='survey'&&$w['visited']<=100,'First slice bounded');
    for($i=0;$i<150&&$w['phase']==='survey';++$i)$w=json_decode(json_encode(Survey::slice($w)),true);
    $r=Survey::summarize($w,null);$base=Survey::baseline($w,$r);
    fexpect($r['complete']&&$r['comparison']==='no_baseline'&&$r['counts']['survey_hashed']===119,'Complete first snapshot, no fabricated changes');
    fexpect(!isset($w['records']['wp-config.php'])&&!isset($w['records']['wp-content/private.php'])&&!isset($w['records']['private.sql'])&&!isset($w['records']['wp-content']),'Sensitive and non-core scope excluded');
    fexpect(strpos(json_encode($w),'PRIVATE_')===false&&strpos(json_encode($r),$root)===false,'No source contents or absolute paths');
    file_put_contents($root.'/wp-includes/nested/change.php','changed');
    unlink($root.'/wp-includes/nested/remove.php');
    file_put_contents($root.'/wp-includes/nested/new.php','new');
    chmod($root.'/wp-admin/mode.php',0666);
    $w2=runSurvey(str_repeat('b',32));$r2=Survey::summarize($w2,$base);
    fexpect($r2['complete']&&$r2['comparison']==='complete'&&$r2['change_counts']['content']===1&&$r2['change_counts']['added']===1&&$r2['change_counts']['removed']===1&&$r2['change_counts']['mode']===1,'Content, add/remove and mode differences');
    fexpect(in_array('world_write',$r2['issues']['wp-admin/mode.php'][2],true)&&Survey::finding($r2)->data()['status']==='warning','Other-write warning');
    $base2=Survey::baseline($w2,$r2);
    $same=Survey::summarize(runSurvey(str_repeat('c',32)),$base2);
    fexpect($same['comparison']==='complete'&&$same['change_total']===0,'No changes on stable complete survey');
    $other=Survey::summarize(runSurvey(str_repeat('d',32),'6.4.4'),$base2);
    fexpect($other['comparison']==='incompatible'&&!isset(json_decode(Survey::finding($other)->data()['evidence'],true)['survey_changes']),'Upgrade baseline not compared');
    symlink($root.'/wp-content',$root.'/wp-includes/link');
    unlink($root.'/wp-includes/nested/new.php');
    $partial=Survey::summarize(runSurvey(str_repeat('e',32)),$base2);
    fexpect(!$partial['complete']&&$partial['comparison']==='partial'&&$partial['change_counts']['removed']===0&&$partial['counts']['survey_links']===1,'Unfollowed link and incomplete absence not removal');
    fexpect(!isset($partial['changes']['wp-includes/link/private.php']),'No symlink traversal');
    unlink($root.'/wp-includes/link');
    $h=fopen($root.'/wp-includes/segmented.php','wb');ftruncate($h,8388609);fclose($h);
    $w=Survey::start(str_repeat('f',32),'6.4.3','en_US');$sawChunk=false;
    for($i=0;$i<150&&$w['phase']==='survey';++$i){
        $prior=$w['bytes'];$w=json_decode(json_encode(Survey::slice($w)),true);
        fexpect($w['bytes']-$prior<=8388609,'Segmented read remains within slice budget');
        if(is_array($w['large']??null))$sawChunk=true;
    }
    $seg=Survey::summarize($w,null);$segBase=Survey::baseline($w,$seg);
    fexpect($sawChunk&&$seg['complete']&&strpos($w['records']['wp-includes/segmented.php'][3],'seg1:')===0,'Large file fingerprint resumes across slices');
    $h=fopen($root.'/wp-includes/segmented.php','r+b');fseek($h,8388608);fwrite($h,'x');fclose($h);
    $changed=Survey::summarize(runSurvey(str_repeat('2',32)),$segBase);
    fexpect($changed['complete']&&in_array('content',$changed['changes']['wp-includes/segmented.php']??array(),true),'Segmented content difference detected');
    // A changed file during a segmented read cannot become a verified fingerprint.
    $w=Survey::start(str_repeat('3',32),'6.4.3','en_US');
    for($i=0;$i<150&&$w['phase']==='survey'&&!is_array($w['large']??null);++$i)$w=Survey::slice($w);
    fexpect(is_array($w['large']??null),'Pending large fingerprint exists');
    $h=fopen($root.'/wp-includes/segmented.php','ab');fwrite($h,'changed-during-scan');fclose($h);
    for($i=0;$i<150&&$w['phase']==='survey';++$i)$w=Survey::slice($w);
    fexpect(!Survey::summarize($w,null)['complete'],'Changed segmented file remains unverified');
    unlink($root.'/wp-includes/segmented.php');
    $h=fopen($root.'/wp-includes/oversize.php','wb');ftruncate($h,Survey::MAX_LARGE_FILE+1);fclose($h);
    $large=Survey::summarize(runSurvey(str_repeat('4',32)),null);
    fexpect(!$large['complete']&&$large['counts']['survey_hash_unverified']===1,'Oversized file unverified, not read');
    $w=Survey::start(str_repeat('1',32),'6.4.3','en_US');$w['root_identity']=str_repeat('0',64);$w=Survey::slice($w);
    fexpect($w['phase']==='complete'&&!Survey::summarize($w,null)['complete'],'Changed root invalidates observation');
    echo "PASS: WPDI-02 bounded recursive survey, persisted slices, SHA-256 changes, mode bits, privacy, incomplete coverage and safe scope.\n";
}finally{
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $entry){if($entry->isLink()||$entry->isFile())unlink($entry->getPathname());elseif($entry->isDir())rmdir($entry->getPathname());}
    rmdir($root);
}

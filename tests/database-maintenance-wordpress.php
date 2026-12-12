<?php
// Destructive operations are permitted ONLY against this disposable CI site.
if(!defined('ABSPATH')||!defined('WP_CLI')||!WP_CLI||getenv('WPI_DISPOSABLE_TEST_SITE')!=='yes')exit(1);
require_once WP_PLUGIN_DIR.'/wp-internals/src/Diagnostics/DatabaseMaintenance.php';
use UIBMS\WPInternals\Diagnostics\DatabaseMaintenance as Work;
function maint($ok,$message){if(!$ok)WP_CLI::error('POL-06: '.$message);}
function denied(callable $fn,string $code){try{$fn();}catch(RuntimeException $e){maint($e->getMessage()===$code,'Expected '.$code.', received '.$e->getMessage());return;}maint(false,'Expected denial '.$code);}
global $wpdb;
maint($wpdb->prefix==='wpi_ci_'&&!is_multisite(),'Disposable custom prefix');
wp_set_current_user(get_user_by('login','ci_admin')->ID);
$w=new Work($wpdb);
function dbid($table,$field,$where,$value){global $wpdb;return (int)$wpdb->get_var($wpdb->prepare("SELECT $field FROM $table WHERE $where=%s LIMIT 1",$value));}
function actual($table,$field,$id){global $wpdb;return $wpdb->get_var($wpdb->prepare("SELECT $field FROM $table WHERE $field=%d LIMIT 1",$id))!==null;}
function plan($w,$op,$id,$second=0,$keep=5){
    $cursor=$op==='orphan_relationships'?$id.':'.max(0,$second-1):max(0,$id-1).':0';
    return $w->preview(array('operation'=>$op,'cursor'=>$cursor,'keep'=>$keep));
}
function contains($p,$id){return in_array($id,array_column($p['items'],'id'),true);}
function runPlan($w,$p,$n){
    maint(count($p['items'])===$n,'Exact preview count for '.$p['selection']['operation'].': '.count($p['items']));
    $r=$w->execute($p['token'],true,true);
    maint($r['state']==='completed'&&$r['done']===$n,'Verified result '.$p['selection']['operation'].' '.json_encode($r));
    denied(static function()use($w,$p){$w->execute($p['token'],true,true);},'stale');return $r;
}
function makePost($status,$type='post',$parent=0,$name='',$author=0){
    global $wpdb;
    $id=wp_insert_post(array('post_type'=>$type,'post_status'=>$status,'post_title'=>'POL06 synthetic fixture','post_content'=>'PRIVATE_POL06_CONTENT','post_parent'=>$parent,'post_name'=>$name,'post_author'=>$author?:get_current_user_id()),true);
    maint(!is_wp_error($id)&&$id>0,'Seed post');
    return $id;
}
function agePost($id,$days){global $wpdb;$date=gmdate('Y-m-d H:i:s',time()-$days*86400);$wpdb->update($wpdb->posts,array('post_modified_gmt'=>$date,'post_date_gmt'=>$date),array('ID'=>$id));clean_post_cache($id);}
maint(!get_option(Work::PLAN)&&!get_option(Work::AUDIT),'No plan or audit from normal GET/observations');
$parent=makePost('draft');$published=makePost('publish');$trash=makePost('trash');$protected=makePost('trash');$child=makePost('draft','page',$protected);
$old=makePost('auto-draft');agePost($old,10);$recent=makePost('auto-draft');
$p=plan($w,'auto_drafts',$old);maint(contains($p,$old)&&!contains($p,$recent)&&!contains($p,$published),'Old auto-draft only');
denied(static function()use($w,$p){$w->execute($p['token'],true,false);},'confirmation');
maint(actual($wpdb->posts,'ID',$old),'Missing backup no mutation');runPlan($w,$p,1);
maint(!actual($wpdb->posts,'ID',$old)&&actual($wpdb->posts,'ID',$recent),'Native auto-draft removal');
$p=plan($w,'trash_posts',$trash);maint(contains($p,$trash)&&!contains($p,$protected),'Trash parent with child excluded');
$wpdb->update($wpdb->posts,array('post_status'=>'draft'),array('ID'=>$trash));clean_post_cache($trash);
denied(static function()use($w,$p){$w->execute($p['token'],true,true);},'stale');
maint(actual($wpdb->posts,'ID',$trash),'Changed preview cannot delete');
$wpdb->update($wpdb->posts,array('post_status'=>'trash'),array('ID'=>$trash));clean_post_cache($trash);
$p=plan($w,'trash_posts',$trash);
$expired=$p;$expired['at']=time()-Work::TTL-1;update_option(Work::PLAN,wp_json_encode($expired),false);
denied(static function()use($w,$p){$w->execute($p['token'],true,true);},'stale');
maint(actual($wpdb->posts,'ID',$trash),'Expired preview cannot delete');
$p=plan($w,'trash_posts',$trash);$w->cancel($p['token']);
denied(static function()use($w,$p){$w->execute($p['token'],true,true);},'stale');
$p=plan($w,'trash_posts',$trash);runPlan($w,$p,1);
maint(!actual($wpdb->posts,'ID',$trash)&&actual($wpdb->posts,'ID',$protected)&&actual($wpdb->posts,'ID',$child)&&actual($wpdb->posts,'ID',$published),'Trash and protected content');
$rev=array();for($i=0;$i<5;$i++)$rev[]=makePost('inherit','revision',$parent,$parent.'-revision-v1');
$auto1=makePost('inherit','revision',$parent,$parent.'-autosave-v1');agePost($auto1,40);
$auto2=makePost('inherit','revision',$parent,$parent.'-autosave-v2');agePost($auto2,1);
// Ensure the fixture uses exact native autosave markers, regardless of slug filters.
$wpdb->update($wpdb->posts,array('post_name'=>$parent.'-autosave-v1'),array('ID'=>$auto1));clean_post_cache($auto1);
$wpdb->update($wpdb->posts,array('post_name'=>$parent.'-autosave-v2'),array('ID'=>$auto2));clean_post_cache($auto2);
maint(!current_user_can('delete_post',$rev[0])&&current_user_can('edit_post',$parent)&&current_user_can('delete_post',$parent),'Native revision permission maps to parent, direct delete_post denied');
$p=plan($w,'revisions',$rev[0],0,3);
maint(array_column($p['items'],'id')===array_slice($rev,0,2),'Retain three newest regular revisions, autosaves excluded; observed IDs '.json_encode(array_column($p['items'],'id')).' expected '.json_encode(array_slice($rev,0,2)));
runPlan($w,$p,2);
foreach(array_slice($rev,2) as $id)maint(actual($wpdb->posts,'ID',$id),'Retained revision');
$p=plan($w,'autosaves',$auto1);maint(contains($p,$auto1)&&!contains($p,$auto2),'Old superseded autosave only');runPlan($w,$p,1);
maint(actual($wpdb->posts,'ID',$auto2),'Latest autosave retained');
$spam=wp_insert_comment(array('comment_post_ID'=>$parent,'comment_content'=>'PRIVATE_POL06_COMMENT','comment_approved'=>'spam'));
$trashed=wp_insert_comment(array('comment_post_ID'=>$parent,'comment_content'=>'PRIVATE_POL06_COMMENT','comment_approved'=>'trash'));
$approved=wp_insert_comment(array('comment_post_ID'=>$parent,'comment_content'=>'Retain','comment_approved'=>'1'));
maint($spam&&$trashed&&$approved,'Comment fixtures');
$p=plan($w,'spam',$spam);maint(contains($p,$spam)&&!contains($p,$approved),'Spam only');runPlan($w,$p,1);
$p=plan($w,'trash_comments',$trashed);runPlan($w,$p,1);
maint(actual($wpdb->comments,'comment_ID',$approved),'Approved comment retained');
$miss=900000001;$valid_meta=array();
foreach(array('orphan_postmeta'=>array('postmeta','post_id',$parent),'orphan_commentmeta'=>array('commentmeta','comment_id',$approved),'orphan_termmeta'=>array('termmeta','term_id',1)) as $op=>$m){
    list($t,$owner,$live)=$m;$table=$wpdb->$t;
    maint($wpdb->insert($table,array($owner=>$miss,'meta_key'=>'PRIVATE_POL06_META','meta_value'=>'secret'))===1,'Orphan meta fixture');$id=(int)$wpdb->insert_id;
    maint($wpdb->insert($table,array($owner=>$live,'meta_key'=>'PRIVATE_POL06_RETAIN','meta_value'=>'keep'))===1,'Retained meta fixture');$valid=(int)$wpdb->insert_id;$valid_meta[]=array($table,$valid);
    $p=plan($w,$op,$id);maint(contains($p,$id)&&!contains($p,$valid),'Only missing parent meta');runPlan($w,$p,1);
    maint(!actual($table,'meta_id',$id)&&actual($table,'meta_id',$valid),'Conditional orphan removal');
}
$term=wp_insert_term('POL06 synthetic category','category');
maint(!is_wp_error($term),'Term fixture');$tt=(int)$term['term_taxonomy_id'];
maint($wpdb->insert($wpdb->term_relationships,array('object_id'=>$miss,'term_taxonomy_id'=>$tt,'term_order'=>0))===1,'Orphan relationship');
$p=plan($w,'orphan_relationships',$miss,$tt);maint(count($p['items'])===1&&$p['items'][0]['second']===$tt,'Exact post-only relationship');runPlan($w,$p,1);
maint($wpdb->get_var($wpdb->prepare("SELECT object_id FROM {$wpdb->term_relationships} WHERE object_id=%d AND term_taxonomy_id=%d",$miss,$tt))===null,'Orphan relationship removed');
maint(!wp_using_ext_object_cache(),'Native transient fixture');
foreach(array('expired'=>time()-300,'future'=>time()+3600) as $name=>$expiry){maint(add_option('_transient_timeout_pol06_'.$name,(string)$expiry,'','no'),'Transient timeout');maint(add_option('_transient_pol06_'.$name,'PRIVATE_POL06_VALUE','','no'),'Transient value');}
$marker=dbid($wpdb->options,'option_id','option_name','_transient_timeout_pol06_expired');
$p=plan($w,'transients',$marker);maint(contains($p,$marker),'Expired local pair');runPlan($w,$p,1);
maint(get_option('_transient_pol06_expired',false)===false&&get_option('_transient_timeout_pol06_expired',false)===false&&get_option('_transient_pol06_future')==='PRIVATE_POL06_VALUE','Expired pair only, cache invalidation');
$ids=array();for($i=0;$i<10;$i++)$ids[]=wp_insert_comment(array('comment_post_ID'=>$parent,'comment_content'=>'Batch fixture','comment_approved'=>'spam'));
$p=plan($w,'spam',$ids[0]);maint(count($p['items'])===Work::BATCH&&$p['next']!=='','Eight-item cap and continuation');
runPlan($w,$p,8);$next=$w->preview(array('operation'=>'spam','cursor'=>$p['next']));runPlan($w,$next,2);
foreach(array('check','analyze','optimize') as $op){$p=$w->preview(array('operation'=>$op,'table'=>'links'));maint(count($p['items'])===1,'Selected table metadata');runPlan($w,$p,1);}
denied(static function()use($w){$w->preview(array('operation'=>'repair','table'=>'links'));},'repair_engine');
// The test changes engine only on the disposable core links table. Exercise
// positive native REPAIR on healthy MyISAM with synthetic corruption evidence;
// not a demonstration of recovering a genuinely damaged table.
maint($wpdb->query("ALTER TABLE {$wpdb->links} ENGINE=MyISAM")!==false,'Disposable MyISAM fixture');
try{
    $p=$w->preview(array('operation'=>'check','table'=>'links'));runPlan($w,$p,1);
    denied(static function()use($w){$w->preview(array('operation'=>'repair','table'=>'links'));},'repair_check');
    $history=Work::history();$last=count($history)-1;$history[$last]['corruption']=true;$history[$last]['state']='attention';$history[$last]['done']=0;
    update_option(Work::AUDIT,wp_json_encode($history),false);
    $p=$w->preview(array('operation'=>'repair','table'=>'links'));runPlan($w,$p,1);
}finally{maint($wpdb->query("ALTER TABLE {$wpdb->links} ENGINE=InnoDB")!==false,'Restore disposable InnoDB');}
$history=Work::history();maint(count($history)<=20&&count($history)>0&&!strpos(wp_json_encode($history),'PRIVATE_POL06'),'Bounded aggregate audit, no values');
maint(get_option(Work::PLAN,false)===false,'Consumed preview removed');
maint(!isset(wp_load_alloptions()[Work::AUDIT])&&!isset(wp_load_alloptions()[Work::PLAN]),'Maintenance records not autoloaded');
// Restore the disposable fixture's unrelated baseline before the remaining CI suites.
foreach($valid_meta as $v)$wpdb->delete($v[0],array('meta_id'=>$v[1]));
wp_delete_comment($approved,true);wp_delete_term((int)$term['term_id'],'category');delete_transient('pol06_future');
foreach(array($child,$protected,$recent,$published,$parent) as $id)wp_delete_post($id,true);
delete_option(Work::AUDIT);
WP_CLI::success('POL-06: all eleven cleanup categories, protected content, stale/cancel/replay/backup, cap, continuation, actual native table actions, repair eligibility and bounded private history.');

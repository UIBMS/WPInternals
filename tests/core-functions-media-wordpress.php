<?php
if(getenv('WPI_DISPOSABLE_TEST_SITE')!=='yes')exit(1);
require_once WP_PLUGIN_DIR.'/wp-internals/src/Diagnostics/CoreFunctionTests.php';
use UIBMS\WPInternals\Diagnostics\CoreFunctionTests;
function fm($ok,$msg){if(!$ok){fwrite(STDERR,"FAIL: ".$msg.PHP_EOL);exit(1);}}
global $wpdb;
wp_set_current_user(get_user_by('login','ci_admin')->ID);
$fixture=WP_PLUGIN_DIR.'/wp-internals/assets/fixtures/function-probe.png';
$hash=hash_file('sha256',$fixture);
$attachments=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='attachment'");
$editorFilter=static function(){return array('WP_Image_Editor_GD');};
add_filter('wp_image_editors',$editorFilter);
fm(wp_image_editor_supports(array('mime_type'=>'image/png')),'Positive native GD prerequisite');
fm(CoreFunctionTests::run('core_audit_media_test')==='saved','Native media probe saved');
$r=CoreFunctionTests::read()['function_media'];$row=$r['results'][0];$e=json_decode($row['evidence'],true);
fm($row['status']==='healthy'&&$row['code']==='function_test_observed'&&$e['decoded']===true&&$e['matched']===true,'Real GD 16x16 to 8x8 in-memory resize');
fm(hash_file('sha256',$fixture)===$hash&&(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='attachment'")===$attachments,'No fixture or attachment modification');
fm(count(glob(dirname($fixture).'/*'))===1,'No output alongside bundled fixture');
remove_filter('wp_image_editors',$editorFilter);
$missing=static function(){return array();};
add_filter('wp_image_editors',$missing);
fm(CoreFunctionTests::run('core_audit_media_test')==='saved','Unavailable probe saved');
$r=CoreFunctionTests::read()['function_media'];$row=$r['results'][0];
fm($row['status']==='restricted'&&$row['code']==='function_test_editor_unavailable','Missing native editor distinguished from failed resize');
remove_filter('wp_image_editors',$missing);
echo "PASS: actual native GD image decode and resize, no attachment/output mutation, unavailable editor path, exact saved evidence.".PHP_EOL;

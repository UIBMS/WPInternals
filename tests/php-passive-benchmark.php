<?php
/** Disposable HTTP request comparison, not production certification. */
if($argc!==4)throw new RuntimeException('Three measurement files required');
function readSamples($path,$enabled){
    $rows=array_map(static function($line){return json_decode($line,true);},file($path,FILE_IGNORE_NEW_LINES|FILE_SKIP_EMPTY_LINES));
    if(count($rows)!==20)throw new RuntimeException('Expected exactly 20 observations');
    foreach($rows as $row){
        if(!is_array($row)||!is_numeric($row['ms']??null)||$row['ms']<0||
            !is_int($row['peak']??null)||($row['collector']??null)!==$enabled||
            ($row['sql']??null)!==($enabled?1:0))throw new RuntimeException('Collector/query isolation mismatch: '.json_encode($row));
    }
    return $rows;
}
function percentile(array $v,$p){sort($v,SORT_NUMERIC);return $v[max(0,(int)ceil(count($v)*$p)-1)];}
$off=array_merge(readSamples($argv[1],false),readSamples($argv[3],false));
$on=readSamples($argv[2],true);
foreach(array('ms','peak') as $field){
    foreach(array(.5,.95,.99) as $p){
        $a=percentile(array_column($off,$field),$p);$b=percentile(array_column($on,$field),$p);
        printf("POL-03 HTTP fixture %s p%d: disabled %.3f; 100%% selected %.3f; delta %.3f\n",$field,$p*100,$a,$b,$b-$a);
    }
}
// Conservative candidate budget for selected requests in local disposable CI.
// Default-mode boot parity and previous performance gates remain mandatory.
$latency=percentile(array_column($on,'ms'),.95)-percentile(array_column($off,'ms'),.95);
$memory=percentile(array_column($on,'peak'),.95)-percentile(array_column($off,'peak'),.95);
if($latency>25||$memory>1048576)throw new RuntimeException('Selected-request fixture exceeded candidate p95 budget (25 ms / 1 MiB); review host measurements');
echo "PASS: paired disabled/selected/disabled HTTP resource fixture; 20 selected and 40 disabled requests. Not a real-host guarantee.\n";

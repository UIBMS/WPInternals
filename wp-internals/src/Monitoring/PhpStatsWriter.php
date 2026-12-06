<?php
namespace UIBMS\WPInternals\Monitoring;
if (!defined('ABSPATH')) exit;

/** A selected request gets an isolated, nonpersistent native wpdb writer.
 * Never reconnect, terminate the parent request, or change its transaction.
 * Numeric-only SQL; the normal WordPress connection remains untouched.
 */
final class PhpStatsWriter extends \wpdb
{
    public function db_connect($allow_bail=true)
    {
        $this->hide_errors();
        $this->suppress_errors(true);
        $this->ready=false;
        $this->is_mysql=true;
        $handle=null;
        try{
            $parsed=$this->parse_db_host($this->dbhost);
            if(!is_array($parsed)||strpos($this->dbhost,'p:')===0)return false;
            list($host,$port,$socket,$ipv6)=$parsed;
            if($ipv6&&extension_loaded('mysqlnd'))$host='['.$host.']';
            $handle=mysqli_init();
            if(!$handle)return false;
            // Requested timeouts, not a hard end-to-end DNS/SQL guarantee.
            if(!mysqli_options($handle,MYSQLI_OPT_CONNECT_TIMEOUT,1)||
                !mysqli_options($handle,MYSQLI_OPT_READ_TIMEOUT,1))return false;
            $flags=defined('MYSQL_CLIENT_FLAGS')?MYSQL_CLIENT_FLAGS:0;
            if(!@mysqli_real_connect($handle,$host,$this->dbuser,$this->dbpassword,$this->dbname,$port,$socket,$flags))return false;
            // Fresh sessions can have a server-configured autocommit default.
            // Set it on this private connection only; never on global wpdb.
            if(!@mysqli_autocommit($handle,true))return false;
            $this->dbh=$handle;
            $this->ready=true;
            $this->has_connected=true;
            $handle=null;
            return true;
        }catch(\Throwable $e){return false;}
        finally{if($handle!==null){try{@mysqli_close($handle);}catch(\Throwable $e){}}}
    }
    public function check_connection($allow_bail=true){return false;}
    public function bail($message,$error_code='500'){return false;}
}

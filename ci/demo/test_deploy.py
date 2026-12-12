#!/usr/bin/env python3
import unittest
from deploy import Client, Page, Stop, AutomationPreservationStop, state, upload_form, overwrite_link, action_link, multipart, url, PLUGIN
class Contract(unittest.TestCase):
    def test_compact_overview_contract(self):
        keys=["overview","site_info","findings","core","components","infrastructure","runtime","database","health","health-findings","settings"]
        base="/wp-admin/admin.php?page=wp-internals&amp;wpi_view="
        groups=(keys[:3],keys[3:5],keys[5:8],keys[8:10],keys[10:])
        nav=[]
        for group in groups:
            nav.append('<div class="wpi-nav-group">')
            for i,key in enumerate(group):
                if i==1:nav.append('<details class="wpi-nav-dropdown">')
                nav.append('<a tabindex="0" data-wpi-nav-key="'+key+'" href="'+base+("findings" if key=="health-findings" else key)+'"'+(' aria-current="page"' if key=="overview" else '')+'>Link</a>')
            if len(group)>1:nav.append('</details>')
            nav.append('</div>')
        cards=''.join('<a data-overview-card="'+key+'" href="'+base+key+'">Card</a>' for key in ("core","components","database","runtime","infrastructure","health"))
        raw=('<details class="wpi-header-menu" data-wpi-header-menu><span class="wpi-nav-current"></span><nav class="wpi-nav">'+''.join(nav)+'</nav></details>'+cards+'<div class="panel wpi-overview-versions"></div><svg class="wpi-overview-ring"></svg><div class="wpi-overview-track" data-overview-resource="cpu" data-overview-opcache data-overview-native="1"></div>').encode()
        Client.verify_compact_overview(raw)
        for broken in (raw.replace(b'tabindex="0"',b'tabindex="-1"',1),raw.replace(b'data-overview-card="core"',b'data-overview-card="unknown"'),raw.replace(b'wpi_view=database',b'wpi_view=bad',1)):
            with self.assertRaises(Stop):Client.verify_compact_overview(broken)
    def test_database_monitor_contract(self):
        import hashlib
        keys=("latency","activity","connections","running","slow","buffer","hits","locks","lock_rate","temporary","disk_temp","errors","read","write")
        raw=('<section id="wpi-db-monitor" data-database-nonce="abcdef1234" data-endpoint="/wp-admin/admin.php?page=wp-internals&amp;wpi_view=database"><div class="wpi-db-actions" hidden><button data-db-start>Start</button><button data-db-stop disabled>Stop</button></div><p>Monitoring is off.</p><p>No observations yet</p>'+''.join('<button data-db-metric="'+k+'">Metric</button>' for k in keys)+''.join('<p>database.'+k+'</p>' for k in ("version","connection","tables","options","transients","revisions"))+'</section><script id="wp-internals-database-performance-js" src="/wp-content/plugins/wp-internals/assets/js/database-performance.js"></script>').encode()
        client=Client();calls=[]
        def read(target,*args,**kwargs):
            self.assertFalse(args or kwargs);calls.append(target);return b"fixture"
        client.request=read
        assets={"database-performance.js":hashlib.sha256(b"fixture").hexdigest()}
        client.verify_database_monitor(raw,Page(raw),assets)
        self.assertEqual(calls,["https://btcy.eu/wp-content/plugins/wp-internals/assets/js/database-performance.js"])
        for bad in (raw.replace(b'data-db-metric="locks"',b'data-db-metric="unknown"'),raw.replace(b'data-db-stop disabled',b'data-db-stop'),raw.replace(b'data-database-nonce="abcdef1234"',b'data-database-nonce=""')):
            with self.assertRaises(Stop):client.verify_database_monitor(bad,Page(bad),assets)
        self.assertEqual(len(calls),1)
    def test_database_maintenance_contract(self):
        groups=(("transients","spam","trash_comments","auto_drafts","trash_posts","revisions","autosaves","orphan_postmeta","orphan_commentmeta","orphan_termmeta","orphan_relationships"),("check","analyze","optimize","repair"))
        forms=[]
        for i,group in enumerate(groups):
            forms.append('<form method="post" action="/wp-admin/admin-post.php"><input name="action" value="wpi_database_maintenance"><input name="wpi_db_intent" value="preview"><input name="wpi_nonce" value="abcdef1234">'+''.join('<input type="radio" name="operation" value="'+k+'">' for k in group)+('<input name="keep" type="number" min="1" max="50" value="5">' if i==0 else '')+'</form>')
        raw=('<section id="wpi-db-maintenance"><h2>Database Maintenance &amp; Optimization</h2><p>Nothing runs automatically.</p>'+''.join(forms)+'<summary>Recent maintenance operations</summary></section>').encode()
        Client.verify_database_maintenance(raw,Page(raw))
        for bad in (raw.replace(b'value="spam"',b'value="other"'),raw.replace(b'value="preview"',b'value="execute"',1),raw.replace(b'value="abcdef1234"',b'value=""',1),raw+b'<button data-db-maint-execute>Execute</button>',raw.replace(b'/wp-admin/admin-post.php',b'https://example.invalid/wp-admin/admin-post.php',1)):
            with self.assertRaises(Stop):Client.verify_database_maintenance(bad,Page(bad))
    def test_cleanup_rows_contract(self):
        keys=("transients","spam","trash_comments","auto_drafts","trash_posts","revisions","autosaves","orphan_postmeta","orphan_commentmeta","orphan_termmeta","orphan_relationships")
        begin='<form method="post" action="/wp-admin/admin-post.php"><input name="action" value="wpi_database_maintenance"><input name="wpi_db_intent" value="preview"><input name="wpi_nonce" value="abcdef1234">'
        rows=[]
        for key in keys:
            rows.append('<section id="wpi-cleanup-'+key+'" data-db-cleanup="'+key+'"><div data-db-cleanup-status="unknown"></div>'+begin+'<input type="hidden" name="operation" value="'+key+'">'+('<input name="keep" type="number" min="1" max="50" value="5">' if key=="revisions" else '')+'<button id="wpi-cleanup-'+key+'-button" type="submit" data-db-cleanup-button="'+key+'">Review</button></form></section>')
        table=begin+''.join('<input type="radio" name="operation" value="'+k+'">' for k in ("check","analyze","optimize","repair"))+'</form>'
        raw=('<section id="wpi-db-maintenance"><h2>Database Maintenance &amp; Optimization</h2><p>Nothing runs automatically.</p><details id="wpi-db-cleanup-manager">'+''.join(rows)+'</details>'+table+'<summary>Recent maintenance operations</summary></section>').encode()
        Client.verify_cleanup_rows(raw,Page(raw))
        for bad in (raw.replace(b'type="hidden" name="operation" value="spam"',b'type="radio" name="operation" value="spam"'),raw.replace(b'data-db-cleanup-button="spam"',b'data-db-cleanup-button="trash_posts"'),raw.replace(b'value="5"',b'value="51"',1),raw.replace(b'value="preview"',b'value="execute"',1),raw+b'<button data-db-maint-execute>Execute</button>'):
            with self.assertRaises(Stop):Client.verify_cleanup_rows(bad,Page(bad))
    def test_login_classification(self):
        self.assertEqual(Client.login_result(b'<div id="login_error">The password you entered is incorrect.</div>'),"password rejected")
        self.assertEqual(Client.login_result(b'<div id="login_error">The username is not registered on this site.</div>'),"unknown account identifier")
        self.assertEqual(Client.login_result(b'<input name="otp">'),"additional authentication required")
        self.assertEqual(Client.login_result(b'<form id="loginform"></form>'),"login form returned without an authenticated session")
    def test_origin(self):
        self.assertEqual(url("/wp-admin/"), "https://btcy.eu/wp-admin/")
        for bad in ["https://evil.invalid/", "http://btcy.eu/", "https://btcy.eu@evil.invalid/", "//evil.invalid/", "https://btcy.eu:443/", "https://btcy.eu\\@evil.invalid/"]:
            with self.assertRaises(Stop):
                url(bad)
    def test_upload(self):
        html=b'<form method="post" enctype="multipart/form-data" action="/wp-admin/update.php?action=upload-plugin"><input type="hidden" name="_wpnonce" value="abcdef1234"><input type="file" name="pluginzip"></form>'
        action, fields=upload_form(Page(html))
        self.assertEqual(action,"https://btcy.eu/wp-admin/update.php?action=upload-plugin")
        body, kind=multipart(fields,"wp-internals-0.0.7.zip",b"fixture")
        self.assertIn(b'name="pluginzip"; filename="wp-internals-0.0.7.zip"',body)
        self.assertIn(b"fixture",body)
        self.assertIn("multipart/form-data",kind)
        with self.assertRaises(Stop):
            upload_form(Page(html.replace(b"/wp-admin/update.php",b"https://evil.invalid/update.php")))
    def test_state(self):
        self.assertIsNone(state(Page(b'<tbody id="the-list"><tr></tr></tbody>')))
        with self.assertRaises(Stop):
            state(Page(b'<form id="loginform"></form>'))
        row=Page(b'<tbody id="the-list"><tr class="inactive" data-plugin="wp-internals/wp-internals.php"><a href="/wp-admin/plugins.php?action=activate&amp;plugin=wp-internals%2Fwp-internals.php&amp;_wpnonce=abcdef1234">Activate</a><div class="plugin-version-author-uri">Version 0.0.7 | By UIBMS</div></tr></tbody>')
        plugin=state(row)
        self.assertEqual(plugin["version"],"0.0.7")
        self.assertFalse(plugin["active"])
        self.assertIn("action=activate",action_link(plugin["links"],"activate"))
        self.assertIn("/wp-admin/plugins.php?",action_link([{"href":plugin["links"][0]["href"].replace("/wp-admin/", "")}],"activate"))
        with self.assertRaises(Stop):
            action_link(plugin["links"],"deactivate")
    def test_overwrite(self):
        html=b'<a class="button update-from-upload-overwrite" href="/wp-admin/update.php?action=upload-plugin&amp;package=123&amp;overwrite=update-plugin&amp;_wpnonce=abcdef1234">Replace</a>'
        self.assertIn("package=123",overwrite_link(Page(html),"update-plugin"))
        self.assertIn("/wp-admin/update.php?",overwrite_link(Page(html.replace(b"/wp-admin/update.php",b"update.php")),"update-plugin"))
        with self.assertRaises(Stop):
            overwrite_link(Page(html),"downgrade-plugin")
        with self.assertRaises(Stop):
            overwrite_link(Page(html.replace(b"package=123",b"package=bad")),"update-plugin")
        self.assertIsNone(overwrite_link(Page(b"<p>Installed</p>"),"update-plugin"))
    def test_security_report_routes_get_only(self):
        client = Client()
        requested = []
        def read(target, *args, **kwargs):
            self.assertFalse(args or kwargs)
            requested.append(target)
            return b'<div id="wpi-diagnostic-workspace"></div><section id="wpi-core-report">No readable report in this slot.</section>'
        client.request = read
        client.verify_security_reports()
        self.assertEqual(len(requested), 4)
        self.assertEqual(len(set(requested)), 4)
        self.assertTrue(all(u.startswith("/wp-admin/admin.php?page=wp-internals&wpi_view=core&") for u in requested))
        client.request = lambda target: b'<div id="wpi-diagnostic-workspace"></div>'
        with self.assertRaises(Stop):
            client.verify_security_reports()
    def test_cron_report_get_only(self):
        client=Client()
        requests=[]
        def read(target,*args,**kwargs):
            self.assertFalse(args or kwargs)
            requests.append(target)
            return b'<section id="wpi-core-report"><section id="wpi-cron-test"><p id="wpi-cron-test-status" data-state="not_verified"></p></section></section>'
        client.request=read
        client.verify_cron_report()
        self.assertEqual(requests,["/wp-admin/admin.php?page=wp-internals&wpi_view=core&wpi_category=core.audit_cron&wpi_detail=cron"])
        client.request=lambda target:b'<section id="wpi-core-report"></section>'
        with self.assertRaises(Stop):
            client.verify_cron_report()
    def test_function_report_get_only(self):
        client=Client()
        calls=[]
        def read(target,*args,**kwargs):
            self.assertFalse(args or kwargs)
            calls.append(target)
            return b'<section id="wpi-core-report"><section id="wpi-function-tests"><section id="wpi-function_latest" data-state="not_tested"></section><section id="wpi-function_usable" data-state="not_tested"></section><section id="wpi-function_cache" data-state="not_tested"></section><section id="wpi-function_media" data-state="not_tested"></section><button value="core_audit_function_tests"></button><button value="core_audit_cache_test"></button><button value="core_audit_media_test"></button></section></section>'
        client.request=read
        client.verify_function_report()
        self.assertEqual(calls,["/wp-admin/admin.php?page=wp-internals&wpi_view=core&wpi_category=core.audit_functionality&wpi_detail=functions"])
        client.request=lambda target:b'<section id="wpi-core-report"></section>'
        with self.assertRaises(Stop):
            client.verify_function_report()
    def test_automation_saved_preferences_and_inbox_preserved(self):
        def form(action,fields):
            return '<form method="post"><input name="action" value="wpi_automation"><input name="wpi_action" value="'+action+'">'+fields+'</form>'
        def schedules(hours=(6,24,168),enabled=("wordpress",),broken=False):
            rows=[]
            for key,interval in zip(("wordpress","database","php"),hours):
                identity='<input name="wpi_profile" value="'+key+'">'
                rows.append(form("save_profile",identity+'<input name="wpi_enabled" type="checkbox" value="1"'+(" checked" if key in enabled else "")+'><input name="wpi_hours" type="number" value="'+str(interval)+'">'))
                if key in enabled and not broken:
                    rows.append(form("disable_profile",identity+'<input name="wpi_hours" value="'+str(interval)+'">'))
            return ('<section id="wpi-automation"><h2 id="wpi-automation-heading"></h2>'+''.join(rows)+'</section>').encode()
        def notifications(mail=True,severity="critical",alerts=("42",),unread=True,checked=False):
            h='<section id="wpi-automation">'+form("enable_mail",'<input name="wpi_consent" type="checkbox" value="1"'+(" checked" if checked else "")+'>')
            if mail:h+=form("disable_mail","")
            h+=form("severity",''.join('<input name="wpi_severity" type="radio" value="'+v+'"'+(" checked" if severity==v else "")+'>' for v in ("warning","critical")))
            for alert in alerts:
                if unread:h+=form("read",'<input name="wpi_alert" value="'+alert+'">')
                h+=form("dismiss",'<input name="wpi_alert" value="'+alert+'">')
            if not alerts:h+='<p>No notifications yet.</p>'
            return (h+'</section>').encode()
        client=Client()
        calls=[]
        s,n=schedules(),notifications()
        def read(target,*args,**kwargs):
            self.assertFalse(args or kwargs)
            calls.append(target)
            return n if "wpi_tab=notifications" in target else s
        client.request=read
        client.verify_automation_defaults("0.0.37",capture_existing=True)
        client.verify_automation_defaults("0.0.37")
        self.assertEqual(len(calls),4)
        n=notifications(alerts=("42","43"))
        client.verify_automation_defaults("0.0.37") # new alert from existing native work
        for changed in (schedules((7,24,168)),schedules(enabled=()),schedules(enabled=("database",))):
            s=changed
            with self.assertRaisesRegex(AutomationPreservationStop,"preferences changed"):
                client.verify_automation_defaults("0.0.37")
        s=schedules((0,24,168))
        with self.assertRaisesRegex(Stop,"preference shape"):
            client.verify_automation_defaults("0.0.37")
        s=schedules(broken=True)
        with self.assertRaisesRegex(Stop,"Inconsistent saved scheduling"):
            client.verify_automation_defaults("0.0.37")
        s=schedules()
        for changed in (notifications(mail=False),notifications(severity="warning")):
            n=changed
            with self.assertRaisesRegex(AutomationPreservationStop,"preferences changed"):
                client.verify_automation_defaults("0.0.37")
        for changed in (notifications(alerts=("43",)),notifications(alerts=()),notifications(unread=False)):
            n=changed
            with self.assertRaisesRegex(AutomationPreservationStop,"inbox state changed"):
                client.verify_automation_defaults("0.0.37")
        n=notifications(checked=True)
        with self.assertRaisesRegex(Stop,"consent control"):
            client.verify_automation_defaults("0.0.37")
        n=notifications(severity="invalid")
        with self.assertRaisesRegex(Stop,"severity preference"):
            client.verify_automation_defaults("0.0.37")
        fresh=Client()
        fresh.request=read
        s,n=schedules(),notifications()
        with self.assertRaisesRegex(Stop,"unexpectedly enabled"):
            fresh.verify_automation_defaults("0.0.37")
        s,n=schedules(enabled=()),notifications(mail=False,severity="warning",alerts=())
        fresh.verify_automation_defaults("0.0.37")
        fresh.verify_automation_defaults("0.0.37")

    def test_pol03_monitoring_preserves_legacy_profile_and_rejects_enabled_collection(self):
        client=Client()
        calls=[]
        def duration(prefix, h, m, s):
            return ''.join('<input type="number" name="'+prefix+unit+'" value="'+str(n)+'">' for unit,n in (("hours",h),("minutes",m),("seconds",s)))
        def settings(version,live=False,rate=0,php_seconds=13):
            old='<input type="checkbox" name="wpi_php_default_live" value="1"'+(" checked" if live else "")+'>'
            new='<input type="hidden" name="wpi_php_default_live" value="'+str(int(live))+'"><select name="wpi_php_passive_rate" id="wpi-php-passive-rate">'+''.join('<option value="'+str(n)+'"'+(" selected" if n==rate else "")+'>'+str(n)+'</option>' for n in (0,1,5,10,100))+'</select>'
            ids=''.join('<div id="'+k+'"></div>' for k in ("wpi-monitoring-infrastructure","wpi-monitoring-php","wpi-settings-php-duration-hours","wpi-settings-php-duration-minutes","wpi-settings-php-duration-seconds"))
            return ('<form><input name="wpi_settings_nonce" value="fixture"><input type="checkbox" name="wpi_default_live" value="1" checked>'+duration("wpi_duration_",0,0,30)+'<input type="radio" name="wpi_missing_open" value="0" checked>'+duration("wpi_php_duration_",0,0,php_seconds)+(old if version=="0.0.47" else new)+ids+'</form>').encode()
        def runtime(version,live=False,php_seconds=13):
            old=''.join('<div id="'+k+'"></div>' for k in ("wpi-php-interval","wpi-php-interval-label","wpi-php-duration-hours","wpi-php-duration-minutes","wpi-php-duration-seconds","wpi-php-apply","wpi-php-default"))
            return ('<div id="wpi-php-performance" data-interval="'+str(php_seconds)+'" data-live-default="'+str(int(live))+'"><a href="/wp-admin/admin.php?page=wp-internals&amp;wpi_view=settings&amp;wpi_settings_category=monitoring">Settings</a>'+(old if version=="0.0.47" else '<select id="wpi-php-workload"></select>')+'</div>').encode()
        current={"version":"0.0.47","live":True,"rate":0,"php_seconds":13}
        def read(target,*args,**kwargs):
            self.assertFalse(args or kwargs)
            calls.append(target)
            v=current["version"]; live=current["live"]; sec=current["php_seconds"]
            if "wpi_view=settings" in target: return settings(v,live,current["rate"],sec)
            if "wpi_view=runtime" in target: return runtime(v,live,sec)
            return b'<div id="wpi-infra-refresh" data-interval="30" data-live-default="1"></div>'
        client.request=read
        client.verify_monitoring_preferences("0.0.47",capture_existing=True)
        current["version"]="0.0.48"
        client.verify_monitoring_preferences("0.0.48")
        self.assertEqual(len(calls),6)
        current["rate"]=1
        with self.assertRaisesRegex(AutomationPreservationStop,"Passive PHP collection"):
            client.verify_monitoring_preferences("0.0.48")
        current["rate"]=0;current["php_seconds"]=14
        with self.assertRaisesRegex(AutomationPreservationStop,"preferences changed"):
            client.verify_monitoring_preferences("0.0.48")

        # Upgrading an existing 0.0.48 installation must preserve its actual
        # saved rate, including enabled collection. Do not resubmit settings.
        current.update(version="0.0.48",rate=5,php_seconds=13)
        existing=Client()
        existing.request=read
        existing.verify_monitoring_preferences("0.0.48",capture_existing=True)
        current["version"]="0.0.49"
        existing.verify_monitoring_preferences("0.0.49")
        current["rate"]=0
        with self.assertRaisesRegex(AutomationPreservationStop,"Passive PHP collection preference changed"):
            existing.verify_monitoring_preferences("0.0.49")
        current["rate"]=5
        current["version"]="0.0.48"
        existing.verify_monitoring_preferences("0.0.48")

    def test_preserving_active_plugin_never_reactivates(self):
        client=Client()
        client.automation_baseline=((),False,"warning",True,())
        client.request=lambda *args,**kwargs:self.fail("Unexpected activation request")
        with self.assertRaisesRegex(AutomationPreservationStop,"reactivation would revoke"):
            client.activate({"active":False,"version":"0.0.39","links":[]})
        current={"active":True,"version":"0.0.39","links":[]}
        client.plugin_state=lambda:current
        self.assertEqual(client.activate(current),current)

if __name__ == "__main__":
    unittest.main()

#!/usr/bin/env python3
import unittest
from deploy import Client, Page, Stop, state, upload_form, overwrite_link, action_link, multipart, url, PLUGIN
class Contract(unittest.TestCase):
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
        def schedules(hours=(6,24,168),enabled=False):
            rows=[]
            for key,interval in zip(("wordpress","database","php"),hours):
                rows.append(form("save_profile",'<input name="wpi_profile" value="'+key+'"><input name="wpi_enabled" type="checkbox" value="1"'+(" checked" if enabled else "")+'><input name="wpi_hours" type="number" value="'+str(interval)+'">'))
            return ('<section id="wpi-automation"><h2 id="wpi-automation-heading"></h2>'+''.join(rows)+'</section>').encode()
        def notifications(mail=False,alert="42"):
            h='<section id="wpi-automation">'+form("enable_mail",'<input name="wpi_consent" type="checkbox" value="1"'+(" checked" if mail else "")+'>')
            if alert:
                h+=form("read",'<input name="wpi_alert" value="'+alert+'">')+form("dismiss",'<input name="wpi_alert" value="'+alert+'">')
            else:
                h+='<p>No notifications yet.</p>'
            return (h+'</section>').encode()
        client=Client()
        calls=[]
        s,n=schedules(),notifications()
        def read(target,*args,**kwargs):
            self.assertFalse(args or kwargs)
            calls.append(target)
            return n if "wpi_tab=notifications" in target else s
        client.request=read
        client.verify_automation_defaults("0.0.37")
        client.verify_automation_defaults("0.0.37")
        self.assertEqual(len(calls),4)
        s=schedules((7,24,168))
        with self.assertRaisesRegex(Stop,"preferences or visible inbox state changed"):
            client.verify_automation_defaults("0.0.37")
        s=schedules((0,24,168))
        with self.assertRaisesRegex(Stop,"preference shape"):
            client.verify_automation_defaults("0.0.37")
        s=schedules(enabled=True)
        with self.assertRaisesRegex(Stop,"existing schedule is enabled"):
            client.verify_automation_defaults("0.0.37")
        s=schedules()
        n=notifications(mail=True)
        with self.assertRaisesRegex(Stop,"email digest consent enabled"):
            client.verify_automation_defaults("0.0.37")
        n=notifications(alert="43")
        with self.assertRaisesRegex(Stop,"preferences or visible inbox state changed"):
            client.verify_automation_defaults("0.0.37")
        n=notifications(alert="")
        with self.assertRaisesRegex(Stop,"preferences or visible inbox state changed"):
            client.verify_automation_defaults("0.0.37")
if __name__ == "__main__":
    unittest.main()

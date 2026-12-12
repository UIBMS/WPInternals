#!/usr/bin/env python3
"""Native WordPress ZIP deployment, restricted to the explicitly authorized demo."""
import argparse
import hashlib
import http.cookiejar
import json
import os
from pathlib import Path
import re
import secrets
import sys
import urllib.error
import urllib.parse
import urllib.request
from html.parser import HTMLParser
import zipfile

ORIGIN = "https://btcy.eu"
PLUGIN = "wp-internals/wp-internals.php"
LIMIT = 8 * 1024 * 1024
RELEASE = json.loads((Path(__file__).parent / "preview-release.json").read_text())
TARGET = RELEASE["target"]["version"]
RECOVERY = RELEASE["recovery"]
class Stop(Exception):
    pass

class AutomationPreservationStop(Stop):
    """Observed state drift or activation loss: never repair by resaving grants."""
    pass

def require(condition, message):
    if not condition:
        raise Stop(message)

def url(value, base=ORIGIN + "/"):
    require(isinstance(value, str) and not re.search(r"[\x00-\x20\\]", value),
            "Unsafe URL refused.")
    u = urllib.parse.urljoin(base, value)
    p = urllib.parse.urlsplit(u)
    require(p.scheme == "https" and p.netloc == "btcy.eu" and not p.fragment,
            "Redirect or link outside the authorized HTTPS origin refused.")
    return u

def endpoint(value, path, required):
    u = url(value, ORIGIN + ("/wp-admin/" if path.startswith("/wp-admin/") else "/"))
    p = urllib.parse.urlsplit(u)
    q = urllib.parse.parse_qs(p.query, keep_blank_values=True)
    require(p.path == path and all(q.get(k) == [v] for k, v in required.items()),
            "Unexpected WordPress action URL refused.")
    return u, q

class Redirect(urllib.request.HTTPRedirectHandler):
    max_redirections = 5
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        dest = url(newurl, req.full_url)
        require(not (req.get_method() == "POST" and code in (307, 308)),
                "Credential or upload POST replay refused.")
        return super().redirect_request(req, fp, code, msg, headers, dest)

class Page(HTMLParser):
    def __init__(self, data):
        super().__init__(convert_charrefs=True)
        self.forms, self.links, self.rows, self.ids = [], [], [], {}
        self.form = self.row = None
        self.selects, self.select = {}, None
        self.meta = False
        self.feed(data.decode("utf-8", errors="replace"))
    def handle_starttag(self, tag, attrs):
        a = dict(attrs)
        if a.get("id"):
            self.ids[a["id"]] = a
        if tag == "form":
            self.form = {"attrs": a, "fields": {}, "inputs": []}
            self.forms.append(self.form)
        if tag == "input" and self.form is not None and a.get("name"):
            self.form["fields"][a["name"]] = a
            self.form["inputs"].append(a)
        if tag == "select":
            self.select = {"attrs": a, "options": []}
            if a.get("id"):
                self.selects[a["id"]] = self.select
        if tag == "option" and self.select is not None:
            self.select["options"].append(a)
        if tag == "tr":
            self.row = {"attrs": a, "links": [], "meta": [], "text": []}
            self.rows.append(self.row)
            self.meta = False
        if tag == "div" and self.row is not None and "plugin-version-author-uri" in a.get("class", "").split():
            self.meta = True
        if tag == "a" and a.get("href"):
            self.links.append(a)
            if self.row is not None:
                self.row["links"].append(a)
    def handle_endtag(self, tag):
        if tag == "form":
            self.form = None
        if tag == "select":
            self.select = None
        if tag == "div":
            self.meta = False
        if tag == "tr":
            self.row = None
            self.meta = False
    def handle_data(self, data):
        if self.row is not None:
            self.row["text"].append(data)
            if self.meta:
                self.row["meta"].append(data)

def upload_form(page):
    choices = [f for f in page.forms if f["fields"].get("pluginzip", {}).get("type") == "file"]
    require(len(choices) == 1, "Native plugin upload form unavailable.")
    f = choices[0]
    a = f["attrs"]
    require(a.get("method", "").lower() == "post" and a.get("enctype", "").lower() == "multipart/form-data",
            "Unexpected upload form.")
    action, q = endpoint(a.get("action", ""), "/wp-admin/update.php", {"action": "upload-plugin"})
    require(set(q) == {"action"}, "Unexpected upload action arguments.")
    fields = f["fields"]
    nonce = fields.get("_wpnonce", {}).get("value", "")
    require(re.fullmatch(r"[a-zA-Z0-9]{10}", nonce) is not None, "Plugin upload nonce unavailable.")
    result = {"_wpnonce": nonce, "install-plugin-submit": "Install Now"}
    ref = fields.get("_wp_http_referer", {}).get("value")
    if ref:
        result["_wp_http_referer"] = ref
    return action, result

def state(page):
    require("the-list" in page.ids, "Authenticated native plugin list unavailable.")
    rows = [r for r in page.rows if r["attrs"].get("data-plugin") == PLUGIN
            and "plugin-update-tr" not in r["attrs"].get("class", "").split()]
    require(len(rows) <= 1, "Ambiguous WP Internals plugin row.")
    if not rows:
        require(not any(r["attrs"].get("data-plugin", "").startswith("wp-internals/") for r in page.rows),
                "Unexpected plugin file in target directory.")
        return None
    r = rows[0]
    classes = r["attrs"].get("class", "").split()
    require(("active" in classes) != ("inactive" in classes), "Unknown plugin activation state.")
    versions = re.findall(r"(?<![\d.])\d+\.\d+\.\d+(?![\d.])", "".join(r["meta"]).split("|")[0])
    require(len(versions) == 1, "Plugin version could not be verified.")
    return {"version": versions[0], "active": "active" in classes, "links": r["links"]}

def action_link(links, action):
    found = []
    for link in links:
        try:
            u, q = endpoint(link["href"], "/wp-admin/plugins.php", {"action": action, "plugin": PLUGIN})
        except Stop:
            continue
        if len(q.get("_wpnonce", [])) == 1 and re.fullmatch(r"[a-zA-Z0-9]{10}", q["_wpnonce"][0]):
            found.append(u)
    require(len(found) == 1, "Expected exact plugin action is unavailable.")
    return found[0]

def overwrite_link(page, direction):
    found = [a for a in page.links if "update-from-upload-overwrite" in a.get("class", "").split()]
    if not found:
        return None
    require(len(found) == 1, "Ambiguous replacement confirmation.")
    u, q = endpoint(found[0]["href"], "/wp-admin/update.php",
                    {"action": "upload-plugin", "overwrite": direction})
    require(set(q) == {"action", "overwrite", "package", "_wpnonce"}
            and len(q["package"]) == 1 and q["package"][0].isdigit()
            and int(q["package"][0]) > 0 and len(q["_wpnonce"]) == 1
            and re.fullmatch(r"[a-zA-Z0-9]{10}", q["_wpnonce"][0]),
            "Invalid replacement confirmation.")
    return u

def checked_zip(path, version, digest):
    raw = path.read_bytes()
    require(hashlib.sha256(raw).hexdigest() == digest, "ZIP SHA-256 mismatch.")
    with zipfile.ZipFile(path) as z:
        names = [i.filename for i in z.infolist() if not i.is_dir()]
        require(len(names) == len(set(names)) and PLUGIN in names
                and all(n.startswith("wp-internals/") and not any(p in ("", ".", "..") for p in n.split("/")) and "\\" not in n for n in names),
                "Unexpected plugin archive contents.")
        require(re.search(rb"(?m)^\s*\*\s*Version:\s*" + re.escape(version.encode()) + rb"\s*$", z.read(PLUGIN)),
                "Unexpected plugin version in ZIP.")
        require(z.testzip() is None, "ZIP integrity failed.")
        assets = {Path(n).name: hashlib.sha256(z.read(n)).hexdigest() for n in names if (n.startswith("wp-internals/assets/css/") and n.endswith(".css")) or n in ("wp-internals/assets/js/infrastructure.js","wp-internals/assets/js/core-scan.js","wp-internals/assets/js/component-advisory.js","wp-internals/assets/js/navigation.js","wp-internals/assets/js/php-performance.js","wp-internals/assets/js/database-performance.js")}
    return raw, assets

def multipart(fields, filename, data):
    b = "wpi-" + secrets.token_hex(24)
    parts = []
    for name, value in fields.items():
        parts.append(("--" + b + '\r\nContent-Disposition: form-data; name="' + name + '"\r\n\r\n' + value + "\r\n").encode())
    parts.append(("--" + b + '\r\nContent-Disposition: form-data; name="pluginzip"; filename="' + filename + '"\r\nContent-Type: application/zip\r\n\r\n').encode() + data + b"\r\n")
    parts.append(("--" + b + "--\r\n").encode())
    return b"".join(parts), "multipart/form-data; boundary=" + b

class Client:
    def __init__(self):
        self.jar = http.cookiejar.CookieJar()
        self.http = urllib.request.build_opener(urllib.request.ProxyHandler({}), Redirect(), urllib.request.HTTPCookieProcessor(self.jar))
    def request(self, target, data=None, kind=None, referer=None, stage='page request', nav_nonce=None):
        target = url(target)
        headers = {"User-Agent": "WPInternals-demo-deployer/1", "Cache-Control": "no-cache", "Accept-Encoding": "identity"}
        if nav_nonce is not None:
            dest = urllib.parse.urlsplit(target)
            require(data is None and dest.path == "/wp-admin/admin.php"
                    and urllib.parse.parse_qs(dest.query).get("page") == ["wp-internals"]
                    and re.fullmatch(r"[a-zA-Z0-9]{10}", nav_nonce) is not None,
                    "Invalid read-only navigation verification request.")
            headers["X-WPI-Navigation"] = "1"
            headers["X-WPI-Nav-Nonce"] = nav_nonce
            headers["Accept"] = "application/json"
        if kind:
            headers["Content-Type"] = kind
        if referer is not None:
            headers["Referer"] = url(referer)
        if data is not None:
            headers["Origin"] = ORIGIN
        req = urllib.request.Request(target, data=data, headers=headers)
        try:
            with self.http.open(req, timeout=60) as response:
                url(response.geturl())
                require(response.status == 200, "Unexpected HTTP response status.")
                body = response.read(LIMIT + 1)
                require(len(body) <= LIMIT, "Response exceeded safety limit.")
                return body
        except urllib.error.HTTPError as error:
            detail = "request rejected"
            if error.code == 403:
                sample = error.read(131072).decode("utf-8", errors="replace").lower()
                if "the link you followed has expired" in sample or "are you sure you want to do this" in sample:
                    detail = "response indicates WordPress nonce/request validation"
                elif "not allowed to install plugins" in sample or "not allowed to upload plugins" in sample:
                    detail = "response indicates plugin installation permission restriction"
                elif "mod_security" in sample or "modsecurity" in sample:
                    detail = "response identifies ModSecurity"
                elif "wordfence" in sample and ("blocked" in sample or "forbidden" in sample):
                    detail = "response indicates Wordfence restriction"
                elif "cloudflare" in sample and ("access denied" in sample or "challenge" in sample):
                    detail = "response indicates Cloudflare restriction"
            raise Stop("%s: HTTP %d (%s)." % (stage, error.code, detail)) from None
        except (urllib.error.URLError, TimeoutError, OSError):
            raise Stop("WordPress TLS/network request failed or timed out.") from None
    @staticmethod
    def login_result(body):
        # Classify only; never output private HTML, entered account identifiers,
        # WordPress error messages, cookies, hidden fields or challenge values.
        raw = body.decode("utf-8", errors="replace").lower()
        page = Page(body)
        if re.search(r"two.factor|two.step|one.time.password|name=[\"'](?:otp|authcode|2fa|two-factor-code)[\"']", raw):
            return "additional authentication required"
        if re.search(r"captcha|turnstile|human verification|verify you are human", raw):
            return "interactive security challenge"
        if "cookies are blocked" in raw or "cookies are disabled" in raw or "test cookie" in raw and "login_error" in page.ids:
            return "WordPress login cookie check failed"
        if "too many login attempts" in raw or "locked out" in raw or "try again in" in raw:
            return "login rate limited"
        if "login_error" in page.ids:
            if "not registered on this site" in raw or "invalid username" in raw or "unknown username" in raw or "invalid email address" in raw:
                return "unknown account identifier"
            if "password you entered" in raw and "incorrect" in raw or "incorrect password" in raw or "invalid password" in raw:
                return "password rejected"
            return "WordPress returned a login error"
        if "loginform" in page.ids:
            return "login form returned without an authenticated session"
        return "unexpected post-login page without authenticated session"

    def login(self):
        username = os.environ.get("WP_LOGIN_USER", "")
        password = os.environ.get("WP_LOGIN_PASSWORD", "")
        email = os.environ.get("WP_LOGIN_EMAIL", "")
        require(username and password, "GitHub environment credentials are unavailable.")

        def attempt(account):
            page = Page(self.request("/wp-login.php"))
            forms = [f for f in page.forms if f["attrs"].get("id") == "loginform"]
            require(len(forms) == 1 and {"log", "pwd"} <= set(forms[0]["fields"]),
                    "Standard WordPress login unavailable; custom login or additional challenge may be required.")
            form = forms[0]
            target, q = endpoint(form["attrs"].get("action", ""), "/wp-login.php", {})
            require(not q and form["attrs"].get("method", "").lower() == "post", "Unexpected login form.")
            if "testcookie" in form["fields"]:
                require(any(c.name == "wordpress_test_cookie" for c in self.jar), "WordPress did not provide its login test cookie; review caching and cookie configuration.")
            fields = {"log": account, "pwd": password, "wp-submit": "Log In",
                      "redirect_to": ORIGIN + "/wp-admin/", "testcookie": "1"}
            for name, field in form["fields"].items():
                if field.get("type") == "hidden" and re.fullmatch(r"[a-zA-Z0-9_-]{1,80}", name) and re.search(r"nonce|token", name, re.I):
                    value = field.get("value", "")
                    if isinstance(value, str) and len(value) <= 2048:
                        fields[name] = value
            data = urllib.parse.urlencode(fields).encode()
            body = self.request(target, data, "application/x-www-form-urlencoded", referer="/wp-login.php", stage="WordPress login")
            if any(c.name.startswith("wordpress_logged_in_") for c in self.jar):
                return None
            return self.login_result(body)

        outcome = attempt(username)
        # A single alternative identifier is appropriate only after an explicit
        # unknown-account response. Never retry a rejected password, rate limit,
        # CAPTCHA or additional-authentication challenge.
        if outcome == "unknown account identifier" and email and email != username:
            print("Username was not recognized; trying the configured account email once.", flush=True)
            outcome = attempt(email)
        require(outcome is None, "Authentication not confirmed: " + (outcome or "unknown") + ".")
        print("PASS: authenticated WordPress session.", flush=True)
    def plugin_state(self):
        return state(Page(self.request("/wp-admin/plugins.php?plugin_status=all&s=WP+Internals")))
    def preflight(self):
        current = self.plugin_state()
        upload_form(Page(self.request("/wp-admin/plugin-install.php?tab=upload")))
        print("PASS: native plugin list and ZIP installer accessible.", flush=True)
        return current
    def install(self, version, raw, current):
        installer = "/wp-admin/plugin-install.php?tab=upload"
        form, fields = upload_form(Page(self.request(installer, stage="Load native upload form")))
        body, kind = multipart(fields, "wp-internals-" + version + ".zip", raw)
        print("Submitting authenticated native ZIP upload.", flush=True)
        page = Page(self.request(form, body, kind, referer=installer, stage="Native ZIP upload"))
        print("Native upload response received; checking replacement confirmation.", flush=True)
        direction = "update-plugin" if version == TARGET else "downgrade-plugin"
        link = overwrite_link(page, direction)
        if link:
            require(current is not None and current["version"] != version, "Unexpected existing directory; replacement refused.")
            again = self.plugin_state()
            require(again and again["version"] == current["version"] and again["active"] == current["active"],
                    "Plugin changed during deployment; replacement refused.")
            if current["active"] and getattr(self,"automation_baseline",None) is not None:
                self.verify_automation_defaults(current["version"])
            if current["active"] and getattr(self,"monitoring_baseline",None) is not None and current["version"] in ("0.0.46","0.0.47","0.0.48","0.0.49","0.0.50","0.0.51","0.0.52","0.0.53"):
                self.verify_monitoring_preferences(current["version"])
            print("Confirming replacement of exact plugin.", flush=True)
            self.request(link, referer=form, stage="Native replacement confirmation")
        after = self.plugin_state()
        require(after and after["version"] == version, "Plugin ZIP installation not confirmed.")
        print("PASS: installed plugin version " + version + ".", flush=True)
        return after
    def activate(self, current):
        if not current["active"]:
            if getattr(self,"automation_baseline",None) is not None:
                raise AutomationPreservationStop("Previously active plugin is now inactive; reactivation would revoke saved Automation grants. No activation attempted.")
            self.request(action_link(current["links"], "activate"))
        after = self.plugin_state()
        require(after and after["active"] and after["version"] == current["version"], "Plugin activation not confirmed.")
        print("PASS: plugin is active.", flush=True)
        return after
    def verify(self, assets, version, capture_existing=False):
        public = Client().request("/")
        require(not re.search(rb"<(?:link|script)\b[^>]+(?:wp-internals/|wp-internals[^>]*\.(?:css|js))", public, re.I),
                "Unexpected WP Internals frontend asset.")
        raw = self.request("/wp-admin/admin.php?page=wp-internals")
        page = Page(raw)
        dashboard = page.ids.get("wpi-dashboard", {})
        require(dashboard.get("data-theme") == "light", "Plugin dashboard not confirmed.")
        names = {"uibms.scoped.min.css": "wp-internals-uibms-css", "admin.css": "wp-internals-admin-css"}
        if version != "0.0.6":
            require(all(dashboard.get(k) == v for k, v in {"data-palette": "custom", "data-shape": "sharp", "data-shadow": "default", "data-density": "compact"}.items()), "Custom appearance not confirmed.")
            names["uibms-custom.css"] = "wp-internals-custom-css"
        for filename, ident in names.items():
            href = page.ids.get(ident, {}).get("href", "")
            link = url(href)
            path = urllib.parse.urlsplit(link).path
            require(path == "/wp-content/plugins/wp-internals/assets/css/" + filename, "Unexpected deployed stylesheet URL.")
            require(hashlib.sha256(self.request(link)).hexdigest() == assets[filename], "Deployed stylesheet bytes do not match verified ZIP.")
        if version in ("0.0.44","0.0.45","0.0.46","0.0.47","0.0.48","0.0.49"):
            require(b'class="wpi-header-menu" data-wpi-header-menu' in raw and raw.count(b'class="wpi-nav-group"')==3
                    and b'class="wpi-nav-current"' in raw,"Grouped native header unavailable.")
            menu = re.search(rb'<nav class="wpi-nav"[^>]*>(.*?)</nav>', raw, re.S)
            require(menu is not None, "Primary menu unavailable.")
            links = Page(menu.group(1)).links
            order = [urllib.parse.parse_qs(urllib.parse.urlsplit(link["href"]).query).get("wpi_view",[""])[0] for link in links]
            require(order == ["overview","site_info","core","components","database","runtime","infrastructure","health","findings","settings"],"Primary menu order differs.")
            print("PASS: grouped primary navigation, exact route order and native disclosure.",flush=True)
        if version in ("0.0.50","0.0.51","0.0.52","0.0.53"):
            self.verify_compact_overview(raw)
        if version in ("0.0.43","0.0.44","0.0.45","0.0.46","0.0.47","0.0.48","0.0.49","0.0.50","0.0.51","0.0.52","0.0.53"):
            script = url(page.ids.get("wp-internals-navigation-js", {}).get("src", ""))
            require(urllib.parse.urlsplit(script).path == "/wp-content/plugins/wp-internals/assets/js/navigation.js"
                    and hashlib.sha256(self.request(script)).hexdigest() == assets["navigation.js"],
                    "Asynchronous navigation asset not verified.")
            nonce = dashboard.get("data-wpi-nav-nonce", "")
            require(re.fullmatch(r"[a-zA-Z0-9]{10}", nonce) is not None, "Navigation nonce unavailable.")
            for view in ("overview","core","database","runtime","components","health","site_info","infrastructure","findings","settings"):
                packet = json.loads(self.request("/wp-admin/admin.php?page=wp-internals&wpi_view="+view, nav_nonce=nonce, stage="Read-only navigation fragment"))
                require(packet.get("success") is True and packet.get("data",{}).get("version")==version,
                        "Navigation response not confirmed.")
                html = packet["data"].get("html","").encode("utf-8")
                fragment = Page(html)
                require(fragment.ids.get("wpi-dashboard",{}).get("data-wpi-view")==view and "wpadminbar" not in fragment.ids
                        and "wp-internals-navigation-js" not in fragment.ids, "Navigation returned the wrong workspace or full admin chrome.")
            print("PASS: exact navigation asset and all ten authenticated read-only screen fragments; no diagnostic or maintenance action.",flush=True)
        if version == TARGET:
            health = Page(self.request("/wp-admin/admin.php?page=wp-internals&wpi_view=health"))
            info = Page(self.request("/wp-admin/admin.php?page=wp-internals&wpi_view=site_info"))
            require("wpi-health-heading" in health.ids and "wpi-info-heading" in info.ids,
                    "New Site Health and Site Information screens not confirmed.")
        if version in ("0.0.23","0.0.24","0.0.25","0.0.26","0.0.27","0.0.28","0.0.29","0.0.30","0.0.31","0.0.32","0.0.33","0.0.34","0.0.35","0.0.36","0.0.37","0.0.38","0.0.39","0.0.40","0.0.41","0.0.42","0.0.43","0.0.44","0.0.45","0.0.46","0.0.47","0.0.48","0.0.49","0.0.50","0.0.51","0.0.52","0.0.53"):
            for view in ("core","database","runtime","health"):
                diagnostic_html = self.request("/wp-admin/admin.php?page=wp-internals&wpi_view="+view)
                diagnostics = Page(diagnostic_html)
                if version in ("0.0.25","0.0.26","0.0.27","0.0.28","0.0.29","0.0.30","0.0.31","0.0.32","0.0.33","0.0.34","0.0.35","0.0.36","0.0.37","0.0.38","0.0.39","0.0.40","0.0.41","0.0.42","0.0.43","0.0.44","0.0.45","0.0.46","0.0.47","0.0.48","0.0.49","0.0.50","0.0.51","0.0.52","0.0.53"):
                    require(b"Recorded evidence; see the finding explanation for context." not in diagnostic_html,
                            "Generic evidence filler is still present.")
                    require(b'class="wpi-diagnostic-table"' not in diagnostic_html,
                            "Obsolete diagnostic evidence table is still present.")
                    if view == "core":
                        require("wpi-diagnostic-filter" in diagnostics.ids and all("wpi-diagnostic-select-"+str(i) in diagnostics.ids for i in range(13)),
                                "Grouped WordPress category navigation unavailable.")
                        require(b'wpi-diagnostic-area' in diagnostic_html and (b'wpi-core-compact-tools' if version=='0.0.25' else b'wpi-core-split') in diagnostic_html,
                                "Compact grouped diagnostics layout unavailable.")
                        print("PASS: grouped thirteen-category navigation, search and compact scan controls.",flush=True)
                if version in ("0.0.46","0.0.47") and view == "runtime":
                    require(all(k in diagnostics.ids for k in ("wpi-php-performance","wpi-php-start","wpi-php-snapshot","wpi-php-runtime","wpi-php-memory","wpi-php-limits","wpi-php-extensions","wpi-php-wordpress","wpi-php-advisor")),
                            "Option A PHP workspace unavailable.")
                    require(diagnostic_html.count(b'data-meter="')==3 and diagnostic_html.count(b'data-fact="')==6
                            and diagnostic_html.count(b'data-chart="')==6 and diagnostic_html.count(b'data-php-check="')==7,
                            "PHP meters, facts, charts or retained diagnostic checks missing.")
                    require("disabled" in diagnostics.ids["wpi-php-start"] and diagnostics.ids["wpi-php-start"].get("aria-pressed")=="false",
                            "PHP sample controls must be inert on GET.")
                    require(re.fullmatch(r"[a-zA-Z0-9]{10}",diagnostics.ids["wpi-php-performance"].get("data-php-nonce","")) is not None
                            and b'id="wpi-php-snapshot">Not measured</' in diagnostic_html,
                            "Missing PHP nonce or unexpected sample on initial GET.")
                    php_script=url(diagnostics.ids.get("wp-internals-php-performance-js",{}).get("src",""))
                    require(urllib.parse.urlsplit(php_script).path=="/wp-content/plugins/wp-internals/assets/js/php-performance.js"
                            and hashlib.sha256(self.request(php_script)).hexdigest()==assets["php-performance.js"],
                            "PHP dashboard controller does not match verified package.")
                    print("PASS: Option A PHP workspace, exact asset, three meters, six charts, seven retained checks; inert GET; no live sample requested.",flush=True)
                elif version in ("0.0.48","0.0.49","0.0.50","0.0.51","0.0.52","0.0.53") and view=="runtime":
                    self.verify_php_task_manager(diagnostic_html, diagnostics, assets)
                else:
                    require("wpi-diagnostic-summary" in diagnostics.ids and "wpi-results-heading" in diagnostics.ids,
                            "Diagnostic workspace summary/results unavailable.")
                    require("wp-internals-php-performance-js" not in diagnostics.ids,"PHP module leaked outside its workspace.")
                if version in ("0.0.51","0.0.52","0.0.53") and view == "database":
                    self.verify_database_monitor(diagnostic_html, diagnostics, assets)
                    if version == "0.0.52":
                        self.verify_database_maintenance(diagnostic_html, diagnostics)
                    elif version == "0.0.53":
                        self.verify_cleanup_rows(diagnostic_html, diagnostics)
                else:
                    require("wp-internals-database-performance-js" not in diagnostics.ids,"Database monitor leaked outside its workspace.")
                if view!="database":
                    require("wpi-db-maintenance" not in diagnostics.ids,"Database maintenance leaked outside its workspace.")
                require("wp-internals-infrastructure-js" not in diagnostics.ids, "Infrastructure script unexpectedly loaded on diagnostic page.")
                if version in ("0.0.24","0.0.25","0.0.26","0.0.27","0.0.28","0.0.29","0.0.30","0.0.31","0.0.32","0.0.33","0.0.34","0.0.35","0.0.36","0.0.37","0.0.38","0.0.39","0.0.40","0.0.41","0.0.42","0.0.43","0.0.44","0.0.45","0.0.46","0.0.47","0.0.48","0.0.49","0.0.50","0.0.51","0.0.52","0.0.53") and view == "core":
                    require(all(k in diagnostics.ids for k in ("wpi-core-controls-heading","wpi-diagnostic-workspace")), "Comprehensive WordPress scan workspace unavailable.")
                    if version in ("0.0.26","0.0.27","0.0.28","0.0.29","0.0.30","0.0.31","0.0.32","0.0.33","0.0.34","0.0.35","0.0.36","0.0.37","0.0.38","0.0.39","0.0.40","0.0.41","0.0.42","0.0.43","0.0.44","0.0.45","0.0.46","0.0.47","0.0.48","0.0.49","0.0.50","0.0.51","0.0.52","0.0.53"):
                        require("wpi-core-mode" in diagnostics.ids or diagnostics.ids.get("wpi-core-session",{}).get("data-active")=="1","Scan command or saved active session unavailable.")
                        require(all("wpi-provider-"+key in diagnostics.ids for key in ("wpvulnerability","nvd")),"Advisory verification controls unavailable.")
                        if version in ("0.0.27","0.0.28","0.0.29","0.0.30","0.0.31","0.0.32","0.0.33","0.0.34","0.0.35","0.0.36","0.0.37","0.0.38","0.0.39","0.0.40","0.0.41","0.0.42","0.0.43","0.0.44","0.0.45","0.0.46","0.0.47","0.0.48","0.0.49","0.0.50","0.0.51","0.0.52","0.0.53"):
                            require("wpi-advisory-reference-links" in diagnostics.ids and b"https://www.wordfence.com/threat-intel/vulnerabilities/wordpress-core" in diagnostic_html,"Manual core advisory references unavailable.")
                    else:
                        require("wpi-core-choice" in diagnostics.ids,"Custom scan choice unavailable.")
                    if version in ("0.0.28","0.0.29","0.0.30","0.0.31","0.0.32","0.0.33","0.0.34","0.0.35","0.0.36","0.0.37","0.0.38","0.0.39","0.0.40","0.0.41","0.0.42","0.0.43","0.0.44","0.0.45","0.0.46","0.0.47","0.0.48","0.0.49","0.0.50","0.0.51","0.0.52","0.0.53"):
                        require(b"File changes and recursive permissions" in diagnostic_html and b"wpi_detail=file_latest" in diagnostic_html,"Core filesystem survey links unavailable.")
                        saved=diagnostics.ids.get("wpi-core-session",{})
                        if version in ("0.0.48","0.0.49","0.0.50","0.0.51","0.0.52","0.0.53"):
                            fingerprint=tuple(saved.get(k) for k in ("data-scan-id","data-phase","data-saved","data-active"))
                            if capture_existing:
                                self.scanner_baseline=fingerprint
                            elif getattr(self,"scanner_baseline",fingerprint)!=fingerprint:
                                raise AutomationPreservationStop("Saved scan session changed during deployment; inspect concurrent activity; no reset attempted.")
                            else:
                                print("PASS: saved scanner session unchanged during deployment.",flush=True)
                        for slot in ("file_latest","file_usable"):
                            report=Page(self.request("/wp-admin/admin.php?page=wp-internals&wpi_view=core&wpi_category=core.audit_permissions&wpi_detail="+slot))
                            require("wpi-core-report" in report.ids,"Filesystem report route unavailable.")
                            after=report.ids.get("wpi-core-session",{})
                            if tuple(saved.get(k) for k in ("data-scan-id","data-phase","data-saved"))!=tuple(after.get(k) for k in ("data-scan-id","data-phase","data-saved")):
                                print("NOTE: concurrent scan session change; exact preservation not confirmed.",flush=True)
                        print("PASS: latest and last-complete filesystem report routes; no filesystem scan requested.",flush=True)
                    if version in ("0.0.29","0.0.30","0.0.31","0.0.32","0.0.33","0.0.34","0.0.35","0.0.36","0.0.37","0.0.38","0.0.39","0.0.40","0.0.41","0.0.42","0.0.43","0.0.44","0.0.45","0.0.46","0.0.47","0.0.48","0.0.49","0.0.50","0.0.51","0.0.52","0.0.53"):
                        session=diagnostics.ids.get("wpi-core-session",{})
                        if session.get("data-active")=="1":
                            require("wpi-core-quick-paused" in diagnostics.ids and b'value="core_audit_continue"' in diagnostic_html and b'data-core-field="saved_steps"' in diagnostic_html,"Manual or separate quick scan control unavailable.")
                            require(b'data-progress-phase="file"' in diagnostic_html and b'data-progress-phase="inventory"' in diagnostic_html,"Phase-specific progress unavailable.")
                        else:
                            require("wpi-core-autocontinue" in diagnostics.ids,"Explicit automatic continuation setting unavailable.")
                        print("PASS: corrected scan controls and progress; existing session not advanced during installation.",flush=True)
                    core_script=url(diagnostics.ids.get("wp-internals-core-scan-js",{}).get("src",""))
                    require(urllib.parse.urlsplit(core_script).path=="/wp-content/plugins/wp-internals/assets/js/core-scan.js","Unexpected core scan script URL.")
                    require(hashlib.sha256(self.request(core_script)).hexdigest()==assets["core-scan.js"],"Core scan script differs from reviewed ZIP.")
                    print("PASS: thirteen-category WordPress workspace and exact core scan script; no scan requested.",flush=True)
                else:
                    require("wp-internals-core-scan-js" not in diagnostics.ids,"Core scan script loaded outside its workspace.")
            if version in ("0.0.30","0.0.31","0.0.32","0.0.33","0.0.34","0.0.35","0.0.36","0.0.37","0.0.38","0.0.39","0.0.40","0.0.41","0.0.42","0.0.43","0.0.44","0.0.45","0.0.46","0.0.47","0.0.48","0.0.49","0.0.50","0.0.51","0.0.52","0.0.53"):
                self.verify_security_reports()
            if version in ("0.0.32","0.0.33","0.0.34","0.0.35","0.0.36","0.0.37","0.0.38","0.0.39","0.0.40","0.0.41","0.0.42","0.0.43","0.0.44","0.0.45","0.0.46","0.0.47","0.0.48","0.0.49","0.0.50","0.0.51","0.0.52","0.0.53"):
                self.verify_cron_report()
            if version in ("0.0.33","0.0.34","0.0.35","0.0.36","0.0.37","0.0.38","0.0.39","0.0.40","0.0.41","0.0.42","0.0.43","0.0.44","0.0.45","0.0.46","0.0.47","0.0.48","0.0.49","0.0.50","0.0.51","0.0.52","0.0.53"):
                self.verify_function_report()
            print("PASS: all four diagnostic pages and summary/results routes; no diagnostic run requested.",flush=True)
        if version in ("0.0.36","0.0.37","0.0.38","0.0.39","0.0.40","0.0.41","0.0.42","0.0.43","0.0.44","0.0.45","0.0.46","0.0.47","0.0.48","0.0.49","0.0.50","0.0.51","0.0.52","0.0.53"):
            self.verify_automation_defaults(version, capture_existing=capture_existing)
        if version in ("0.0.37","0.0.38","0.0.39","0.0.40","0.0.41","0.0.42","0.0.43","0.0.44","0.0.45","0.0.46","0.0.47","0.0.48","0.0.49","0.0.50","0.0.51","0.0.52","0.0.53"):
            self.verify_history_view()
        if version in ("0.0.39","0.0.40","0.0.41","0.0.42","0.0.43","0.0.44","0.0.45","0.0.46","0.0.47","0.0.48","0.0.49","0.0.50","0.0.51","0.0.52","0.0.53"):
            self.verify_components_view(version,assets)
        require("wp-internals-infrastructure-js" not in page.ids and "wp-internals-core-scan-js" not in page.ids and "wp-internals-php-performance-js" not in page.ids and "wp-internals-database-performance-js" not in page.ids, "Unexpected module script on Overview.")
        if "infrastructure.js" in assets:
            target = "/wp-admin/admin.php?page=wp-internals&wpi_view=infrastructure"
            infra = Page(self.request(target))
            require("wpi-infra-heading" in infra.ids and "wpi-infra-panes" in infra.ids, "Infrastructure screen not confirmed.")
            require(not infra.ids.get("wpi-infra-snapshot", {}).get("data-time"), "Infrastructure collected implicitly on GET.")
            for section in ("overview","system","storage","limits","cache","network","history"):
                require("wpi-infra-pane-"+section in infra.ids, "Infrastructure category not confirmed.")
            script = url(infra.ids.get("wp-internals-infrastructure-js", {}).get("src", ""))
            require(urllib.parse.urlsplit(script).path == "/wp-content/plugins/wp-internals/assets/js/infrastructure.js", "Unexpected infrastructure script URL.")
            require(hashlib.sha256(self.request(script)).hexdigest() == assets["infrastructure.js"], "Infrastructure script differs from reviewed ZIP.")
            # One explicit, authorized read-only snapshot on the demo. No storage survey, service probe, credentials or metric values logged.
            forms = [f for f in infra.forms if f["attrs"].get("id") == "wpi-infra-refresh"]
            require(len(forms) == 1 and forms[0]["attrs"].get("method","").lower()=="post", "Infrastructure snapshot form unavailable.")
            action, q = endpoint(forms[0]["attrs"].get("action",""), "/wp-admin/admin.php", {"page":"wp-internals","wpi_view":"infrastructure"})
            require(set(q)=={"page","wpi_view"}, "Unexpected Infrastructure action.")
            nonce=forms[0]["fields"].get("wpi_infra_nonce",{}).get("value","")
            require(re.fullmatch(r"[a-zA-Z0-9]{10}",nonce) is not None, "Infrastructure nonce unavailable.")
            fields={"wpi_infra_nonce":nonce,"wpi_infra_action":"refresh","wpi_infra_section":"overview"}
            snapshot=Page(self.request(action,urllib.parse.urlencode(fields).encode(),"application/x-www-form-urlencoded",referer=target,stage="Infrastructure read-only snapshot"))
            require(re.fullmatch(r"[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2} UTC",snapshot.ids.get("wpi-infra-snapshot",{}).get("data-time","")) is not None, "Authorized infrastructure snapshot not confirmed.")
            if version in ("0.0.18","0.0.19","0.0.20","0.0.21","0.0.22","0.0.23","0.0.24","0.0.25","0.0.26","0.0.27","0.0.28","0.0.29","0.0.30","0.0.31","0.0.32","0.0.33","0.0.34","0.0.35","0.0.36","0.0.37","0.0.38","0.0.39","0.0.40","0.0.41","0.0.42","0.0.43","0.0.44","0.0.45","0.0.46","0.0.47","0.0.48","0.0.49","0.0.50","0.0.51","0.0.52","0.0.53"):
                form = forms[0]["attrs"]
                require("wpi-infra-interval" in infra.ids and "wpi-infra-live" in infra.ids and "wpi-infra-apply" in infra.ids, "Compact interval control unavailable.")
                require(re.fullmatch(r"[0-9]{1,6}", form.get("data-interval","")) is not None, "Invalid saved refresh interval.")
                sample_url = url(form.get("data-sample-url",""))
                require(urllib.parse.urlsplit(sample_url).path == "/wp-admin/admin-post.php" and not urllib.parse.urlsplit(sample_url).query, "Unexpected sampling endpoint.")
                # Verify both dedicated read-only response modes, without storing or logging metrics.
                for mode in ("full","fast"):
                    data = urllib.parse.urlencode({"action":"wpi_infra_sample","wpi_infra_nonce":nonce,"wpi_infra_sample":mode}).encode()
                    try:
                        packet=json.loads(self.request(sample_url,data,"application/x-www-form-urlencoded",referer=target,stage="Infrastructure "+mode+" fragment"))
                    except (ValueError,TypeError):
                        raise Stop("Invalid infrastructure fragment response.")
                    require(packet.get("success") is True and packet.get("data",{}).get("mode")==mode,"Unexpected sample response.")
                    if mode=="fast":
                        require(set(packet["data"].get("gauges",{}))=={"cpu","memory","swap"} and "markup" not in packet["data"],"Compute-only fragment not confirmed.")
                    else:
                        require("wpi-infra-tech-table" in packet["data"].get("markup","") and "wpi-infra-missing" in packet["data"].get("markup",""),"Available-first table not confirmed.")
                settings=Page(self.request("/wp-admin/admin.php?page=wp-internals&wpi_view=settings"))
                require("wpi-settings-heading" in settings.ids and "wpi-settings-duration-seconds" in settings.ids and "wpi-infra-settings" not in settings.ids and "wp-internals-infrastructure-js" not in settings.ids,"Settings workspace or isolation not confirmed.")
                if version in ("0.0.19","0.0.20","0.0.21","0.0.22","0.0.23","0.0.24","0.0.25","0.0.26","0.0.27","0.0.28","0.0.29","0.0.30","0.0.31","0.0.32","0.0.33","0.0.34","0.0.35","0.0.36","0.0.37","0.0.38","0.0.39","0.0.40","0.0.41","0.0.42","0.0.43","0.0.44","0.0.45","0.0.46","0.0.47","0.0.48","0.0.49","0.0.50","0.0.51","0.0.52","0.0.53"):
                    require(all(k in settings.ids for k in ("wpi-cache-redis","wpi-cache-memcached","wpi-cache-save")), "Cache integration settings unavailable.")
                    print("PASS: Redis/Valkey and Memcached integration controls; no live service configuration changed.",flush=True)
                if version in ("0.0.21","0.0.22","0.0.23","0.0.24","0.0.25","0.0.26","0.0.27","0.0.28","0.0.29","0.0.30","0.0.31","0.0.32","0.0.33","0.0.34","0.0.35","0.0.36","0.0.37","0.0.38","0.0.39","0.0.40","0.0.41","0.0.42","0.0.43","0.0.44","0.0.45","0.0.46","0.0.47","0.0.48","0.0.49","0.0.50","0.0.51","0.0.52","0.0.53"):
                    require(all("wpi-cache-pane-"+key in infra.ids for key in ("redis","memcached","opcache")), "Shared cache workspaces unavailable.")
                    print("PASS: shared Redis/Valkey, Memcached and OPcache workspaces.",flush=True)
                if version in ("0.0.22","0.0.23","0.0.24","0.0.25","0.0.26","0.0.27","0.0.28","0.0.29","0.0.30","0.0.31","0.0.32","0.0.33","0.0.34","0.0.35","0.0.36","0.0.37","0.0.38","0.0.39","0.0.40","0.0.41","0.0.42","0.0.43","0.0.44","0.0.45","0.0.46","0.0.47","0.0.48","0.0.49","0.0.50","0.0.51","0.0.52","0.0.53"):
                    require("wpi-infra-overview-context" in infra.ids and "wpi-infra-resource-scope" in infra.ids,"Scoped overview or context panels unavailable.")
                    print("PASS: scoped native overview and distinct account-quota placeholders.",flush=True)
                print("PASS: compact controls, personal Settings GET, available-first tables and authorized full/fast samples.",flush=True)
            print("PASS: seven Infrastructure sections, inert GET, exact local script and authorized live-site read-only snapshot.", flush=True)
        if version in ("0.0.46","0.0.47","0.0.48","0.0.49","0.0.50","0.0.51","0.0.52","0.0.53"):
            self.verify_monitoring_preferences(version, capture_existing=capture_existing)
        print("PASS: public homepage, active dashboard and exact deployed CSS.", flush=True)

    @staticmethod
    def verify_compact_overview(raw):
        require(b'class="wpi-header-menu" data-wpi-header-menu' in raw and raw.count(b'class="wpi-nav-group"')==5
                and raw.count(b'class="wpi-nav-dropdown"')==4 and b'class="wpi-nav-current"' in raw,
                "Compact primary navigation unavailable.")
        menu = re.search(rb'<nav class="wpi-nav"[^>]*>(.*?)</nav>', raw, re.S)
        require(menu is not None, "Primary menu unavailable.")
        links = Page(menu.group(1)).links
        keys = ["overview","site_info","findings","core","components","infrastructure","runtime","database","health","health-findings","settings"]
        order = ["overview","site_info","findings","core","components","infrastructure","runtime","database","health","findings","settings"]
        require([link.get("data-wpi-nav-key") for link in links]==keys
                and all(link.get("tabindex")=="0" for link in links)
                and [link.get("data-wpi-nav-key") for link in links if link.get("aria-current")=="page"]==["overview"],
                "Primary menu identity, focus order or current section differs.")
        for link,view in zip(links,order):
            _,query=endpoint(link["href"],"/wp-admin/admin.php",{"page":"wp-internals","wpi_view":view})
            require(set(query)=={"page","wpi_view"},"Unexpected navigation action.")
        cards=[link for link in Page(raw).links if "data-overview-card" in link]
        require([link["data-overview-card"] for link in cards]==["core","components","database","runtime","infrastructure","health"]
                and b'class="panel wpi-overview-versions"' in raw
                and b'class="wpi-overview-ring"' in raw and b'class="wpi-overview-track"' in raw,
                "Overview metric cards or compact environment bar unavailable.")
        for card in cards:
            endpoint(card["href"],"/wp-admin/admin.php",{"page":"wp-internals","wpi_view":card["data-overview-card"]})
        require(b'data-overview-resource="cpu"' in raw and b'data-overview-opcache' in raw
                and b'data-overview-native="1"' in raw,"Scoped observation placeholders unavailable.")
        print("PASS: five clickable parents, four dropdowns, eleven exact menu routes and six evidence-based Overview cards.",flush=True)

    def verify_database_monitor(self, raw, diagnostics, assets):
        root=diagnostics.ids.get("wpi-db-monitor",{})
        require(re.fullmatch(r"[a-zA-Z0-9]{10}",root.get("data-database-nonce","")) is not None,
                "Database monitor capability/nonce unavailable.")
        _,q=endpoint(root.get("data-endpoint",""),"/wp-admin/admin.php",{"page":"wp-internals","wpi_view":"database"})
        require(set(q)=={"page","wpi_view"},"Unexpected database observation route.")
        keys=re.findall(rb'data-db-metric="([a-z_]+)"',raw)
        require(keys==[b"latency",b"activity",b"connections",b"running",b"slow",b"buffer",b"hits",b"locks",b"lock_rate",b"temporary",b"disk_temp",b"errors",b"read",b"write"]
                and b'class="wpi-db-actions" hidden' in raw and b'data-db-start' in raw and b'data-db-stop disabled' in raw
                and b'Monitoring is off.' in raw and b'No observations yet' in raw,
                "Database observation workspace unavailable or not inert.")
        for check in (b"database.version",b"database.connection",b"database.tables",b"database.options",b"database.transients",b"database.revisions"):
            require(check in raw,"Previously recorded database diagnostic missing.")
        script=url(diagnostics.ids.get("wp-internals-database-performance-js",{}).get("src",""))
        require(urllib.parse.urlsplit(script).path=="/wp-content/plugins/wp-internals/assets/js/database-performance.js"
                and hashlib.sha256(self.request(script)).hexdigest()==assets["database-performance.js"],
                "Database observation controller differs from verified package.")
        print("PASS: fourteen database metric selectors, inert initial GET, retained diagnostics, exact controller asset; no live observation requested.",flush=True)

    @staticmethod
    def verify_database_maintenance(raw, diagnostics):
        require("wpi-db-maintenance" in diagnostics.ids and b"Database Maintenance &amp; Optimization" in raw
                and b"Nothing runs automatically." in raw and b"Recent maintenance operations" in raw,
                "Database maintenance workspace unavailable.")
        forms=[f for f in diagnostics.forms if f["fields"].get("action",{}).get("value")=="wpi_database_maintenance"]
        require(len(forms)==2,"Initial database maintenance GET must expose only two preview forms.")
        expected=[
            ["transients","spam","trash_comments","auto_drafts","trash_posts","revisions","autosaves","orphan_postmeta","orphan_commentmeta","orphan_termmeta","orphan_relationships"],
            ["check","analyze","optimize","repair"]]
        for form,keys in zip(forms,expected):
            fields=form["fields"]
            _,q=endpoint(form["attrs"].get("action",""),"/wp-admin/admin-post.php",{})
            require(not q and form["attrs"].get("method")=="post"
                    and fields.get("wpi_db_intent",{}).get("value")=="preview"
                    and re.fullmatch(r"[a-zA-Z0-9]{10}",fields.get("wpi_nonce",{}).get("value","")) is not None
                    and [i.get("value") for i in form["inputs"] if i.get("name")=="operation" and i.get("type")=="radio"]==keys
                    and not any(k in fields for k in ("wpi_db_confirm","wpi_db_backup","wpi_db_token")),
                    "Unexpected initial maintenance operation, authorization or route.")
        require(b'data-db-maint-execute' not in raw and b'data-db-maint-preview' not in raw
                and b'name="keep" type="number" min="1" max="50" value="5"' in raw,
                "Unexpected live preview/execution controls or revision retention default.")
        print("PASS: eleven cleanup choices and four native table actions, inert initial GET, exact nonce-protected preview forms; no maintenance or preview submitted.",flush=True)

    @staticmethod
    def verify_cleanup_rows(raw, diagnostics):
        require("wpi-db-maintenance" in diagnostics.ids and "wpi-db-cleanup-manager" in diagnostics.ids
                and b"Database Maintenance &amp; Optimization" in raw and b"Nothing runs automatically." in raw
                and b"Recent maintenance operations" in raw,
                "Cleanup action workspace unavailable.")
        keys=["transients","spam","trash_comments","auto_drafts","trash_posts","revisions","autosaves","orphan_postmeta","orphan_commentmeta","orphan_termmeta","orphan_relationships"]
        forms=[f for f in diagnostics.forms if f["fields"].get("action",{}).get("value")=="wpi_database_maintenance"]
        require(len(forms)==12,"Initial cleanup GET must have eleven independent previews and one table preview.")
        for i,form in enumerate(forms):
            fields=form["fields"]
            _,q=endpoint(form["attrs"].get("action",""),"/wp-admin/admin-post.php",{})
            require(not q and form["attrs"].get("method")=="post"
                    and fields.get("wpi_db_intent",{}).get("value")=="preview"
                    and re.fullmatch(r"[a-zA-Z0-9]{10}",fields.get("wpi_nonce",{}).get("value","")) is not None
                    and not any(k in fields for k in ("wpi_db_confirm","wpi_db_backup","wpi_db_token")),
                    "Unexpected initial cleanup authorization or route.")
            operations=[x for x in form["inputs"] if x.get("name")=="operation"]
            if i<len(keys):
                key=keys[i]
                row=diagnostics.ids.get("wpi-cleanup-"+key,{})
                button=diagnostics.ids.get("wpi-cleanup-"+key+"-button",{})
                require(len(operations)==1 and operations[0].get("type")=="hidden" and operations[0].get("value")==key
                        and row.get("data-db-cleanup")==key and button.get("data-db-cleanup-button")==key
                        and button.get("type")=="submit",
                        "Independent cleanup action missing or mismatched.")
                if key=="revisions":
                    keep=fields.get("keep",{})
                    require(keep.get("type")=="number" and keep.get("min")=="1" and keep.get("max")=="50"
                            and re.fullmatch(r"[1-9]|[1-4][0-9]|50",keep.get("value","")) is not None,
                            "Revision retention missing or invalid.")
                else:
                    require("keep" not in fields,"Unexpected retention field on unrelated cleanup.")
            else:
                require([x.get("value") for x in operations]==["check","analyze","optimize","repair"]
                        and all(x.get("type")=="radio" for x in operations),"Original table actions changed.")
        require(raw.count(b'data-db-cleanup-status="')==11 and raw.count(b'data-db-cleanup-button="')==11
                and b'data-db-maint-execute' not in raw and b'data-db-maint-preview' not in raw,
                "Unexpected live preview/execution controls or missing per-action result states.")
        print("PASS: eleven independent cleanup buttons and retained result states, revision retention only on its row, four original table actions; inert GET, no maintenance or preview submitted.",flush=True)

    def verify_php_task_manager(self, raw, diagnostics, assets):
        ids=("wpi-php-performance","wpi-php-state","wpi-php-workload","wpi-php-period","wpi-php-chart",
             "wpi-php-chart-value","wpi-php-selected","wpi-php-workloads","wpi-php-native-runtime","wpi-php-records",
             "wpi-php-runtime","wpi-php-memory","wpi-php-limits","wpi-php-extensions","wpi-php-wordpress","wpi-php-advisor")
        require(all(k in diagnostics.ids for k in ids), "Task Manager or retained PHP diagnostic controls unavailable.")
        require(b'design-c' in raw and raw.count(b'data-select-metric="')==7
                and raw.count(b'data-php-check="')==7 and raw.count(b'id="wpi-php-runtime"')==1
                and diagnostics.ids["wpi-php-chart"].get("viewbox")=="0 0 720 264"
                and "hidden" in diagnostics.ids["wpi-php-native-runtime"]
                and "wpi-php-start" not in diagnostics.ids and "wpi-php-stop" not in diagnostics.ids
                and "wpi-php-pause" not in diagnostics.ids,
                "Task Manager layout, adaptive metrics or inert initial state not confirmed.")
        root=diagnostics.ids["wpi-php-performance"]
        require(re.fullmatch(r"[a-zA-Z0-9]{10}",root.get("data-php-nonce","")) is not None,
                "Missing authenticated PHP report nonce.")
        endpoint(root.get("data-report-url",""),"/wp-admin/admin.php",{"page":"wp-internals","wpi_view":"runtime"})
        require(b"Awaiting observations" in raw and b"Awaiting measurements" in raw,
                "Initial PHP dashboard contains unexpected measured values.")
        php_script=url(diagnostics.ids.get("wp-internals-php-performance-js",{}).get("src",""))
        require(urllib.parse.urlsplit(php_script).path=="/wp-content/plugins/wp-internals/assets/js/php-performance.js"
                and hashlib.sha256(self.request(php_script)).hexdigest()==assets["php-performance.js"],
                "PHP Task Manager controller does not match verified package.")
        print("PASS: Option C PHP Task Manager, seven metric selectors and retained checks, exact controller, inert GET; no PHP report or sampling requested.",flush=True)

    def verify_monitoring_preferences(self, version, capture_existing=False):
        # GET-only verification of the administrator's personal defaults.
        route="/wp-admin/admin.php?page=wp-internals&wpi_view=settings&wpi_settings_category=monitoring"
        settings=Page(self.request(route))
        forms=[f for f in settings.forms if "wpi_settings_nonce" in f["fields"]]
        require(len(forms)==1,"Personal monitoring settings form unavailable.")
        fields=forms[0]["fields"]
        def profile(prefix,key,legacy_hidden=False):
            values=[]
            for unit,max_value in (("hours",99),("minutes",59),("seconds",59)):
                item=fields.get(prefix+unit,{})
                value=item.get("value","")
                require(item.get("type")=="number" and re.fullmatch(r"[0-9]{1,2}",value) is not None and int(value)<=max_value,"Invalid saved monitoring duration.")
                values.append(int(value))
            interval=values[0]*3600+values[1]*60+values[2]
            checkbox=fields.get(key,{})
            require(1<=interval<=359999,"Invalid saved monitoring interval.")
            if legacy_hidden:
                require(checkbox.get("type")=="hidden" and checkbox.get("value") in ("0","1"),"Invalid retained legacy PHP display preference.")
                return interval,checkbox["value"]=="1"
            require(checkbox.get("type")=="checkbox" and checkbox.get("value")=="1","Invalid saved monitoring profile.")
            return interval,"checked" in checkbox
        infrastructure=profile("wpi_duration_","wpi_default_live")
        display=[i.get("value") for i in forms[0]["inputs"] if i.get("name")=="wpi_missing_open" and "checked" in i]
        require(len(display)==1 and display[0] in ("0","1"),"Invalid saved information display preference.")
        php=None
        passive_rate=None
        if version in ("0.0.47","0.0.48","0.0.49","0.0.50","0.0.51","0.0.52","0.0.53"):
            require(all(k in settings.ids for k in ("wpi-monitoring-infrastructure","wpi-monitoring-php","wpi-settings-php-duration-hours","wpi-settings-php-duration-minutes","wpi-settings-php-duration-seconds")),"Unified monitoring controls unavailable.")
            php=profile("wpi_php_duration_","wpi_php_default_live",legacy_hidden=version in ("0.0.48","0.0.49","0.0.50","0.0.51","0.0.52","0.0.53"))
            runtime=Page(self.request("/wp-admin/admin.php?page=wp-internals&wpi_view=runtime"))
            root=runtime.ids.get("wpi-php-performance",{})
            require(root.get("data-interval")==str(php[0]) and root.get("data-live-default")==str(int(php[1])),"PHP dashboard does not use saved profile.")
            if version in ("0.0.48","0.0.49","0.0.50","0.0.51","0.0.52","0.0.53"):
                passive=settings.selects.get("wpi-php-passive-rate",{})
                options=passive.get("options",[])
                require(passive.get("attrs",{}).get("name")=="wpi_php_passive_rate"
                        and [o.get("value") for o in options]==["0","1","5","10","100"],
                        "PHP passive collection settings unavailable.")
                selected=[o.get("value") for o in options if "selected" in o]
                require(len(selected)==1 and selected[0] in ("0","1","5","10","100"),"Invalid saved passive PHP collection preference.")
                passive_rate=selected[0]
                baseline=getattr(self,"monitoring_baseline",None)
                # Existing native grants are preserved, not re-enabled or reset.
                if baseline is not None:
                    expected_rate=baseline[3] if len(baseline)>3 and baseline[3] is not None else "0"
                    if passive_rate!=expected_rate:
                        raise AutomationPreservationStop("Passive PHP collection preference changed; no settings will be overwritten.")
                elif not capture_existing and passive_rate!="0":
                    raise AutomationPreservationStop("Passive PHP collection is not disabled; no unapproved settings change or rollback attempted.")
                require("wpi-php-start" not in runtime.ids and "wpi-php-workload" in runtime.ids,
                        "Task Manager or preserved display settings unavailable.")
                print("PASS: saved PHP site collection preference, independent dashboard refresh interval and legacy preference verified; GET only.",flush=True)
            else:
                require(all(k in runtime.ids for k in ("wpi-php-interval","wpi-php-interval-label","wpi-php-duration-hours","wpi-php-duration-minutes","wpi-php-duration-seconds","wpi-php-apply","wpi-php-default")),"Shared PHP duration controls unavailable.")
            require(any("wpi_view=settings&wpi_settings_category=monitoring" in a.get("href","") for a in runtime.links),"PHP monitoring settings link unavailable.")
        infra=Page(self.request("/wp-admin/admin.php?page=wp-internals&wpi_view=infrastructure"))
        refresh=infra.ids.get("wpi-infra-refresh",{})
        require(refresh.get("data-interval")==str(infrastructure[0]) and refresh.get("data-live-default")==str(int(infrastructure[1])),"Infrastructure dashboard does not use saved profile.")
        snapshot=(infrastructure,display[0],php,passive_rate)
        baseline=getattr(self,"monitoring_baseline",None)
        if baseline is None:
            self.monitoring_baseline=snapshot
        elif snapshot[:2]!=baseline[:2] or (baseline[2] is not None and php is not None and php!=baseline[2]):
            raise AutomationPreservationStop("Saved monitoring or display preferences changed; no settings will be overwritten.")
        # The previous release did not render PHP settings. Compare them only
        # when both builds expose the profile; never rewrite an unseen value.
        if php is not None:
            print("PASS: independent Infrastructure/PHP saved monitoring profiles, dashboard propagation, PHP duration and Settings link; GET only. Retained personal PHP live preference "+("enabled" if php[1] else "disabled")+".",flush=True)
        if baseline is not None:
            print("PASS: previously visible personal monitoring and display preferences unchanged; no settings form submitted.",flush=True)

    def verify_history_view(self):
        # Read already recorded evidence only. No scan, save or native event action.
        route="/wp-admin/admin.php?page=wp-internals&wpi_view=findings&wpi_tab=history"
        raw=self.request(route)
        page=Page(raw)
        require("wpi-history" in page.ids and "wpi-history-heading" in page.ids,
                "History workspace unavailable.")
        forms=[f for f in page.forms if f["fields"].get("wpi_tab",{}).get("value")=="history"]
        require(bool(forms) and all(f["attrs"].get("method","").lower()=="get"
                and f["fields"].get("wpi_view",{}).get("value")=="findings"
                and "wpi_nonce" not in f["fields"] and "action" not in f["fields"] for f in forms),
                "History route is not read-only.")
        require("wp-internals-core-scan-js" not in page.ids and "wp-internals-infrastructure-js" not in page.ids,
                "Unexpected diagnostic script on History.")
        scheduled=Page(self.request(route+"&wpi_area=core&wpi_check=core.audit_version&wpi_lane=scheduled_cli"))
        require("wpi-history" in scheduled.ids,"Scheduled history view unavailable.")
        print("PASS: recorded History workspace and scheduled history route are GET only; no new scan/event/notification requested.",flush=True)

    def verify_components_view(self,version,assets):
        # Recorded-only navigation, including already retained user reports.
        route="/wp-admin/admin.php?page=wp-internals&wpi_view=components"
        for key in ("plugins","themes","special","requirements","dependencies","updates","files","ownership"):
            raw=self.request(route+"&wpi_category=components."+key)
            page=Page(raw)
            require("wpi-components" in page.ids and "wpi-components-heading" in page.ids,
                    "Component diagnostic workspace unavailable.")
            require(not any(k in page.ids for k in ("wpi-internals-core-scan-js","wpi-internals-infrastructure-js","wp-internals-component-advisory-js")),
                    "Unexpected diagnostic script on component workspace.")
            require(b"No recorded component observation" in raw or b"Latest recorded summary" in raw,
                    "Recorded component report state not confirmed.")
            forms=[f for f in page.forms if f["fields"].get("action",{}).get("value")=="wpi_run_diagnostics"]
            if key in ("files","ownership") and not forms:
                require(b"Run an authorized inventory check first" in raw,"Uninitialized component selection is not restricted.")
            else:
                require(len(forms)==1 and forms[0]["attrs"].get("method","").lower()=="post"
                        and "wpi_nonce" in forms[0]["fields"],"Explicit component action unavailable.")
                endpoint(forms[0]["attrs"].get("action",""),"/wp-admin/admin-post.php",{})
            if version in ("0.0.40","0.0.41","0.0.42","0.0.43","0.0.44","0.0.45","0.0.46","0.0.47","0.0.48","0.0.49","0.0.50","0.0.51","0.0.52","0.0.53"):
                require(raw.count(b'class="wpi-component-nav-title"')==9 and raw.count(b'class="wpi-component-nav-group"')==4,
                        "Grouped navigation unavailable.")
                inventory = version in ("0.0.45","0.0.46","0.0.47","0.0.48","0.0.49","0.0.50","0.0.51","0.0.52","0.0.53") and key in ("plugins","themes")
                if inventory:
                    require(b'class="stack wpi-component-inventory-view"' in raw,"Infrastructure-style component inventory workspace unavailable.")
                if version in ("0.0.41","0.0.42","0.0.43","0.0.44","0.0.45","0.0.46","0.0.47","0.0.48","0.0.49","0.0.50","0.0.51","0.0.52","0.0.53") and b"Recorded component detail" in raw and b"retained rows match this selection" in raw and b"No matching retained component detail" not in raw:
                    table = b'class="wpi-component-table wpi-component-inventory"' if inventory else b'class="wpi-component-table"'
                    require(table in raw and b'class="wpi-component-cell-label"' in raw,
                            "Responsive component report markup unavailable.")
                    if inventory:
                        require(b'class="wpi-component-record-identity"' in raw and b'class="wpi-component-record-declarations"' in raw,
                                "Native inventory identity and retained declarations unavailable.")
                if key in ("plugins","themes","updates"):
                    require((b"Native maintenance" in raw or (version in ("0.0.42","0.0.43","0.0.44","0.0.45","0.0.46","0.0.47","0.0.48","0.0.49","0.0.50","0.0.51","0.0.52","0.0.53") and b"native maintenance" in raw)) and b"Check for updates" in raw,"Native maintenance controls unavailable.")
                if version in ("0.0.42","0.0.43","0.0.44","0.0.45","0.0.46","0.0.47","0.0.48","0.0.49","0.0.50","0.0.51","0.0.52","0.0.53"):
                    require(b'class="panel stack wpi-component-toolbar"' in raw and b'class="wpi-component-disclosure"' in raw,"Compact component controls unavailable.")
        if version in ("0.0.40","0.0.41","0.0.42","0.0.43","0.0.44","0.0.45","0.0.46","0.0.47","0.0.48","0.0.49","0.0.50","0.0.51","0.0.52","0.0.53"):
            raw=self.request(route+"&wpi_category=components.vulnerabilities")
            page=Page(raw)
            require("wpi-components" in page.ids and b"Recorded component coverage" in raw and b"WPVulnerability" in raw,
                    "Recorded component advisory workspace unavailable.")
            if version in ("0.0.41","0.0.42","0.0.43","0.0.44","0.0.45","0.0.46","0.0.47","0.0.48","0.0.49","0.0.50","0.0.51","0.0.52","0.0.53") and b'name="wpi_targets[]"' in raw:
                require(b'class="wpi-component-table"' in raw and b'class="wpi-component-version"' in raw and b'class="wpi-component-identity"' in raw,
                        "Responsive advisory report markup unavailable.")
            script=url(page.ids.get("wp-internals-component-advisory-js",{}).get("src",""))
            require(urllib.parse.urlsplit(script).path=="/wp-content/plugins/wp-internals/assets/js/component-advisory.js",
                    "Unexpected advisory script URL.")
            require(hashlib.sha256(self.request(script)).hexdigest()==assets["component-advisory.js"],
                    "Advisory script differs from reviewed ZIP.")
            for f in page.forms:
                if f["fields"].get("action",{}).get("value")=="wpi_component_work":
                    require(f["attrs"].get("method","").lower()=="post" and "wpi_nonce" in f["fields"],
                            "Advisory action is not an explicit nonce-protected POST.")
                    endpoint(f["attrs"].get("action",""),"/wp-admin/admin-post.php",{})
            print("PASS: nine grouped routes, maintenance and advisory controls; GET only, no scans or mutations.",flush=True)
            if version in ("0.0.45","0.0.46","0.0.47","0.0.48","0.0.49","0.0.50","0.0.51","0.0.52","0.0.53"):
                print("PASS: plugin/theme inventory workspace and native disclosure markup where retained detail exists; no new observation.",flush=True)
        raw=self.request("/wp-admin/admin.php?page=wp-internals&wpi_view=findings&wpi_tab=history&wpi_area=components&wpi_check=components.plugins&wpi_lane=manual_web")
        page=Page(raw)
        require("wpi-history" in page.ids and not any(f["fields"].get("action",{}).get("value")=="wpi_run_diagnostics" for f in page.forms),
                "Recorded-only component history unavailable.")
        print("PASS: component routes and manual history; GET only, no collection or component changes.",flush=True)

    def verify_automation_defaults(self, version, capture_existing=False):
        # Read-only verification. Never submit an automation form or request a live event.
        legacy="/wp-admin/admin.php?page=wp-internals&wpi_view=automation"
        route=legacy
        if version in ("0.0.38","0.0.39","0.0.40","0.0.41","0.0.42","0.0.43","0.0.44","0.0.45","0.0.46","0.0.47","0.0.48","0.0.49","0.0.50","0.0.51","0.0.52","0.0.53"):
            settings_route="/wp-admin/admin.php?page=wp-internals&wpi_view=settings"
            settings=Page(self.request(settings_route))
            route=settings_route+"&wpi_settings_category=automation"
            require("wpi-settings-heading" in settings.ids and "wpi-automation" not in settings.ids
                    and any("wpi_view=settings&wpi_settings_category=automation" in a["href"] for a in settings.links)
                    and not any(a["href"].endswith("wpi_view=automation") for a in settings.links),
                    "Automation relocation from main navigation to Settings not confirmed.")
            for suffix in ("","&wpi_tab=notifications"):
                compat=Page(self.request(legacy+suffix))
                require("wpi-settings-heading" in compat.ids and "wpi-automation" in compat.ids,
                        "Legacy Automation bookmark unavailable.")
            moved=Page(self.request(route))
            require("wpi-settings-heading" in moved.ids and "wpi-automation-heading" in moved.ids
                    and "wpi-settings-duration-seconds" not in moved.ids
                    and not any("wpi_settings_nonce" in f["fields"] for f in moved.forms)
                    and any("wpi_view=settings&wpi_settings_category=automation&wpi_tab=notifications" in a["href"] for a in moved.links),
                    "Independent Automation Settings controls not confirmed.")
            print("PASS: Settings > Automation, both legacy routes, independent controls; read-only navigation.",flush=True)
        raw=self.request(route)
        page=Page(raw)
        require("wpi-automation" in page.ids and "wpi-automation-heading" in page.ids,
                "Automation workspace unavailable.")
        forms=[f["fields"] for f in page.forms if f["fields"].get("action",{}).get("value")=="wpi_automation"]
        profiles=[f for f in forms if f.get("wpi_action",{}).get("value")=="save_profile"]
        require(len(profiles)==3 and {f.get("wpi_profile",{}).get("value") for f in profiles}=={"wordpress","database","php"},
                "Scheduled profiles unavailable.")
        require(all(f.get("wpi_enabled",{}).get("type")=="checkbox"
                    and f.get("wpi_enabled",{}).get("value")=="1"
                    and f.get("wpi_hours",{}).get("type")=="number"
                    and re.fullmatch(r"[1-9][0-9]{0,2}",f.get("wpi_hours",{}).get("value","")) is not None
                    and 1<=int(f["wpi_hours"]["value"])<=168 for f in profiles),
                "Demo scheduling preference shape is invalid or unavailable.")
        preferences=tuple(sorted((f["wpi_profile"]["value"],int(f["wpi_hours"]["value"]),
                                  "checked" in f["wpi_enabled"]) for f in profiles))
        # The checked save controls and native disable forms must agree.
        # Enabled profiles are existing owner grants, never new deployment consent.
        disabled_controls=[(f.get("wpi_profile",{}).get("value"),f.get("wpi_hours",{}).get("value"))
                           for f in forms if f.get("wpi_action",{}).get("value")=="disable_profile"]
        expected_controls=[(key,str(hours)) for key,hours,enabled in preferences if enabled]
        require(len(disabled_controls)==len(expected_controls) and set(disabled_controls)==set(expected_controls),
                "Inconsistent saved scheduling controls.")
        raw=self.request(route+"&wpi_tab=notifications")
        page=Page(raw)
        forms=[f for f in page.forms if f["fields"].get("action",{}).get("value")=="wpi_automation"]
        fields=[f["fields"] for f in forms]
        enable=[f for f in fields if f.get("wpi_action",{}).get("value")=="enable_mail"]
        disable=[f for f in fields if f.get("wpi_action",{}).get("value")=="disable_mail"]
        require("wpi-automation" in page.ids and len(enable)==1 and len(disable)<=1
                and enable[0].get("wpi_consent",{}).get("type")=="checkbox"
                and enable[0]["wpi_consent"].get("value")=="1"
                and "checked" not in enable[0]["wpi_consent"],
                "Demo email consent control unavailable or inconsistent.")
        # The unchecked consent checkbox is a new-authorization form, not saved
        # consent. Only presence of the native disable action indicates opt-in.
        mail=bool(disable)
        severity_forms=[f for f in forms if f["fields"].get("wpi_action",{}).get("value")=="severity"]
        require(len(severity_forms)==1,"Notification preference control unavailable.")
        radios=[a for a in severity_forms[0]["inputs"] if a.get("name")=="wpi_severity"]
        require(len(radios)==2 and all(a.get("type")=="radio" for a in radios)
                and {a.get("value") for a in radios}=={"warning","critical"}
                and sum("checked" in a for a in radios)==1,
                "Invalid notification severity preference.")
        severity=next(a["value"] for a in radios if "checked" in a)
        # Compare only in this process; never print identities, grants, HTML or addresses.
        alerts=tuple(sorted((f["wpi_action"]["value"],f.get("wpi_alert",{}).get("value",""))
                            for f in fields if f.get("wpi_action",{}).get("value") in ("read","dismiss")))
        require(all(v and len(v)<=64 and re.fullmatch(r"[A-Za-z0-9_-]+",v) for _,v in alerts)
                and len(alerts)<=200 and len(set(alerts))==len(alerts)
                and all(("dismiss",v) in alerts for action,v in alerts if action=="read"),
                "Unexpected retained inbox controls.")
        empty=b"No notifications yet." in raw
        require(not empty or not alerts,"Inconsistent retained inbox state.")
        snapshot=(preferences,mail,severity,empty,alerts)
        baseline=getattr(self,"automation_baseline",None)
        if baseline is None:
            if not capture_existing:
                require(not any(enabled for _,_,enabled in preferences) and not mail,
                        "New or previously unobserved Automation state is unexpectedly enabled.")
            self.automation_baseline=snapshot
        else:
            if snapshot[:3]!=baseline[:3]:
                raise AutomationPreservationStop("Saved scheduling, email or notification preferences changed; no settings will be overwritten.")
            # Existing native schedules may append alerts normally. Never infer
            # data loss from additions, but do not claim preservation if a
            # previously visible alert disappeared or its read controls changed.
            old_ids={v for _,v in baseline[4]}
            if {pair for pair in alerts if pair[1] in old_ids}!=set(baseline[4]) or (not baseline[3] and empty):
                raise AutomationPreservationStop("Previously visible inbox state changed; do not overwrite or replay.")
        custom=sum(hours!=24 for _,hours,_ in preferences)
        count=sum(enabled for _,_,enabled in preferences)
        print("PASS: three valid saved schedule profiles (%d enabled, %d non-default intervals); email digest %s; notification preference confirmed; GET only." % (count,custom,"enabled" if mail else "disabled"),flush=True)
        if baseline is not None:
            print("PASS: saved schedule, email and notification preferences and prior visible inbox controls unchanged; no Automation action submitted.",flush=True)

    def verify_function_report(self):
        html=self.request("/wp-admin/admin.php?page=wp-internals&wpi_view=core&wpi_category=core.audit_functionality&wpi_detail=functions")
        page=Page(html)
        require("wpi-core-report" in page.ids and "wpi-function-tests" in page.ids,"Functional report route unavailable.")
        for slot in ("function_latest","function_usable","function_cache","function_media"):
            require(page.ids.get("wpi-"+slot,{}).get("data-state") in ("not_tested","complete","partial"),"Functional report state unavailable.")
        for command in ("core_audit_function_tests","core_audit_cache_test","core_audit_media_test"):
            require(('value="'+command+'"').encode() in html,"Independent functional test control unavailable.")
        print("PASS: authenticated functional report and three independent test controls; no functional test on GET.",flush=True)

    def verify_cron_report(self):
        html=self.request("/wp-admin/admin.php?page=wp-internals&wpi_view=core&wpi_category=core.audit_cron&wpi_detail=cron")
        page=Page(html)
        require("wpi-core-report" in page.ids and "wpi-cron-test" in page.ids and "wpi-cron-test-status" in page.ids,
                "Cron report or isolated test controls unavailable.")
        require(page.ids["wpi-cron-test-status"].get("data-state") in ("not_verified","pending","not_observed","observed","observed_late","cancelled","schedule_failed"),"Unknown Cron test state.")
        print("PASS: authenticated Cron report and isolated test controls; no event scheduled on GET.",flush=True)

    def verify_security_reports(self):
        # GET-only, fixed current-site report routes; no session continuation,
        # audit execution, account identities or raw report values in logs.
        for category in ("core.audit_security", "core.audit_roles"):
            for slot in ("security_latest", "security_usable"):
                html = self.request("/wp-admin/admin.php?page=wp-internals&wpi_view=core&wpi_category="+category+"&wpi_detail="+slot)
                page = Page(html)
                require("wpi-core-report" in page.ids and "wpi-diagnostic-workspace" in page.ids,
                        "Advanced security report route unavailable.")
                require(b"No readable report in this slot." in html or b"Selected stored primitive grants" in html,
                        "Advanced security report state unavailable.")
        print("PASS: latest and last-complete security report routes for security and roles; no audit requested.", flush=True)

    def verify_providers(self):
        # Owner-authorized provider probes only. Never start, advance or cancel a scan.
        target="/wp-admin/admin.php?page=wp-internals&wpi_view=core&wpi_category=core.audit_vulnerabilities"
        def saved_session(page):
            row=page.ids.get("wpi-core-session",{})
            return tuple(row.get(k) for k in ("data-scan-id","data-phase","data-saved"))
        allowed={"parsed","partial","stale","unreachable","http_error","rate_limited","invalid_response","unsupported_version","no_advisory_list"}
        for provider in ("wpvulnerability","nvd"):
            try:
                before=Page(self.request(target))
                key="wpi-provider-"+provider
                require(key in before.ids,"Provider control unavailable.")
                forms=[f for f in before.forms if f["fields"].get("wpi_choice",{}).get("value")==provider and f["fields"].get("action",{}).get("value")=="wpi_run_diagnostics"]
                require(len(forms)==1 and forms[0]["attrs"].get("method","").lower()=="post","Provider form unavailable.")
                action,query=endpoint(forms[0]["attrs"].get("action",""),"/wp-admin/admin-post.php",{})
                require(not query,"Unexpected provider action.")
                nonce=forms[0]["fields"].get("wpi_nonce",{}).get("value","")
                require(re.fullmatch(r"[a-zA-Z0-9]{10}",nonce) is not None,"Provider nonce unavailable.")
                fields={"action":"wpi_run_diagnostics","wpi_nonce":nonce,"wpi_group":"core_audit_provider_probe","wpi_choice":provider}
                after=Page(self.request(action,urllib.parse.urlencode(fields).encode(),"application/x-www-form-urlencoded",referer=target,stage="explicit advisory provider verification"))
                result=after.ids.get(key,{})
                attempt=result.get("data-attempt","")
                require(re.fullmatch(r"[a-f0-9]{32}",attempt) is not None and attempt!=before.ids[key].get("data-attempt"),"New provider response not recorded.")
                require(result.get("data-state") in allowed,"Unknown provider status.")
                unchanged=saved_session(before)==saved_session(after)
                reason=result.get("data-reason","")
                safe_reasons={"null_advisory_list","unconfirmed_product","invalid_timestamp","invalid_envelope","provider_error","missing_product_data","version_mismatch","missing_advisory_list","invalid_advisory_list","record_limit","empty_body","invalid_json","response_limit","invalid_nvd_page","more_pages","last_page","complete","inconsistent","page_failed","page_limit","storage_limit"}
                detail=(" ("+reason+")") if reason in safe_reasons else ""
                print("LIVE DEMO PROVIDER: "+provider+" "+result["data-state"]+detail+"; "+("saved scan session unchanged" if unchanged else "concurrent session change; preservation not confirmed"),flush=True)
            except Exception:
                # A third-party outage or failed probe must not trigger plugin rollback.
                # Never print credential-bearing request objects, HTML, or raw responses.
                print("LIVE DEMO PROVIDER: "+provider+" verification_not_confirmed",flush=True)


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--target", type=Path, required=True)
    parser.add_argument("--target-sha", required=True)
    parser.add_argument("--recovery-dir", type=Path, required=True)
    parser.add_argument("--preflight", action="store_true")
    args = parser.parse_args()
    new, assets = checked_zip(args.target, TARGET, args.target_sha)
    recovery = {v: checked_zip(args.recovery_dir / ("wp-internals-" + v + ".zip"), v, digest) for v,digest in RECOVERY.items()}
    # Verify a healthy public route before any login or mutation.
    Client().request("/")
    c = Client()
    c.login()
    current = c.preflight()
    if current:
        require(current["version"] == TARGET or current["version"] in recovery, "Unexpected installed version; no replacement performed.")
        print("Observed installed version " + current["version"] + ".", flush=True)
    else:
        print("WP Internals not found in the native plugin list.", flush=True)
    if args.preflight:
        print("PASS: read-only deployment preflight; no plugin files changed.", flush=True)
        return
    previous = current["version"] if current and current["version"] != TARGET else None
    if previous:
        old, old_assets = recovery[previous]
        if current["active"]:
            c.verify(old_assets, previous, capture_existing=True)
        print("Previous known development archive retained for recovery; not a full server backup.", flush=True)
    attempted = False
    try:
        if current is None or current["version"] != TARGET:
            attempted = True
            after = c.install(TARGET, new, current)
        else:
            after = current
        # Confirm assets before changing the activation state of an already-installed build.
        if not after["active"]:
            attempted = True
        after = c.activate(after)
        c.verify(assets, TARGET, capture_existing=bool(current and current["active"] and not previous))
    except AutomationPreservationStop:
        print("Automation preservation not confirmed; stopping without resaving settings, reactivating or automatic rollback. Inspect demo state.",flush=True)
        raise
    except Stop:
        if attempted:
            print("Deployment verification failed after a possible site change; checking recovery.", flush=True)
            try:
                now = c.plugin_state()
                if previous and current["active"] and getattr(c,"automation_baseline",None) is not None and (not now or not now["active"]):
                    raise AutomationPreservationStop("Cannot safely recover through activation; inspect demo manually.")
                if previous and now and now["version"] == TARGET:
                    restored = c.install(previous, old, now)
                    if current["active"]:
                        c.activate(restored)
                        c.verify(old_assets, previous)
                    elif restored["active"]:
                        c.request(action_link(restored["links"], "deactivate"))
                        require(not c.plugin_state()["active"], "Prior inactive state not confirmed.")
                    print("Previous known development build restored and prior activation state checked.", flush=True)
                elif now and now["active"] and (current is None or not current["active"]):
                    c.request(action_link(now["links"], "deactivate"))
                    require(not c.plugin_state()["active"], "Recovery deactivation not confirmed.")
                    print("Newly activated WP Internals deactivated; no plugin files deleted.", flush=True)
                elif current and now and now["version"] == current["version"] and now["active"] == current["active"]:
                    if current["active"] and previous:
                        c.verify(old_assets, previous)
                    print("Original version and activation state confirmed unchanged.", flush=True)
                else:
                    print("No safe automatic recovery action identified. Inspect demo manually.", flush=True)
            except Exception:
                print("Automatic recovery not confirmed. Inspect demo manually.", flush=True)
        raise
    print("DEPLOYMENT VERIFIED: btcy.eu WP Internals " + TARGET, flush=True)
    if TARGET in ("0.0.26","0.0.27"):
        c.verify_providers()

if __name__ == "__main__":
    try:
        main()
    except Stop as error:
        # Only fixed messages or numeric HTTP status; never print cookies, HTML,
        # credential-bearing request objects, nonces, tracebacks or server paths.
        print("STOP: " + str(error), file=sys.stderr)
        sys.exit(1)
    except Exception:
        print("STOP: unexpected deployment error; no sensitive details logged. Check site state.", file=sys.stderr)
        sys.exit(1)

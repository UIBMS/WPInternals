/* Manual, visible-page-only continuation of explicit component advisory selection. */
function wpiInitComponentAdvisory() {
    'use strict';
    var form = document.querySelector('[data-wpi-advisory-batch]');
    if (!form || !window.fetch || !window.FormData) return;
    var status = form.querySelector('[data-wpi-progress]');
    var buttons = Array.from(form.querySelectorAll('button[type="submit"]'));
    var batch = Array.from(form.querySelectorAll('[data-wpi-batch]'));
    var running = false, hidden = false, disposed = false;
    function onVisibility() { if (document.hidden && running) hidden = true; }
    document.addEventListener('visibilitychange',onVisibility);
    function setBusy(value) {
        running = value;
        buttons.forEach(function (b) { b.disabled = value; });
        form.setAttribute('aria-busy', value ? 'true' : 'false');
    }
    form.addEventListener('submit', async function (event) {
        if (running) { event.preventDefault(); return; }
        var submitter = event.submitter;
        if (!submitter || submitter.name !== 'wpi_batch') return; // native single form
        event.preventDefault();
        if (!form.reportValidity() || document.hidden) return;
        // WordPress posts a hidden field named action, which shadows form.action.
        var action = form.getAttribute('action');
        if (!action) return;
        var endpoint = new URL(action, window.location.href);
        if (endpoint.origin !== window.location.origin) return;
        var choices = Array.from(form.querySelectorAll('input[name="wpi_targets[]"]:not(:disabled)'));
        var selected = choices.filter(function (c) { return submitter.value === 'all' || c.checked; });
        if (!selected.length || selected.length > 150) { status.textContent = 'Select one or more eligible components.'; return; }
        var tokens = selected.map(function (c) { return c.value; });
        var data = new FormData(form);
        data.delete('wpi_targets[]'); data.delete('wpi_one'); data.set('wpi_async', '1');
        var done = 0, message = '';
        hidden = false; setBusy(true);
        try {
            for (var i = 0; i < tokens.length; i++) {
                if (disposed || hidden || document.hidden || !form.isConnected || window.wpiNavigation?.leaving()) { message = 'Page hidden or changing; no further checks requested.'; break; }
                data.set('wpi_targets[]', tokens[i]);
                status.textContent = 'Checking ' + (i + 1) + ' of ' + tokens.length + '…';
                var response = await fetch(endpoint.href, {method:'POST', body:data, credentials:'same-origin', redirect:'error', cache:'no-store'});
                if (!response.ok) throw new Error('HTTP');
                var result = await response.json();
                if(disposed||!form.isConnected)break;
                if (!result || ['saved','cached'].indexOf(result.state) === -1) {
                    message = result && typeof result.message === 'string' ? result.message : 'Check not confirmed.';
                    break;
                }
                done++;
                if (i + 1 < tokens.length) await new Promise(function (resolve) { window.setTimeout(resolve, 750); });
            }
        } catch (error) { message = 'Request interrupted or not confirmed; no further checks requested.'; }
        finally {
            setBusy(false);
            if(disposed||!form.isConnected)return;
            status.textContent = done + ' of ' + tokens.length + ' checked or reused. ' + (message || 'Complete.') + ' Reload to review retained results.';
            var reload = document.createElement('a'); reload.href = window.location.href; reload.textContent = ' Reload results'; status.appendChild(reload);
        }
    });
    return ()=>{disposed=true;hidden=true;document.removeEventListener('visibilitychange',onVisibility);};
}
if(window.wpiNavigation)window.wpiNavigation.register('advisory',wpiInitComponentAdvisory);
else wpiInitComponentAdvisory();

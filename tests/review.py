from pathlib import Path
import subprocess, json, os
from playwright.sync_api import sync_playwright
root=Path(__file__).resolve().parents[1]
output=Path(os.environ.get('WPI_REVIEW_OUTPUT','/mnt/data'))
output.mkdir(parents=True,exist_ok=True)
assets=['uibms.scoped.min.css','uibms-custom.css','admin.css']
def render(view,mode):
    html=subprocess.check_output(['php',str(root/'tests/render-dashboard.php'),view,mode],text=True)
    for asset in assets:
        path='wp-internals/assets/css/'+asset
        html=html.replace('<link rel="stylesheet" href="'+path+'">','<style>'+(root/path).read_text()+'</style>')
    return html
with sync_playwright() as p:
    executable=os.environ.get('WPI_CHROMIUM')
    browser=p.chromium.launch(executable_path=executable,headless=True,args=['--no-sandbox','--disable-gpu'])
    passed=0
    for view in ['overview','core','database','runtime','health','site_info','findings']:
        for mode in ['empty','sample','restricted']:
            html=render(view,mode)
            for width in [320,768,1440]:
                page=browser.new_page(viewport={'width':width,'height':1000},color_scheme='dark',reduced_motion='reduce')
                page.set_content(html)
                if view=='core':
                    page.add_script_tag(path=str(root/'wp-internals/assets/js/core-scan.js'))
                r=page.evaluate('''() => {let root=document.querySelector('#wpi-dashboard'),c=getComputedStyle(root), panel=root.querySelector('.panel');return {width:innerWidth,scroll:document.documentElement.scrollWidth,rootScroll:root.scrollWidth,rootWidth:root.clientWidth,radius:getComputedStyle(panel).borderTopLeftRadius,scheme:c.colorScheme,globalRadius:getComputedStyle(document.documentElement).getPropertyValue('--radius'),shadow:getComputedStyle(panel).boxShadow,rootbg:c.backgroundColor,bodyBg:getComputedStyle(document.querySelector('#outside')).backgroundColor,motion:c.getPropertyValue('--signature-time').trim(),active:root.querySelectorAll('nav [aria-current="page"]').length,links:root.querySelectorAll('nav a').length,buttons:[...root.querySelectorAll('button[type="submit"]:not(#wpi-db-maintenance button)')].map(e=>[e.value,e.getBoundingClientRect().height]),validForms:[...root.querySelectorAll('form')].every(f=>f.method==='post'&&((f.getAttribute('action').endsWith('/wp-admin/admin-post.php')&&f.querySelector('[name="wpi_nonce"]')&&(f.querySelector('[name="action"]').value==='wpi_run_diagnostics'||(f.closest('#wpi-db-maintenance')&&f.querySelector('[name="action"]').value==='wpi_database_maintenance'&&f.querySelector('[name="wpi_db_intent"]'))))||(f.getAttribute('action').includes('wpi_view=site_info')&&f.querySelector('[name="wpi_info_nonce"]')&&f.querySelector('[name="wpi_info_action"]')))),results:root.querySelectorAll('.wpi-result').length}}''')
                assert r['scroll']<=width+1 and r['rootScroll']<=r['rootWidth']+1,(view,mode,r)
                assert r['radius']=='0px' and 'dark' not in r['scheme'] and r['globalRadius']=='' and r['shadow']!='none' and r['motion']=='0ms',r
                assert r['active']==1 and r['links']==11 and r['validForms'] and r['bodyBg']=='rgb(29, 35, 39)',r
                menu=page.locator('.wpi-header-menu')
                menu.locator(':scope > summary').click()
                page.locator('.wpi-header nav').get_by_role('link', name='Settings', exact=True).wait_for(state='visible')
                assert page.locator('.wpi-header nav').get_by_role('link', name='Automation', exact=True).count()==0
                assert page.locator('.wpi-header nav').get_by_role('link', name='Settings', exact=True).count()==1
                page.locator('[data-wpi-nav-group="core"] summary').click()
                assert page.locator('.wpi-header nav').get_by_role('link', name='Plugins & Themes', exact=True).count()==1
                menu.locator(':scope > summary').click()
                expected={'overview':['core_audit_quick'],'core':['','core_audit_provider_probe','core_audit_provider_probe','core','integrity'],'database':['database'],'runtime':['php'],'health':['health_local','health_rest','health_loopback','health_dotorg'],'site_info':[''],'findings':[]}[view]
                assert [a[0] for a in r['buttons']]==expected and all(a[1]>=44 for a in r['buttons'] if a[0] not in ('core','integrity','core_audit_provider_probe')),r
                counts={'overview':0,'core':13,'database':2,'runtime':7,'health':2,'site_info':0,'findings':13}
                assert r['results']==(13 if view=='core' else counts[view] if mode=='sample' else 0),r
                if view=='core':
                    assert page.locator('#wpi-core-choice option').count()==13
                    assert not page.locator('#wpi-core-choice').is_visible()
                    page.locator('#wpi-core-mode').select_option('core_audit_custom')
                    assert page.locator('#wpi-core-choice').is_visible()
                    page.locator('#wpi-core-mode').select_option('core_audit_quick')
                    assert not page.locator('#wpi-core-choice').is_visible()
                    assert page.locator('.wpi-diagnostic-area').all_text_contents()==['Installation','Security','Operations','Access']
                    assert page.locator('.wpi-diagnostic-index.panel').count()==1
                    query=page.locator('#wpi-diagnostic-filter')
                    query.fill('installation structure')
                    assert page.locator('.wpi-diagnostic-item:visible').count()==1
                    assert page.locator('.wpi-diagnostic-pane:visible h3').first.inner_text()=='Installation structure'
                    query.fill('nonexistent fixture')
                    assert page.locator('#wpi-diagnostic-no-match').is_visible()
                    query.fill('')
                    assert page.locator('.wpi-diagnostic-item:visible').count()==13
                    page.locator('label[for="wpi-diagnostic-select-0"]').click()
                    if mode=='sample':
                        pane=page.locator('#wpi-diagnostic-pane-2')
                        assert pane.locator('.wpi-evidence-card h4').all_inner_texts()==['Directories','Core and configuration files','Optional files']
                        assert pane.locator('.wpi-evidence-row').count()==14
                        assert page.locator('.wpi-diagnostic-stats dd').first.inner_text()=='5 / 13'
                        assert pane.locator('[data-evidence-key="directory_admin"] dt').inner_text()=='wp-admin'
                        assert pane.locator('[data-evidence-key="directory_admin"] dd.wpi-diagnostic-value').inner_text()=='Present'
                        assert pane.locator('[data-evidence-key="maintenance_present"] dd.wpi-diagnostic-value').get_attribute('data-tone')=='neutral'
                        assert pane.locator('[data-evidence-key="maintenance_present"] dd.wpi-diagnostic-value').inner_text()=='Not present'
                        assert pane.locator('[data-evidence-key="config_file_present"] .wpi-evidence-note').count()==1
                        assert pane.locator('[data-evidence-key="directory_admin"] .wpi-evidence-note').count()==0
                    if mode=='sample':
                        provider=page.locator('#wpi-provider-wpvulnerability')
                        provider_pane=provider.locator('xpath=ancestor::article')
                        page.locator('label[for="'+provider_pane.get_attribute('id').replace('pane','select')+'"]').click()
                        provider_pane.locator('.wpi-core-provider-details summary').click()
                        assert provider.is_visible() and provider.get_attribute('data-state')=='no_advisory_list'
                        assert provider.get_by_text('No advisory list returned',exact=False).is_visible()
                        assert provider.get_by_text('Coverage remains unverified.',exact=False).is_visible()
                        assert provider_pane.locator('#wpi-advisory-reference-links a[href="https://www.wordfence.com/threat-intel/vulnerabilities/wordpress-core"]').is_visible()
                        assert provider_pane.locator('#wpi-advisory-reference-links a[href*="patchstack.com/database/wordpress/"]').is_visible()
                        assert page.evaluate('document.documentElement.scrollWidth <= innerWidth+1')
                        provider_pane.locator('.wpi-core-provider-details summary').click()
                        page.locator('label[for="wpi-diagnostic-select-0"]').click()
                    assert page.locator('.wpi-core-legacy').count()==1
                    assert page.locator('.wpi-core-legacy').evaluate('(el)=>!el.open')
                    page.locator('.wpi-core-legacy > summary').click()
                    assert page.locator('.wpi-core-legacy button:visible').count()==2
                    assert all(b.bounding_box()['height']>=44 for b in page.locator('.wpi-core-legacy button:visible').all())
                    page.locator('.wpi-core-legacy > summary').click()
                    if mode=='sample':
                        assert page.get_by_text('Modified',exact=False).count()>0 or page.get_by_text('Files with different checksums',exact=True).count()>0
                assert page.get_by_text('Not available in this build',exact=True).count()==0
                assert 'Recorded evidence; see the finding explanation for context.' not in html
                if view in ('core','database','health'):
                    assert page.locator('.wpi-diagnostic-stats').count()==1
                    if mode=='sample' or view=='core':
                        radios=page.locator('.wpi-diagnostic-choice')
                        panes=page.locator('.wpi-diagnostic-pane')
                        assert radios.count()==counts[view]==panes.count()
                        assert page.locator('.wpi-diagnostic-pane:visible').count()==1
                        radios.first.focus()
                        for i in range(radios.count()):
                            if i: page.keyboard.press('ArrowDown')
                            assert radios.nth(i).evaluate('(el)=>el.checked'), (view,width,i)
                            pane=panes.nth(i)
                            assert pane.is_visible() and page.locator('.wpi-diagnostic-pane:visible').count()==1
                            assert pane.locator('.wpi-diagnostic-selected').count()==1
                            assert pane.locator('.wpi-diagnostic-context').count()==1
                            assert pane.locator('.wpi-diagnostic-technical').count()==1
                            assert pane.locator('.wpi-evidence-note').evaluate_all('(notes)=>notes.every(n=>n.textContent.trim().length>0)')
                            assert pane.locator('.wpi-evidence-row').evaluate_all('(rows)=>new Set(rows.map(r=>r.dataset.evidenceKey)).size===rows.length')
                            assert pane.locator('.wpi-diagnostic-table').count()==0
                            label=page.locator('label[for="'+radios.nth(i).get_attribute('id')+'"]')
                            assert label.bounding_box()['height']>=44
                            assert pane.locator('.wpi-developer').count()==1 and not pane.locator('.wpi-developer').evaluate('(el)=>el.open')
                            trigger=pane.locator('.wpi-developer summary')
                            trigger.focus();page.keyboard.press('Space')
                            assert pane.locator('.wpi-developer').evaluate('(el)=>el.open')
                            assert pane.locator('.wpi-developer dd').count()==6
                            assert page.evaluate('document.documentElement.scrollWidth <= innerWidth+1')
                            page.keyboard.press('Space')
                            radios.nth(i).focus()
                        page.locator('label[for="wpi-diagnostic-select-0"]').click()
                        assert panes.first.is_visible()
                        if view=='core':
                            unavailable=page.locator('.wpi-diagnostic-pane .wpi-diagnostic-unavailable')
                            if unavailable.count():
                                parent=unavailable.first.locator('xpath=ancestor::article')
                                page.locator('label[for="'+parent.get_attribute('id').replace('pane','select')+'"]').click()
                                assert not unavailable.first.evaluate('(el)=>el.open')
                                unavailable.first.locator('summary').click()
                                value=unavailable.first.locator('.wpi-diagnostic-value').filter(has_text='Not tested by this check')
                                assert value.is_visible() and value.inner_text()=='Not tested by this check'
                                unavailable.first.locator('summary').click()
                        if width in (320,1440):
                            page.screenshot(path=str(output/f'wpi-diagnostic-workspace-{view}-{width}.png'),full_page=True)
                    else:
                        assert page.locator('.wpi-empty').count()==1
                        assert page.locator('.wpi-diagnostic-choice').count()==0
                if view=='runtime':
                    assert page.locator('#wpi-php-performance').count()==1
                    assert page.locator('[data-native-meter]').count()==3
                    assert page.locator('[data-select-metric]').count()==7
                    assert page.locator('#wpi-php-chart').count()==1
                    assert page.locator('[data-php-check]').count()==7
                    assert page.locator('.wpi-php .diagnostics > details').count()==6
                    assert page.locator('.wpi-php .diagnostics > details[open]').count()==1
                    assert page.locator('#wpi-php-performance').get_attribute('data-interval')=='30'
                    assert page.locator('#wpi-php-performance').get_attribute('data-live-default')=='0'
                    assert page.locator('#wpi-php-start').count()==0
                    for group in page.locator('.wpi-php .diagnostics > details').all():
                        trigger=group.locator(':scope > summary')
                        assert trigger.bounding_box()['height']>=44
                        if not group.evaluate('(el)=>el.open'):
                            trigger.focus();page.keyboard.press('Space')
                            assert group.evaluate('(el)=>el.open')
                        for record in group.locator('.php-record').all():
                            assert record.locator('[data-evidence-key]').evaluate_all('(rows)=>new Set(rows.map(r=>r.dataset.evidenceKey)).size===rows.length')
                            developer=record.locator('.wpi-developer')
                            assert developer.count()==1 and not developer.evaluate('(el)=>el.open')
                            developer.locator('summary').focus();page.keyboard.press('Space')
                            assert developer.evaluate('(el)=>el.open') and developer.locator('dd').count()==6
                            assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
                            page.keyboard.press('Space')
                        assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
                    if width in (320,1440):
                        page.screenshot(path=str(output/f'wpi-php-option-c-records-{width}-{mode}.png'),full_page=True)
                if mode=='sample' and view=='findings':
                    summary=page.locator('.wpi-result summary').first
                    summary.focus();page.keyboard.press('Space');assert summary.evaluate('(el)=>el.parentElement.open')
                    assert page.locator('.wpi-measurements').first.evaluate('(el)=>el.open')
                    assert page.locator('.wpi-developer').first.evaluate('(el)=>!el.open')
                    assert page.locator('.wpi-evidence-list').first.is_visible()
                    if view=='core' and width==1440: page.screenshot(path=str(output/'wpi-info-workspace-readable-evidence.png'),full_page=True)
                    page.keyboard.press('Space')
                    summary.evaluate('(el)=>el.blur()')
                if view=='site_info' and mode=='sample':
                    assert 'PRIVATE_USERNAME' not in html
                    assert page.locator('.wpi-info-category').count()==9
                    assert page.locator('.wpi-info-pane:visible').count()==1
                    assert page.locator('.wpi-info-rows > div').count()==page.locator('.wpi-info-explanation').count()
                    assert page.locator('.wpi-info-explanation').evaluate_all('(items)=>items.every(el=>el.textContent.trim().length>0)')
                    assert page.locator('#wpi-info-pane-wordpress').is_visible()
                    cards=page.locator('.wpi-info-card')
                    assert cards.count()==page.locator('.wpi-info-subsection').count()
                    assert cards.evaluate_all('(items)=>items.every(el=>!el.open&&el.querySelectorAll(".wpi-info-card-fact").length>=1&&el.querySelectorAll(".wpi-info-card-fact").length<=2&&el.querySelectorAll("summary a,summary button,summary input").length===0)')
                    assert page.locator('#wpi-info-pane-wordpress [data-info-section="wp-core"] summary').get_by_text('7.1.5',exact=True).is_visible()
                    assert not page.locator('[data-info-section="wp-installation"] .wpi-info-rows').is_visible()
                    radios=page.locator('.wpi-info-choice')
                    radios.first.focus()
                    for i in range(9):
                        if i:
                            page.keyboard.press('ArrowDown')
                        assert radios.nth(i).evaluate('(el)=>el.checked'), (width,i)
                        pane=page.locator('.wpi-info-pane').nth(i)
                        assert page.locator('.wpi-info-pane:visible').count()==1 and pane.is_visible()
                        heading=pane.locator('header.wpi-info-pane-heading.panel')
                        assert heading.count()==1 and heading.is_visible()
                        assert heading.locator('h3').is_visible() and heading.locator('.wpi-info-heading-copy p').is_visible()
                        assert heading.locator('.wpi-info-heading-fact dt').inner_text().strip()
                        assert heading.locator('.wpi-info-heading-fact dd').inner_text().strip()
                        assert heading.evaluate("(el)=>getComputedStyle(el).backgroundColor===getComputedStyle(document.querySelector('#wpi-dashboard .wpi-info-header')).backgroundColor")
                        assert heading.evaluate("(el)=>getComputedStyle(el).borderTopLeftRadius==='0px'&&getComputedStyle(el).boxShadow!=='none'&&getComputedStyle(el).borderBottomStyle==='solid'")
                        assert heading.locator('summary,button,a,input').count()==0
                        assert heading.evaluate("(el)=>{const a=el.getBoundingClientRect(),b=el.querySelector('.wpi-info-heading-copy').getBoundingClientRect(),c=el.querySelector('.wpi-info-heading-fact').getBoundingClientRect();return b.left>=a.left-1&&c.right<=a.right+1&&(b.right<=c.left+1||b.bottom<=c.top+1)}"),(width,i)
                        if width==1440:
                            assert heading.evaluate("(el)=>el.querySelector('.wpi-info-heading-fact').getBoundingClientRect().left>el.querySelector('.wpi-info-heading-copy').getBoundingClientRect().left")

                        # Every rendered section independently opens and closes, without a new collection.
                        for j in range(pane.locator('.wpi-info-card').count()):
                            card=pane.locator('.wpi-info-card').nth(j)
                            trigger=card.locator('summary')
                            assert trigger.bounding_box()['height']>=44
                            assert not card.evaluate('(el)=>el.open')
                            assert not card.locator('.wpi-info-rows').is_visible()
                            trigger.focus()
                            page.keyboard.press('Space')
                            assert card.evaluate('(el)=>el.open')
                            assert card.locator('.wpi-info-rows').is_visible()
                            assert pane.locator('.wpi-info-card[open]').count()==1
                            assert page.evaluate('document.documentElement.scrollWidth <= innerWidth+1')
                            page.keyboard.press('Space')
                            assert not card.evaluate('(el)=>el.open')
                        radios.nth(i).focus()
                        assert page.evaluate('document.documentElement.scrollWidth <= innerWidth+1')
                    page.locator('label[for="wpi-info-select-wordpress"]').click()
                    install=page.locator('[data-info-section="wp-installation"]')
                    install.locator('summary').click()
                    assert install.get_by_text('WordPress installation path',exact=True).is_visible()
                    install.locator('summary').click()
                    links=page.locator('#wpi-info-pane-wordpress .wpi-info-rows a')
                    assert links.count()>=5
                    addresses=page.locator('[data-info-section="wp-site-links"]')
                    addresses.locator('summary').click()
                    assert addresses.locator('a[href="https://example.invalid/"]').is_visible()
                    addresses.locator('summary').click()
                    page.locator('label[for="wpi-info-select-php"]').click()
                    php=page.locator('#wpi-info-pane-php')
                    header=php.locator('.wpi-info-pane-heading')
                    assert header.locator('.wpi-info-heading-fact dt').inner_text()=='PHP version'
                    assert header.locator('.wpi-info-heading-fact dd').inner_text()==php.locator('[data-info-section="wp-php-runtime"] .wpi-info-card-fact strong').first.inner_text()

                    assert php.get_by_text('Loaded PHP extensions',exact=True).is_visible()
                    assert php.get_by_text('OPcache and JIT',exact=True).is_visible()
                    runtime=php.locator('[data-info-section="wp-php-runtime"]')
                    runtime.locator('summary').click()
                    assert runtime.locator('.wpi-info-rows').get_by_text('PHP handler',exact=True).is_visible()
                    assert runtime.locator('a.wpi-info-reference[href="https://www.php.net/manual/en/reserved.constants.php"]').first.is_visible()
                    runtime.locator('summary').click()
                    assert php.locator('.wpi-info-rows > div').count()>=35
                    assert php.locator('.wpi-info-reference').count()>30
                    if width==1440 or width==320:
                        php.scroll_into_view_if_needed()
                        page.screenshot(path=str(output/f'wpi-cards-php-{width}.png'),full_page=True)
                        runtime.locator('summary').click()
                        page.screenshot(path=str(output/f'wpi-cards-php-open-{width}.png'),full_page=True)
                        runtime.locator('summary').click()
                    page.locator('label[for="wpi-info-select-database"]').click()
                    db=page.locator('[data-info-section="wp-db-global"]')
                    assert db.get_by_text('Global database server settings',exact=True).is_visible()
                    db.locator('summary').click()
                    assert db.locator('.wpi-info-rows').get_by_text('InnoDB buffer pool',exact=True).is_visible()
                    if width==1440:
                        page.screenshot(path=str(output/'wpi-cards-database.png'),full_page=True)
                    db.locator('summary').click()
                    page.locator('label[for="wpi-info-select-plugins"]').click()
                    plugins=page.locator('[data-info-section="wp-plugins-active"]')
                    plugins.locator('summary').click()
                    assert plugins.get_by_text('Adds example content management tools.',exact=True).is_visible()
                    assert plugins.get_by_role('link',name='Website: Example plugin').get_attribute('href')=='https://example.com/product/'
                    plugins.locator('summary').click()
                    page.locator('label[for="wpi-info-select-themes"]').click()
                    theme=page.locator('[data-info-section="wp-active-theme"]')
                    theme.locator('summary').click()
                    assert theme.get_by_text('A clean theme for publishing content.',exact=True).is_visible()
                    website=theme.get_by_role('link',name='Website: Name',exact=True)
                    assert website.is_visible() and website.get_attribute('href')=='https://example.com/theme/'
                    theme.locator('summary').click()
                    assert 'Developer description:' not in html and 'Developer website' not in html
                    page.locator('label[for="wpi-info-select-wordpress"]').click()
                    if width==1440: page.screenshot(path=str(output/'wpi-workspace-wordpress-desktop.png'),full_page=True)
                    if width==320: page.screenshot(path=str(output/'wpi-workspace-wordpress-mobile.png'),full_page=True)
                if mode=='restricted':
                    assert page.locator('.wpi-notice[role="status"]').count()==1
                    assert 'Diagnostic storage is unavailable or restricted' in page.locator('.wpi-notice[role="status"]').inner_text()
                    assert page.get_by_role('status').count()==(2 if view in ('runtime','database') else 1)
                if view=='database':
                    assert page.locator('#wpi-db-monitor [data-db-state][role="status"]').count()==1
                    assert page.locator('#wpi-db-monitor [data-db-state]').inner_text()=='Monitoring is off.'
                    assert page.locator('#wpi-db-monitor [data-db-start]').is_hidden()
                    assert page.locator('#wpi-db-monitor [data-db-stop]').is_disabled()
                    assert page.locator('#wpi-db-maintenance').count()==1
                    assert page.locator('#wpi-db-maintenance form').count()==12
                    assert page.locator('#wpi-db-cleanup-manager [data-db-cleanup-button]').count()==11
                    assert page.locator('#wpi-db-cleanup-manager input[type=radio]').count()==0
                    assert page.locator('#wpi-db-maintenance [data-db-maint-execute]').count()==0
                if view=='runtime':
                    assert page.locator('#wpi-php-state[role="status"]').count()==1
                    assert 'Awaiting observations' in page.locator('#wpi-php-state').inner_text()
                if (view,mode,width) in [('overview','empty',1440),('overview','empty',320),('overview','sample',1440),('database','sample',1440),('core','sample',1440),('runtime','empty',1440),('runtime','sample',1440),('findings','sample',1440),('health','sample',1440),('health','empty',320),('site_info','sample',1440),('site_info','empty',320)]:
                    page.screenshot(path=str(output/f'wpi-info-workspace-{view}-{mode}-{width}.png'),full_page=True)
                passed+=1;page.close()
    browser.close()
    print(f'PASS: {passed} local rendered cases; module routes, empty/sample/restricted states, no horizontal overflow, forms, geometry, keyboard disclosures and scope.')

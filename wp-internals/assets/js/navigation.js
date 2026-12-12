/* UI-023: native PHP fragments, same-origin authenticated navigation.
 * Never replay a mutation, never intercept a foreign WordPress screen. */
(function(){
    'use strict';
    const root=document.getElementById('wpi-dashboard');
    const script=document.currentScript;
    if(!root||!root.dataset.wpiNavNonce||!script||!window.fetch||!window.AbortController||!window.DOMParser||!window.history||!history.pushState)return;
    const home=root.querySelector('.wpi-nav a');
    if(!home)return;
    const base=new URL(home.href,location.href),assets=new URL('.',script.src);
    if(base.origin!==location.origin||assets.origin!==location.origin)return;
    const views=new Set(['overview','core','database','runtime','components','health','site_info','infrastructure','findings','settings','automation']);
    const files={core:'core-scan.js',infrastructure:'infrastructure.js',advisory:'component-advisory.js',php:'php-performance.js',database:'database-performance.js'};
    const actions=new Set(['wpi_run_diagnostics','wpi_component_work','wpi_automation','wpi_database_maintenance']);
    const registry=new Map(),loads=new Map();
    const status=document.createElement('div');status.className='wpi-navigation-status';status.setAttribute('role','status');status.setAttribute('aria-live','polite');status.hidden=true;
    const header=root.querySelector(':scope > .wpi-header'),footer=root.querySelector(':scope > .wpi-footer');
    if(!header||!footer)return;
    header.after(status);
    let readController=null,sequence=0,write=false,moving=false,queuedPop=null,dispose=null,mountGeneration=0;
    let committed=new URL(location.href);
    const maxBody=16*1024*1024;
    function route(value){
        let u;try{u=new URL(value,location.href);}catch(_){return null;}
        if(u.origin!==base.origin||u.pathname!==base.pathname||u.username||u.password||u.hash||u.searchParams.getAll('page').length!==1||u.searchParams.get('page')!=='wp-internals')return null;
        for(const key of u.searchParams.keys())if(key!=='page'&&!/^wpi_[a-z0-9_]{1,60}(?:\[\])?$/.test(key))return null;
        if(u.searchParams.getAll('wpi_view').length>1||!views.has(u.searchParams.get('wpi_view')||'overview'))return null;
        return u;
    }
    function postEndpoint(value){
        let u;try{u=new URL(value,location.href);}catch(_){return null;}
        return u.origin===base.origin&&u.pathname===base.pathname.replace(/admin\.php$/,'admin-post.php')&&!u.search&&!u.hash?u:null;
    }
    function message(text,link){
        status.replaceChildren(document.createTextNode(text||''));status.hidden=!text;
        if(link){const a=document.createElement('a');a.href=link.href;a.dataset.wpiNative='1';a.textContent=' Open page normally';status.append(a);}
    }
    function busy(value){root.setAttribute('aria-busy',value?'true':'false');}
    async function envelope(response){
        if(!response.ok||!/^application\/json\b/i.test(response.headers.get('content-type')||''))throw Error('response');
        if(Number(response.headers.get('content-length')||0)>maxBody)throw Error('size');
        let raw='';
        if(response.body&&response.body.getReader){
            const reader=response.body.getReader(),decoder=new TextDecoder();let length=0;
            try{for(;;){const part=await reader.read();if(part.done)break;length+=part.value.length;if(length>maxBody){await reader.cancel();throw Error('size');}raw+=decoder.decode(part.value,{stream:true});}raw+=decoder.decode();}
            finally{reader.releaseLock();}
        }else{raw=await response.text();if(raw.length>maxBody)throw Error('size');}
        const body=JSON.parse(raw);
        if(!body||body.success!==true||!body.data||body.data.version!==root.dataset.wpiVersion)throw Error('version or envelope');
        return body.data;
    }
    function options(method,body,signal){
        return {method,body,signal,credentials:'same-origin',cache:'no-store',redirect:'error',headers:{'X-WPI-Navigation':'1','X-WPI-Nav-Nonce':root.dataset.wpiNavNonce,'Accept':'application/json'}};
    }
    function parse(html,url){
        if(typeof html!=='string'||html.length>8388608)throw Error('markup');
        const doc=new DOMParser().parseFromString(html,'text/html');
        const next=doc.querySelector('#wpi-dashboard');
        if(doc.querySelectorAll('#wpi-dashboard').length!==1||!next||next.dataset.wpiVersion!==root.dataset.wpiVersion||!views.has(next.dataset.wpiView)||!next.dataset.wpiNavNonce||!next.querySelector(':scope > .wpi-header')||!next.querySelector(':scope > .wpi-footer')||next.querySelector('script,iframe,object,embed,base,meta[http-equiv]'))throw Error('fragment');
        const expected=url.searchParams.get('wpi_view')||'overview';
        if(next.dataset.wpiView!==(expected==='automation'?'settings':expected))throw Error('wrong view');
        return doc;
    }
    async function read(url,signal){
        const u=route(url);if(!u)throw Error('route');
        const response=await fetch(u.href,options('GET',undefined,signal));
        return parse((await envelope(response)).html,u);
    }
    function moduleKey(){
        // The start selector is deliberately absent while a resumable scan exists.
        if(root.dataset.wpiView==='core'&&root.querySelector('#wpi-core-mode, #wpi-core-session[data-active="1"]'))return 'core';
        if(root.dataset.wpiView==='database'&&root.querySelector('#wpi-db-monitor[data-database-nonce]:not([data-database-nonce=""])'))return 'database';
        if(root.dataset.wpiView==='runtime'&&root.querySelector('#wpi-php-performance[data-php-nonce]:not([data-php-nonce=""])'))return 'php';
        if(root.dataset.wpiView==='infrastructure'&&root.querySelector('#wpi-infra-refresh'))return 'infrastructure';
        if(root.dataset.wpiView==='components'&&root.querySelector('[data-wpi-advisory-batch]'))return 'advisory';
        return null;
    }
    function unmount(){
        mountGeneration++;
        if(typeof dispose==='function'){try{dispose();}catch(_){}}
        dispose=null;
    }
    function load(key){
        if(registry.has(key))return Promise.resolve();
        if(loads.has(key))return loads.get(key);
        const task=new Promise((resolve,reject)=>{
            const el=document.createElement('script'),url=new URL(files[key],assets);
            url.search= new URL(script.src).search;
            el.src=url.href;
            el.onload=()=>registry.has(key)?resolve():reject(Error('module'));
            el.onerror=()=>{el.remove();reject(Error('module'));};
            document.head.append(el);
        });
        loads.set(key,task);task.catch(()=>loads.delete(key));return task;
    }
    function mount(){
        const key=moduleKey(),generation=mountGeneration;
        if(!key)return;
        // Already enqueued module factories initialize immediately, preserving
        // event registration order and avoiding duplicate listeners.
        if(registry.has(key)){dispose=registry.get(key)();return;}
        load(key).then(()=>{if(generation===mountGeneration&&moduleKey()===key)dispose=registry.get(key)();})
            .catch(()=>{if(generation===mountGeneration)message('Interactive controls could not load.',committed);});
    }
    // Carry only the last already-observed scoped readings across the admin
    // document's AJAX navigation. No storage, background collection or history.
    let infrastructureSnapshot=null,runtimeSnapshot=null;
    const validTime=v=>typeof v==='string'&&/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2} UTC$/.test(v);
    function rememberInfrastructure(){
        if(root.dataset.wpiView!=='infrastructure')return;
        if(!root.querySelector('#wpi-infra-refresh')){infrastructureSnapshot=null;return;}
        const next={};
        for(const key of ['cpu','memory','swap','filesystem-capacity']){
            const node=root.querySelector('[data-infra-gauge="'+key+'"][data-wpi-overview-time]');
            if(!node||!validTime(node.dataset.wpiOverviewTime))continue;
            const raw=node.dataset.wpiOverviewPercent,percent=raw!==''?Number(raw):null;
            next[key]={percent:percent!==null&&Number.isFinite(percent)&&percent>=0?percent:null,
                label:node.dataset.wpiOverviewLabel||'',scope:node.dataset.wpiOverviewScope||'',time:node.dataset.wpiOverviewTime};
        }
        if(Object.keys(next).length)infrastructureSnapshot=next;
    }
    function rememberRuntime(value){
        if(root.dataset.wpiView!=='runtime'||!root.querySelector('#wpi-php-performance[data-php-nonce]')||
            !value||!Number.isFinite(value.time)||value.time<=0||value.time>253402300799)return;
        runtimeSnapshot={time:value.time,hits:Number.isFinite(value.op_hits)&&value.op_hits>=0&&value.op_hits<=100?value.op_hits:null};
    }
    function paintOverview(){
        if(root.dataset.wpiView!=='overview')return;
        const infra=root.querySelector('[data-overview-card="infrastructure"]');
        if(!infra?.hasAttribute('data-overview-native'))infrastructureSnapshot=null;
        if(infra&&infrastructureSnapshot){
            for(const bar of infra.querySelectorAll('[data-overview-resource]')){
                const value=infrastructureSnapshot[bar.dataset.overviewResource];
                if(!value)continue;
                bar.querySelector('[data-overview-value]').textContent=value.label;
                bar.querySelector('[data-overview-scope]').textContent=value.scope+' · '+value.time;
                bar.querySelector('.wpi-overview-track i').style.inlineSize=(value.percent===null?0:Math.min(100,value.percent))+'%';
                bar.dataset.tone=value.percent===null?'neutral':value.percent>=80?'attention':'information';
            }
        }
        const php=root.querySelector('[data-overview-card="runtime"]');
        if(!php?.hasAttribute('data-overview-native'))runtimeSnapshot=null;
        if(php&&runtimeSnapshot){
            if(runtimeSnapshot.hits!==null)php.querySelector('[data-overview-opcache]').textContent=new Intl.NumberFormat(undefined,{maximumFractionDigits:1}).format(runtimeSnapshot.hits)+'%';
            else php.querySelector('[data-overview-opcache]').textContent=php.dataset.overviewUnavailable||'Not available';
            php.querySelector('[data-overview-opcache-scope]').textContent=(php.dataset.overviewCacheScope||'Shared cache instance')+' · '+new Date(runtimeSnapshot.time*1000).toISOString().slice(0,19).replace('T',' ')+' UTC';
        }
    }
    function commit(doc,url,mode){
        const next=doc.querySelector('#wpi-dashboard'),newView=next.dataset.wpiView;
        const oldView=root.dataset.wpiView,scroll=window.scrollY,active=document.activeElement;
        const href=active&&active.closest&&active.closest('a[href]')?.getAttribute('href');
        const label=active?.getAttribute?.('aria-label'),activeId=active?.id;
        const sameSection=oldView===newView&&['wpi_category','wpi_settings_category','wpi_tab'].every(k=>url.searchParams.get(k)===committed.searchParams.get(k));
        const openDetails=new Set(sameSection?[...root.querySelectorAll('details[open]')].map(e=>e.id||e.querySelector(':scope > summary')?.getAttribute('aria-label')).filter(Boolean):[]);
        const children=[...next.children].filter(e=>!e.matches('.wpi-header,.wpi-footer')).map(e=>document.importNode(e,true));
        const activeLink=next.querySelector('.wpi-header .wpi-nav a[aria-current="page"]');
        const activeNav=activeLink?.getAttribute('href'),activeKey=activeLink?.dataset.wpiNavKey;
        if(!activeNav)throw Error('navigation state');
        rememberInfrastructure();
        if(oldView==='runtime'&&!root.querySelector('#wpi-php-performance[data-php-nonce]:not([data-php-nonce=""])'))runtimeSnapshot=null;
        unmount();
        for(const child of [...root.children])if(child!==header&&child!==footer&&child!==status)child.remove();
        footer.before(...children);
        for(const e of root.querySelectorAll('details'))if(openDetails.has(e.id||e.querySelector(':scope > summary')?.getAttribute('aria-label')))e.open=true;
        root.dataset.wpiView=newView;root.dataset.wpiNavNonce=next.dataset.wpiNavNonce;
        let matched=false;
        for(const a of header.querySelectorAll('.wpi-nav a')){
            const current=!matched&&(activeKey?a.dataset.wpiNavKey===activeKey:a.getAttribute('href')===activeNav);
            if(current){a.setAttribute('aria-current','page');matched=true;}else a.removeAttribute('aria-current');
        }
        paintOverview();
        if(mode==='push'&&url.href!==location.href)history.pushState(null,'',url.href);
        if(mode==='replace'&&url.href!==location.href)history.replaceState(null,'',url.href);
        committed=new URL(location.href);
        const link=href&&[...root.querySelectorAll('a[href]')].find(a=>a.getAttribute('href')===href);
        const restored=sameSection&&((activeId&&document.getElementById(activeId))||(label&&[...root.querySelectorAll('[aria-label]')].find(e=>e.getAttribute('aria-label')===label&&e.tagName===active.tagName)));
        if(link)link.focus({preventScroll:true});
        else if(restored)restored.focus({preventScroll:true});
        else if(!header.contains(active)&&!footer.contains(active)){
            const heading=children.flatMap(e=>[...(e.matches('h2,h3')?[e]:[]),...e.querySelectorAll('h2,h3')]).find(e=>e.getClientRects().length);
            if(heading){heading.setAttribute('tabindex','-1');heading.focus({preventScroll:true});}
        }
        if(oldView===newView||mode==='pop')window.scrollTo(0,scroll);
        else if(!header.contains(active))header.scrollIntoView({block:'nearest'});
        moving=false;mount();
        // Core may consume a one-use explicit start marker from this URL.
        committed=new URL(location.href);
    }
    function cancelRead(){if(readController)readController.abort();readController=null;sequence++;}
    async function navigate(url,mode='push'){
        const u=route(url);if(!u||write)return false;
        cancelRead();
        const generation=sequence,controller=new AbortController();readController=controller;
        const timeout=setTimeout(()=>controller.abort(),30000);
        moving=true;busy(true);message('Loading…');
        try{
            const doc=await read(u,controller.signal);
            if(generation!==sequence||write)return false;
            commit(doc,u,mode);message('');return true;
        }catch(_){
            if(generation===sequence)message('Could not load this section. Your current view is unchanged.',u);
            return false;
        }finally{
            clearTimeout(timeout);
            if(generation===sequence){readController=null;moving=false;busy(false);}
        }
    }
    function fields(form,submitter){
        const data=new FormData(form);
        // Preserve the actual submitter, including external form= buttons.
        if(submitter&&submitter.name&&!submitter.disabled)data.append(submitter.name,submitter.value);
        return data;
    }
    async function send(form,url,data,direct){
        if(write)return;
        // The maintenance rows use the existing single explicit POST/GET
        // flow. Local busy text and focus follow only the submitting row.
        const cleanup=data.get('action')==='wpi_database_maintenance'?form.closest('[data-db-cleanup]'):null;
        const cleanupId=cleanup?.id;
        const buttons=cleanup?[...cleanup.querySelectorAll('button[type="submit"]')].map(button=>({button,disabled:button.disabled,text:button.textContent})):[];

        cancelRead();write=true;moving=true;busy(true);
        if(cleanup){
            cleanup.setAttribute('aria-busy','true');
            for(const b of buttons){b.button.disabled=true;if(form.contains(b.button))b.button.textContent='Working…';}
        }
        // Only the operation actually submitted is run. Never re-submit after
        // timeout, network failure or an unconfirmed response.
        const controller=new AbortController(),timeout=setTimeout(()=>controller.abort(),180000);
        message('Working…');
        try{
            const response=await fetch(url.href,options('POST',data,controller.signal));
            const result=await envelope(response);
            if(queuedPop)return;
            let target,doc;
            if(direct){target=route(url);doc=parse(result.html,target);}
            else{target=route(result.location);if(!target)throw Error('destination');doc=await read(target,controller.signal);}
            if(queuedPop)return;
            commit(doc,target,'push');message('');
            if(cleanupId){
                const row=document.getElementById(cleanupId);
                const notice=root.querySelector('#wpi-db-maintenance > .wpi-notice:not([data-wpi-success])');
                const focus=target.searchParams.get('wpi_db_result')==='preview'&&row?.querySelector('[data-db-maint-review-heading]')||notice||row?.querySelector('[data-db-cleanup-status]');
                if(focus){focus.setAttribute('tabindex','-1');focus.focus({preventScroll:true});focus.scrollIntoView({block:'nearest'});}
            }
        }catch(_){
            message('The result could not be confirmed. Review the current records before retrying; the action will not be repeated automatically.',route(committed));
            if(cleanupId){status.setAttribute('tabindex','-1');status.focus({preventScroll:true});status.scrollIntoView({block:'nearest'});}
        }finally{
            if(cleanup){cleanup.removeAttribute('aria-busy');for(const b of buttons){b.button.disabled=b.disabled;b.button.textContent=b.text;}}
            clearTimeout(timeout);write=false;moving=false;busy(false);
            if(queuedPop){const target=queuedPop;queuedPop=null;navigate(target,'pop');}
        }
    }
    root.addEventListener('click',event=>{
        if(event.defaultPrevented||event.button!==0||event.metaKey||event.ctrlKey||event.shiftKey||event.altKey)return;
        const a=event.target.closest('a[href]');
        if(!a||!root.contains(a)||a.hasAttribute('download')||a.hasAttribute('data-wpi-native')||(a.target&&a.target!=='_self'))return;
        const u=route(a.href);if(!u)return;
        event.preventDefault();
        if(write){message('An operation is in progress.');return;}
        navigate(u);
    });
    // Capture before the specialized form listeners: no second explicit
    // operation can start against a view already being replaced.
    root.addEventListener('submit',event=>{
        if(write||moving){event.preventDefault();event.stopImmediatePropagation();}
    },true);
    root.addEventListener('submit',event=>{
        if(event.defaultPrevented)return; // Specialized module already owns it.
        const form=event.target,submitter=event.submitter;
        if(!(form instanceof HTMLFormElement)||!root.contains(form))return;
        const target=submitter?.getAttribute('formtarget')||form.getAttribute('target');
        if(target&&target!=='_self')return;
        const method=(submitter?.getAttribute('formmethod')||form.getAttribute('method')||'get').toLowerCase();
        const raw=submitter?.getAttribute('formaction')||form.getAttribute('action')||location.href;
        let url;try{url=new URL(raw,location.href);}catch(_){return;}
        const data=fields(form,submitter);
        if([...data.values()].some(value=>typeof value!=='string'))return;
        if(method==='get'){
            if(url.origin!==base.origin||url.pathname!==base.pathname)return;
            url.search=new URLSearchParams(data).toString();url=route(url);if(!url)return;
            event.preventDefault();if(!write)navigate(url);return;
        }
        if(method!=='post')return;
        const direct=route(url);
        if(direct){
            const view=direct.searchParams.get('wpi_view');
            const valid=(view==='site_info'&&data.get('wpi_info_action')==='refresh')||
                (view==='infrastructure'&&['refresh','storage'].includes(data.get('wpi_infra_action')))||
                (view==='settings'&&['save','restore','save_cache','test_redis','test_memcached'].includes(data.get('wpi_settings_action')));
            if(!valid)return;
        }else if(!postEndpoint(url)||!actions.has(data.get('action'))||data.get('wpi_async')==='1')return;
        event.preventDefault();if(!write)send(form,url,data,!!direct);
    });
    window.addEventListener('popstate',()=>{
        const u=route(location.href);if(!u){location.reload();return;}
        if(write){queuedPop=u;return;}
        navigate(u,'pop');
    });
    window.wpiNavigation={register:(key,factory)=>{if(Object.prototype.hasOwnProperty.call(files,key)&&typeof factory==='function')registry.set(key,factory);},read,rememberRuntime,leaving:()=>moving,
        refresh:()=>{if(!write&&!readController)return navigate(location.href,'replace');return Promise.resolve(false);}};
    // Static conditional scripts execute before DOMContentLoaded. A direct
    // fixture/native page without this layer still runs its original controller.
    if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',mount,{once:true});else mount();
})();


/* POL-04: split parent links / native dropdown disclosures. No additional
 * navigation requests; keyboard and no-JS native links remain available. */
(function(){
    'use strict';
    function init(){
        const menu=document.querySelector('#wpi-dashboard [data-wpi-header-menu]');
        if(!menu)return;
        const header=menu.closest('.wpi-header'),summary=menu.querySelector(':scope > summary'),nav=menu.querySelector(':scope > .wpi-nav');
        if(!header||!summary||!nav)return;
        const current=summary.querySelector('.wpi-nav-current'),dropdowns=[...nav.querySelectorAll('.wpi-nav-dropdown')];
        if(!current)return;
        let wide=null;
        function closeDropdown(d,restore){
            if(!d.open)return;
            const focused=d.contains(document.activeElement);
            d.open=false;
            if(restore&&focused)d.querySelector(':scope > summary')?.focus({preventScroll:true});
        }
        function closeAll(restore){for(const d of dropdowns)closeDropdown(d,restore);}
        function closeMenu(){
            if(!menu.open)return;
            const focus=nav.contains(document.activeElement);
            closeAll(false);menu.open=false;
            if(focus)summary.focus({preventScroll:true});
        }
        function fit(){
            const style=getComputedStyle(header),font=parseFloat(getComputedStyle(document.documentElement).fontSize)||16;
            const available=header.clientWidth-parseFloat(style.paddingInlineStart)-parseFloat(style.paddingInlineEnd);
            const next=available>=62*font;
            if(next===wide)return;
            wide=next;header.dataset.wpiWide=next?'1':'0';
            closeAll(true);
            if(wide)menu.open=true;
            else closeMenu();
        }
        function sync(){
            const active=nav.querySelector('a[aria-current="page"]');
            if(active)current.textContent=active.querySelector('span')?.textContent||active.textContent;
            for(const group of nav.querySelectorAll('.wpi-nav-group'))group.toggleAttribute('data-wpi-group-active',!!group.querySelector('a[aria-current="page"]'));
            if(wide)closeAll(true);else closeMenu();
        }
        fit();sync();
        if(window.ResizeObserver)new ResizeObserver(fit).observe(header);
        else window.addEventListener('resize',fit,{passive:true});
        if(window.MutationObserver)new MutationObserver(sync).observe(nav,{subtree:true,attributes:true,attributeFilter:['aria-current']});
        for(const d of dropdowns)d.addEventListener('toggle',()=>{if(d.open)for(const other of dropdowns)if(other!==d)closeDropdown(other,false);});
        menu.addEventListener('keydown',event=>{
            if(event.key!=='Escape')return;
            const opened=event.target.closest('.wpi-nav-dropdown[open]')||dropdowns.find(d=>d.open);
            if(opened){event.preventDefault();closeDropdown(opened,true);opened.querySelector(':scope > summary')?.focus({preventScroll:true});}
            else if(!wide&&menu.open){event.preventDefault();closeMenu();summary.focus({preventScroll:true});}
        });
        document.addEventListener('click',event=>{if(!nav.contains(event.target))closeAll(false);});
        // Close only after successful async navigation (sync), or native navigation.
        // On failed requests the current section and its menu remain usable.
    }
    if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init,{once:true});else init();
})();

/* Only confirmed, server-marked success messages. Warnings, ongoing progress,
 * provider coverage and navigation failures are never timed away. */
(function(){
    'use strict';
    const root=document.getElementById('wpi-dashboard');
    if(!root)return;
    const seen=new WeakSet();
    function arm(){
        for(const notice of root.querySelectorAll('[data-wpi-success]')){
            if(seen.has(notice))continue;
            seen.add(notice);
            if(!window.matchMedia('(prefers-reduced-motion: reduce)').matches)setTimeout(()=>{if(notice.isConnected)notice.classList.add('wpi-notice-fading');},4850);
            setTimeout(()=>{if(notice.isConnected)notice.remove();},5000);
        }
    }
    arm();
    if(window.MutationObserver)new MutationObserver(arm).observe(root,{childList:true,subtree:true});
})();

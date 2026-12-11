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
    const files={core:'core-scan.js',infrastructure:'infrastructure.js',advisory:'component-advisory.js',php:'php-performance.js'};
    const actions=new Set(['wpi_run_diagnostics','wpi_component_work','wpi_automation']);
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
    function commit(doc,url,mode){
        const next=doc.querySelector('#wpi-dashboard'),newView=next.dataset.wpiView;
        const oldView=root.dataset.wpiView,scroll=window.scrollY,active=document.activeElement;
        const href=active&&active.closest&&active.closest('a[href]')?.getAttribute('href');
        const label=active?.getAttribute?.('aria-label'),activeId=active?.id;
        const sameSection=oldView===newView&&['wpi_category','wpi_settings_category','wpi_tab'].every(k=>url.searchParams.get(k)===committed.searchParams.get(k));
        const openDetails=new Set(sameSection?[...root.querySelectorAll('details[open]')].map(e=>e.id||e.querySelector(':scope > summary')?.getAttribute('aria-label')).filter(Boolean):[]);
        const children=[...next.children].filter(e=>!e.matches('.wpi-header,.wpi-footer')).map(e=>document.importNode(e,true));
        const activeNav=next.querySelector('.wpi-nav a[aria-current="page"]')?.getAttribute('href');
        if(!activeNav)throw Error('navigation state');
        unmount();
        for(const child of [...root.children])if(child!==header&&child!==footer&&child!==status)child.remove();
        footer.before(...children);
        for(const e of root.querySelectorAll('details'))if(openDetails.has(e.id||e.querySelector(':scope > summary')?.getAttribute('aria-label')))e.open=true;
        root.dataset.wpiView=newView;root.dataset.wpiNavNonce=next.dataset.wpiNavNonce;
        for(const a of header.querySelectorAll('.wpi-nav a')){if(a.getAttribute('href')===activeNav)a.setAttribute('aria-current','page');else a.removeAttribute('aria-current');}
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
        cancelRead();write=true;moving=true;busy(true);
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
        }catch(_){
            message('The result could not be confirmed. Review the current records before retrying; the action will not be repeated automatically.',route(committed));
        }finally{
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
    window.wpiNavigation={register:(key,factory)=>{if(Object.prototype.hasOwnProperty.call(files,key)&&typeof factory==='function')registry.set(key,factory);},read,leaving:()=>moving,
        refresh:()=>{if(!write&&!readController)return navigate(location.href,'replace');return Promise.resolve(false);}};
    // Static conditional scripts execute before DOMContentLoaded. A direct
    // fixture/native page without this layer still runs its original controller.
    if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',mount,{once:true});else mount();
})();


/* UI-024: presentation only. The existing navigation controller owns
 * requests/history; the native disclosure stays usable without JavaScript. */
(function(){
    'use strict';
    function init(){
        const menu=document.querySelector('#wpi-dashboard [data-wpi-header-menu]');
        if(!menu)return;
        const header=menu.closest('.wpi-header'),summary=menu.querySelector('summary'),nav=menu.querySelector('.wpi-nav');
        if(!header||!summary||!nav)return;
        const current=summary.querySelector('.wpi-nav-current');
        if(!current)return;
        let wide=false;
        function close(){
            if(!menu.open)return;
            const focus=nav.contains(document.activeElement);
            menu.open=false;
            if(focus)summary.focus({preventScroll:true});
        }
        function fit(){
            const style=getComputedStyle(header),font=parseFloat(getComputedStyle(document.documentElement).fontSize)||16;
            const available=header.clientWidth-parseFloat(style.paddingInlineStart)-parseFloat(style.paddingInlineEnd);
            const next=available>=62*font;
            if(next===wide&&header.hasAttribute('data-wpi-wide'))return;
            wide=next;header.dataset.wpiWide=next?'1':'0';
            if(wide)menu.open=true;
            else close();
        }
        function sync(){
            const active=nav.querySelector('a[aria-current="page"] span');
            if(active)current.textContent=active.textContent;
            if(!wide)close();
        }
        fit();
        if(window.ResizeObserver)new ResizeObserver(fit).observe(header);
        else window.addEventListener('resize',fit,{passive:true});
        if(window.MutationObserver)new MutationObserver(sync).observe(nav,{subtree:true,attributes:true,attributeFilter:['aria-current']});
        menu.addEventListener('keydown',event=>{
            if(event.key==='Escape'&&!wide&&menu.open){event.preventDefault();close();summary.focus({preventScroll:true});}
        });
    }
    if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init,{once:true});else init();
})();

/* UI-021: native single command; JS hides only the irrelevant custom choice. */
(() => {
    'use strict';
    const mode=document.querySelector('#wpi-core-mode'),choice=document.querySelector('#wpi-core-choice'),note=document.querySelector('#wpi-core-external-note');
    if(!mode||!choice||!note)return;
    const sync=()=>{
        const custom=mode.value==='core_audit_custom';
        for(const el of document.querySelectorAll('[data-core-custom]'))el.hidden=!custom;
        choice.disabled=!custom;
        note.hidden=!(mode.value==='core_audit_deep'||mode.value==='core_audit_refresh'||custom&&['core.audit_integrity','core.audit_vulnerabilities'].includes(choice.value));
    };
    mode.addEventListener('change',sync);choice.addEventListener('change',sync);sync();
})();

/* UI-020: optional local category search; no network or stored preferences. */
(() => {
    'use strict';
    const workspace=document.querySelector('#wpi-diagnostic-workspace');
    if(!workspace)return;
    const search=workspace.querySelector('.wpi-diagnostic-search'),input=workspace.querySelector('#wpi-diagnostic-filter'),empty=workspace.querySelector('#wpi-diagnostic-no-match');
    if(!search||!input||!empty)return;
    const labels=[...workspace.querySelectorAll('.wpi-diagnostic-item')];
    const headings=[...workspace.querySelectorAll('.wpi-diagnostic-area')];
    const findRadio=label=>document.getElementById(label.htmlFor);
    const filter=()=>{
        const query=input.value.trim().toLocaleLowerCase();
        const matches=labels.filter(label=>(label.textContent+' '+label.dataset.area).toLocaleLowerCase().includes(query));
        const matched=new Set(matches);
        for(const label of labels){
            label.hidden=!matched.has(label);
            const radio=findRadio(label);
            if(radio)radio.disabled=label.hidden;
        }
        for(const heading of headings){
            let next=heading.nextElementSibling,visible=false;
            while(next&&!next.classList.contains('wpi-diagnostic-area')){
                if(next.classList.contains('wpi-diagnostic-item')&&!next.hidden)visible=true;
                next=next.nextElementSibling;
            }
            heading.hidden=!visible;
        }
        const checked=workspace.querySelector('.wpi-diagnostic-choice:checked');
        if(matches.length&&(!checked||checked.disabled)){
            const first=findRadio(matches[0]);if(first)first.checked=true;
        }
        empty.hidden=matches.length!==0;
    };
    search.hidden=false;
    input.addEventListener('input',filter);
    input.addEventListener('keydown',event=>{if(event.key==='Escape'){input.value='';filter();}});
})();

/* WPDI: optional visible-page continuation. No request on GET or page load. */
(() => {
    'use strict';
    const panel=document.querySelector('#wpi-core-session[data-active="1"]');
    if (!panel) return;
    const auto=panel.querySelector('#wpi-core-auto'),pause=panel.querySelector('#wpi-core-pause'),status=panel.querySelector('#wpi-core-auto-status');
    const submit=panel.querySelector('button[value="core_audit_continue"]'),cancel=panel.querySelector('button[value="core_audit_cancel"]');
    if (!auto||!pause||!status||!submit||!cancel||!submit.form||typeof fetch!=='function') return;
    const form=submit.form,action=new URL(form.action,location.href);
    if (action.origin!==location.origin) return;
    let running=false,inFlight=false,generation=0;
    let delay=Math.max(0,Math.min(6,Number(panel.dataset.waitSeconds)||0))*1000;
    const deadline=()=>new Promise(resolve=>setTimeout(resolve,delay));
    const controls=()=>{
        auto.hidden=running;
        auto.disabled=running||inFlight;
        pause.hidden=!running;
        pause.disabled=!running;
        const state=panel.querySelector('#wpi-core-state');
        if(state){state.textContent=running?state.dataset.running:state.dataset.paused;state.dataset.state=running?'running':'paused';}
        submit.disabled=running||inFlight;
        cancel.disabled=running||inFlight;
    };
    const stop=()=>{running=false;generation++;controls();status.textContent=status.dataset.paused;};
    const update=(s,label)=>{
        const title=panel.querySelector('.wpi-core-phase strong');
        if(title)title.textContent=label;
        panel.querySelectorAll('[data-core-field]').forEach(el=>{
            const v=s[el.dataset.coreField];if(typeof v==='number'||typeof v==='string')el.textContent=String(v);
        });
        const progress=panel.querySelector('#wpi-core-progress-bar'),caption=panel.querySelector('#wpi-core-progress-label');
        if(progress&&caption&&Number.isFinite(s.expected)&&Number.isFinite(s.processed)){
            progress.closest('.wpi-core-progress').hidden=s.expected<=0;
            progress.max=Math.max(1,s.expected);progress.value=Math.max(0,Math.min(s.expected,s.processed));
            caption.textContent=s.processed+' / '+s.expected;
        }
    };
    const run=async()=>{
        if(running||inFlight||document.visibilityState!=='visible')return;
        running=true;const token=++generation;controls();
        while(running&&token===generation&&document.visibilityState==='visible'){
            if(delay>0){status.textContent=status.dataset.waiting||status.dataset.running;await deadline();}
            if(!running||token!==generation||document.visibilityState!=='visible')break;
            inFlight=true;controls();status.textContent=status.dataset.running;
            try{
                const fields=new FormData(form);fields.set('wpi_group','core_audit_continue');fields.set('wpi_async','1');
                const response=await fetch(action.href,{method:'POST',body:fields,credentials:'same-origin',cache:'no-store',redirect:'error'});
                const body=await response.json();
                if(!response.ok||body.success!==true||!body.data||!body.data.session)throw new Error('step not confirmed');
                update(body.data.session,body.data.phase_label||'');
                delay=Math.max(0,Math.min(6,Number(body.data.wait_seconds)||0))*1000;
                inFlight=false;
                if(body.data.active!==true){running=false;controls();location.reload();return;}
                controls();
            }catch(_){running=false;inFlight=false;controls();status.textContent=status.dataset.error;return;}
            if(running&&token===generation&&delay===0&&document.visibilityState==='visible')await new Promise(resolve=>setTimeout(resolve,150));
        }
        if(token===generation)stop();
    };
    controls();auto.addEventListener('click',run);pause.addEventListener('click',stop);
    document.addEventListener('visibilitychange',()=>{if(document.visibilityState!=='visible'&&running)stop();});
    window.addEventListener('pagehide',()=>{running=false;generation++;});
})();

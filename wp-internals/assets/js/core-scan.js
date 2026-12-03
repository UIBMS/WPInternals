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
    let running=false,inFlight=false;
    const controls=()=>{
        auto.disabled=running||inFlight;
        pause.hidden=!running;
        submit.disabled=running||inFlight;
        cancel.disabled=running||inFlight;
    };
    const stop=()=>{running=false;controls();status.textContent=status.dataset.paused;};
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
        running=true;controls();
        while(running&&document.visibilityState==='visible'){
            inFlight=true;controls();status.textContent=status.dataset.running;
            try{
                const fields=new FormData(form);fields.set('wpi_group','core_audit_continue');fields.set('wpi_async','1');
                const response=await fetch(action.href,{method:'POST',body:fields,credentials:'same-origin',cache:'no-store',redirect:'error'});
                const body=await response.json();
                if(!response.ok||body.success!==true||!body.data||!body.data.session)throw new Error('step not confirmed');
                update(body.data.session,body.data.phase_label||'');
                inFlight=false;
                if(body.data.active!==true){running=false;controls();location.reload();return;}
                controls();
            }catch(_){running=false;inFlight=false;controls();status.textContent=status.dataset.error;return;}
            if(running&&document.visibilityState==='visible')await new Promise(resolve=>setTimeout(resolve,150));
        }
        stop();
    };
    auto.hidden=false;auto.addEventListener('click',run);pause.addEventListener('click',stop);
    document.addEventListener('visibilitychange',()=>{if(document.visibilityState!=='visible'&&running)stop();});
    window.addEventListener('pagehide',()=>{running=false;});
})();

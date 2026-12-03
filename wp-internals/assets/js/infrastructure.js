/* INF-001: optional read-only live snapshots, only on the Infrastructure screen.
 * Native category radios and disclosures work without JavaScript.
 */
(function () {
    'use strict';
    const form=document.getElementById('wpi-infra-refresh');
    const toggle=document.getElementById('wpi-infra-live');
    const status=document.getElementById('wpi-infra-live-status');
    if (!form || !toggle || !status || typeof fetch!=='function' || typeof AbortController!=='function') return;
    const endpoint=new URL(form.action,location.href);
    if(endpoint.origin!==location.origin) return;
    const INTERVAL=30000, TIMEOUT=10000, MAX_BODY=2*1024*1024, MAX_SAMPLES=12;
    let timer=null, request=null, stopped=false, samples=[];
    const selected=form.elements.namedItem('wpi_infra_section');
    const ns='http://www.w3.org/2000/svg';
    const svg=(tag,attrs,text)=>{const el=document.createElementNS(ns,tag);Object.entries(attrs).forEach(([k,v])=>el.setAttribute(k,String(v)));if(text!==undefined)el.textContent=text;return el;};
    function observed() {
        const el=document.getElementById('wpi-infra-snapshot');
        if(!el||!el.dataset.time)return;
        const read=v=>v!==''&&Number.isFinite(Number(v))&&Number(v)>=0?Number(v):null;
        const next={time:el.dataset.time,cpu:read(el.dataset.cpu),memory:read(el.dataset.memory),cpuScope:el.dataset.cpuScope,memoryScope:el.dataset.memoryScope};
        if(samples.length&&samples[samples.length-1].time===next.time)return;
        // A missing reading is a gap, not evidence that the measurement scope changed.
        if(samples.length){
            const last=samples[samples.length-1];
            if(next.cpu===null)next.cpuScope=last.cpuScope;
            if(next.memory===null)next.memoryScope=last.memoryScope;
            if((next.cpu!==null&&last.cpuScope&&last.cpuScope!==next.cpuScope)||(next.memory!==null&&last.memoryScope&&last.memoryScope!==next.memoryScope))samples=[];
        }
        samples.push(next); if(samples.length>MAX_SAMPLES)samples.shift();
    }
    function history(){
        const host=document.getElementById('wpi-infra-history'), count=document.getElementById('wpi-infra-history-count');
        if(!host||!count)return;
        count.textContent=samples.length+' / '+MAX_SAMPLES+' samples · this page only';
        if(!samples.some(s=>s.cpu!==null||s.memory!==null))return;
        const ymax=Math.max(100,Math.ceil(Math.max(0,...samples.flatMap(s=>[s.cpu||0,s.memory||0]))/25)*25);
        const chart=svg('svg',{class:'wpi-infra-chart',viewBox:'0 0 760 205',role:'img','aria-label':'Measured CPU and memory snapshots; unavailable readings are gaps'});
        for(let i=0;i<=4;i++){const y=170-i*135/4;chart.append(svg('line',{x1:55,x2:700,y1:y,y2:y,class:'wpi-infra-chart-grid'}),svg('text',{x:45,y:y+4,'text-anchor':'end'},Math.round(ymax*i/4)+'%'));}
        const x=i=>55+i*(645/Math.max(1,samples.length-1)), y=v=>170-v*135/ymax;
        ['cpu','memory'].forEach(key=>{
            let path='',previous=false;
            samples.forEach((s,i)=>{const v=s[key];if(v===null){previous=false;return;}path+=(previous?'L':'M')+x(i)+','+y(v)+' ';previous=true;chart.append(svg('circle',{cx:x(i),cy:y(v),r:2.5,fill:key==='cpu'?'currentColor':'#8b6a14'}));});
            if(path)chart.append(svg('path',{d:path,class:'wpi-infra-chart-line'+(key==='memory'?' memory':'')}));
        });
        chart.append(svg('text',{x:55,y:192},samples[0].time.slice(11,19)),svg('text',{x:700,y:192,'text-anchor':'end'},samples[samples.length-1].time.slice(11,19)+' UTC'));
        const legend=document.createElement('div');legend.className='wpi-infra-legend';
        const last=samples[samples.length-1];
        const a=document.createElement('span'),b=document.createElement('span');a.textContent='CPU · '+(last.cpuScope||'Not available');b.textContent='Memory · '+(last.memoryScope||'Not available');legend.append(a,b);
        const table=document.createElement('details'),summary=document.createElement('summary');summary.textContent='Sample values';table.append(summary);
        const dl=document.createElement('dl');samples.forEach(s=>{const dt=document.createElement('dt'),dd=document.createElement('dd');dt.textContent=s.time;dd.textContent='CPU: '+(s.cpu===null?'Not available':s.cpu.toFixed(1)+'%')+' · Memory: '+(s.memory===null?'Not available':s.memory.toFixed(1)+'%');dl.append(dt,dd);});table.append(dl);
        host.replaceChildren(chart,legend,table);
    }
    function clear(){if(timer!==null){clearTimeout(timer);timer=null;}}
    function schedule(){clear();if(toggle.checked&&!document.hidden&&!stopped&&!request)timer=setTimeout(refresh,INTERVAL);}
    function stop(message){clear();toggle.checked=false;if(request)request.abort();status.textContent=message;}
    async function boundedText(response){
        const len=Number(response.headers.get('content-length')||0);if(len>MAX_BODY)throw Error('response cap');
        if(response.body&&response.body.getReader){
            const r=response.body.getReader();const decoder=new TextDecoder();let size=0,text='';
            try{for(;;){const item=await r.read();if(item.done)break;size+=item.value.length;if(size>MAX_BODY){await r.cancel();throw Error('response cap');}text+=decoder.decode(item.value,{stream:true});}return text+decoder.decode();}finally{r.releaseLock();}
        }
        const text=await response.text();if(text.length>MAX_BODY)throw Error('response cap');return text;
    }
    async function refresh(){
        clear();if(!toggle.checked||document.hidden||request||stopped)return;
        const panes=document.getElementById('wpi-infra-panes');
        if(!panes){stop('Monitoring stopped');return;}
        // Do not replace a region during keyboard interaction with non-disclosure controls.
        if(panes.contains(document.activeElement)&&!document.activeElement.closest('summary')){schedule();return;}
        const controller=new AbortController();request=controller;
        const timeout=setTimeout(()=>controller.abort(),TIMEOUT);
        status.textContent='Refreshing snapshot…';
        try{
            const data=new FormData(form);data.set('wpi_infra_action','refresh');
            const result=await fetch(endpoint.href,{method:'POST',body:data,credentials:'same-origin',cache:'no-store',redirect:'error',signal:controller.signal});
            if(!result.ok)throw Error('request rejected');
            const doc=new DOMParser().parseFromString(await boundedText(result),'text/html');
            const replacement=doc.getElementById('wpi-infra-panes'), fresh=doc.getElementById('wpi-infra-snapshot');
            if(!replacement||!fresh||!fresh.dataset.time||replacement.querySelector('script,iframe,object,embed'))throw Error('unexpected snapshot');
            if(!toggle.checked||document.hidden||stopped)return;
            const active=document.activeElement, key=panes.contains(active)?active.closest('details[data-infra-detail]')?.dataset.infraDetail:null;
            const states=new Map([...panes.querySelectorAll('details[data-infra-detail]')].map(e=>[e.dataset.infraDetail,e.open]));
            replacement.querySelectorAll('details[data-infra-detail]').forEach(e=>{if(states.has(e.dataset.infraDetail))e.open=states.get(e.dataset.infraDetail);});
            panes.replaceWith(document.importNode(replacement,true));
            document.getElementById('wpi-infra-snapshot').replaceWith(document.importNode(fresh,true));
            if(key)document.querySelector('[data-infra-detail="'+CSS.escape(key)+'"] > summary')?.focus({preventScroll:true});
            const btn=form.querySelector('button[value="refresh"]'), freshBtn=doc.querySelector('#wpi-infra-refresh button[value="refresh"]');
            if(btn&&freshBtn)btn.replaceChildren(...Array.from(freshBtn.childNodes,n=>document.importNode(n,true)));
            observed();history();status.textContent='Live view · 30-second interval';
        }catch(e){if(toggle.checked&&!document.hidden&&!stopped)stop('Monitoring stopped · refresh manually');}
        finally{clearTimeout(timeout);request=null;schedule();}
    }
    document.querySelectorAll('.wpi-infra-choice').forEach(r=>r.addEventListener('change',()=>{if(r.checked)selected.value=r.value;}));
    toggle.closest('label').hidden=false;toggle.checked=false;
    toggle.addEventListener('change',()=>{if(toggle.checked){status.textContent='Live view · 30-second interval';refresh();}else stop('Monitoring off');});
    document.addEventListener('visibilitychange',()=>{if(document.hidden){clear();if(request)request.abort();if(toggle.checked)status.textContent='Live view paused · tab hidden';}else if(toggle.checked){status.textContent='Live view · 30-second interval';schedule();}});
    window.addEventListener('pagehide',()=>{stopped=true;clear();if(request)request.abort();});
    form.addEventListener('submit',()=>{stopped=true;clear();if(request)request.abort();});
    observed();history();
})();

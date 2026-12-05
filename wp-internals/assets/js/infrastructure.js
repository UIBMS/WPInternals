/* UI-018 / INF-001: compact duration control and authorized, bounded fragment sampling.
 * No frontend script, scheduled job, persistence of readings or concurrent browser request.
 */
function wpiInitInfrastructure() {
    'use strict';
    const form=document.getElementById('wpi-infra-refresh');
    const toggle=document.getElementById('wpi-infra-live');
    const status=document.getElementById('wpi-infra-live-status');
    const picker=document.getElementById('wpi-infra-interval');
    const intervalLabel=document.getElementById('wpi-infra-interval-label');
    const help=document.getElementById('wpi-infra-duration-help');
    const apply=document.getElementById('wpi-infra-apply');
    const dot=document.getElementById('wpi-infra-status-dot');
    if (!form||!toggle||!status||!picker||!intervalLabel||!apply||typeof fetch!=='function'||typeof AbortController!=='function') return;
    const endpoint=new URL(form.dataset.sampleUrl,location.href);
    if(endpoint.origin!==location.origin) return;
    const TIMEOUT=10000, MAX_BODY=1024*1024, MAX_SAMPLES=12, MAX_INTERVAL=359999, DETAIL_INTERVAL=30000;
    const validInterval=v=>Number.isSafeInteger(v)&&v>=1&&v<=MAX_INTERVAL;
    const saved=validInterval(Number(form.dataset.interval))?Number(form.dataset.interval):30;
    let interval=saved, timer=null, request=null, stopped=false, pending=null, samples=[];
    let lastFull=document.getElementById('wpi-infra-snapshot')?.dataset.time?performance.now():null;
    const selected=form.elements.namedItem('wpi_infra_section');
    const fields=['hours','minutes','seconds'].map(k=>document.getElementById('wpi-infra-duration-'+k));
    if(fields.some(f=>!f))return;
    const ns='http://www.w3.org/2000/svg';
    const svg=(tag,attrs,text)=>{const el=document.createElementNS(ns,tag);Object.entries(attrs).forEach(([k,v])=>el.setAttribute(k,String(v)));if(text!==undefined)el.textContent=text;return el;};
    function observed(next) {
        if(!next||typeof next.time!=='string'||!/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2} UTC$/.test(next.time))return;
        const read=v=>v!==null&&v!==''&&Number.isFinite(Number(v))&&Number(v)>=0?Number(v):null;
        next={time:next.time,cpu:read(next.cpu),memory:read(next.memory),cpuScope:next.cpuScope||'',memoryScope:next.memoryScope||''};
        if(samples.length&&samples[samples.length-1].time===next.time)return;
        if(samples.length){
            const last=samples[samples.length-1];
            if(next.cpu===null)next.cpuScope=last.cpuScope;
            if(next.memory===null)next.memoryScope=last.memoryScope;
            if(next.time<last.time||(next.cpu!==null&&last.cpuScope&&last.cpuScope!==next.cpuScope)||(next.memory!==null&&last.memoryScope&&last.memoryScope!==next.memoryScope))samples=[];
        }
        samples.push(next);if(samples.length>MAX_SAMPLES)samples.shift();
    }
    function history(){
        const host=document.getElementById('wpi-infra-history'), count=document.getElementById('wpi-infra-history-count');
        if(!host||!count)return;
        count.textContent=samples.length+' / '+MAX_SAMPLES+' samples · this page only';
        if(!samples.some(s=>s.cpu!==null||s.memory!==null))return;
        const ymax=Math.max(100,Math.ceil(Math.max(0,...samples.flatMap(s=>[s.cpu||0,s.memory||0]))/25)*25);
        const chart=svg('svg',{class:'wpi-infra-chart',viewBox:'0 0 760 205',role:'img','aria-label':'Measured CPU and memory snapshots; unavailable readings are gaps'});
        for(let i=0;i<=4;i++){const y=170-i*135/4;chart.append(svg('line',{x1:55,x2:700,y1:y,y2:y,class:'wpi-infra-chart-grid'}),svg('text',{x:45,y:y+4,'text-anchor':'end'},Math.round(ymax*i/4)+'%'));}
        const times=samples.map(s=>Date.parse(s.time.replace(' ','T').replace(' UTC','Z')));
        const x=i=>55+(times[i]-times[0])*645/Math.max(1,times[times.length-1]-times[0]), y=v=>170-v*135/ymax;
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
    function durationText(v){
        const h=Math.floor(v/3600),m=Math.floor(v%3600/60),s=v%60;
        return [h?h+' h':'',m?m+' min':'',s||(!h&&!m)?s+' s':''].filter(Boolean).join(' ');
    }
    function setStatus(message,active){
        if(status.textContent!==message)status.textContent=message;
        if(dot)dot.classList.toggle('is-active',!!active);
    }
    function normalStatus(){
        setStatus(!toggle.checked?'Live view paused':document.hidden?'Live view paused · tab hidden':'Live view · Every '+durationText(interval),toggle.checked&&!document.hidden);
    }
    function readDuration(){
        const nums=fields.map((f,i)=>/^[0-9]{1,2}$/.test(f.value)&&Number(f.value)<=[99,59,59][i]?Number(f.value):NaN);
        const v=nums[0]*3600+nums[1]*60+nums[2];
        return validInterval(v)?v:null;
    }
    function showDuration(v){
        [Math.floor(v/3600),Math.floor(v%3600/60),v%60].forEach((n,i)=>fields[i].value=String(n).padStart(2,'0'));
    }
    function validate(){
        const v=readDuration();
        apply.disabled=v===null;
        help.textContent=v===null?'Enter a valid duration of at least 1 second.':v<5?'Very frequent refreshes may increase server load. Compute gauges only between detailed snapshots.':'Minimum 1 second · Maximum 99 h 59 min 59 s';
        return v;
    }
    function clear(){if(timer!==null){clearTimeout(timer);timer=null;}}
    function schedule(){
        clear();
        if(toggle.checked&&!document.hidden&&!stopped&&!request&&!pending)timer=setTimeout(()=>run(null),interval*1000);
    }
    function applyInterval(){
        const v=validate();if(v===null)return;
        interval=v;intervalLabel.textContent=durationText(v);picker.open=false;picker.querySelector('summary').focus();
        if(!request){normalStatus();schedule();}
    }
    fields.forEach(f=>{
        f.addEventListener('input',validate);
        f.addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();applyInterval();}});
    });
    apply.addEventListener('click',applyInterval);
    document.getElementById('wpi-infra-default').addEventListener('click',()=>{showDuration(saved);validate();});
    picker.addEventListener('toggle',()=>{if(picker.open){showDuration(interval);validate();}});
    async function boundedText(response){
        const len=Number(response.headers.get('content-length')||0);if(len>MAX_BODY)throw Error('response cap');
        if(response.body&&response.body.getReader){
            const r=response.body.getReader();const decoder=new TextDecoder();let size=0,text='';
            try{for(;;){const item=await r.read();if(item.done)break;size+=item.value.length;if(size>MAX_BODY){await r.cancel();throw Error('response cap');}text+=decoder.decode(item.value,{stream:true});}return text+decoder.decode();}finally{r.releaseLock();}
        }
        const text=await response.text();if(text.length>MAX_BODY)throw Error('response cap');return text;
    }
    function parseMarkup(markup){
        if(typeof markup!=='string')throw Error('invalid markup');
        const doc=new DOMParser().parseFromString(markup,'text/html');
        if(doc.querySelector('script,iframe,object,embed,base,link,style,form'))throw Error('unexpected fragment');
        return doc;
    }
    function mergeFull(data,mode){
        const doc=parseMarkup(data.markup);
        const old=document.getElementById('wpi-infra-panes');
        const replacement=doc.getElementById('wpi-infra-panes'),fresh=doc.getElementById('wpi-infra-snapshot');
        if(!old||!replacement||!fresh||fresh.dataset.time!==data.time||replacement.querySelectorAll('.wpi-infra-pane').length!==7)throw Error('invalid full snapshot');
        // Keep manual storage evidence and its original timestamp across automatic refreshes.
        const survey=old.querySelector('#wpi-infra-storage-survey');
        if(mode!=='storage'&&survey&&survey.dataset.surveyTime){
            const newSurvey=replacement.querySelector('#wpi-infra-storage-survey');
            if(newSurvey)newSurvey.replaceWith(doc.importNode(survey,true));
            const inode=old.querySelector('[data-infra-detail="inode"]'), newInode=replacement.querySelector('[data-infra-detail="inode"]');
            if(inode&&newInode)newInode.replaceWith(doc.importNode(inode,true));
        }
        const active=document.activeElement, key=old.contains(active)?active.closest('details[data-infra-detail]')?.dataset.infraDetail:null;
        const service=old.querySelector('.wpi-cache-choice:checked')?.value;
        const nextService=[...replacement.querySelectorAll('.wpi-cache-choice')].find(e=>e.value===service);
        if(nextService)nextService.checked=true;
        const states=new Map([...old.querySelectorAll('details[data-infra-detail]')].map(e=>[e.dataset.infraDetail,e.open]));
        replacement.querySelectorAll('details[data-infra-detail]').forEach(e=>{
            const id=e.dataset.infraDetail;
            // Keep each service's technical disclosure state across detailed snapshots.
            if(states.has(id))e.open=states.get(id);
        });
        old.replaceWith(document.importNode(replacement,true));
        document.getElementById('wpi-infra-snapshot').replaceWith(document.importNode(fresh,true));
        if(active?.classList.contains('wpi-cache-choice')&&service)document.getElementById('wpi-cache-select-'+service)?.focus({preventScroll:true});
        else if(key)document.querySelector('[data-infra-detail="'+CSS.escape(key)+'"] > summary')?.focus({preventScroll:true});
        lastFull=performance.now();
    }
    function mergeFast(data){
        if(!data.gauges)throw Error('missing gauges');
        for(const key of ['cpu','memory','swap']){
            const doc=parseMarkup(data.gauges[key]),gauge=doc.querySelector('[data-infra-gauge="'+key+'"]');
            if(!gauge)throw Error('invalid gauge');
            document.querySelectorAll('[data-infra-gauge="'+key+'"]').forEach(old=>old.replaceWith(document.importNode(gauge,true)));
        }
    }
    async function run(manual){
        clear();
        if(stopped||request||document.hidden||(!manual&&!toggle.checked))return;
        if(window.wpiNavigation?.leaving()){schedule();return;}
        const panes=document.getElementById('wpi-infra-panes');
        if(!panes){toggle.checked=false;normalStatus();return;}
        // Preserve focused controls while the user is interacting with a detail card.
        let mode=manual||(lastFull===null||performance.now()-lastFull>=DETAIL_INTERVAL?'full':'fast');
        if(!manual&&mode==='full'&&panes.contains(document.activeElement)&&!document.activeElement.closest('summary')&&!document.activeElement.classList.contains('wpi-cache-choice')){
            if(lastFull===null){schedule();return;}mode='fast';
        }
        const controller=new AbortController();request=controller;
        const timeout=setTimeout(()=>controller.abort(),TIMEOUT);
        let failed=false;
        if(manual||lastFull===null)setStatus(mode==='storage'?'Measuring selected directories…':'Refreshing information…',toggle.checked);
        try{
            const data=new URLSearchParams();
            data.set('action','wpi_infra_sample');
            data.set('wpi_infra_nonce',form.elements.namedItem('wpi_infra_nonce').value);
            data.set('wpi_infra_sample',mode);
            const result=await fetch(endpoint.href,{method:'POST',body:data,credentials:'same-origin',cache:'no-store',redirect:'error',signal:controller.signal});
            if(!result.ok)throw Error('request rejected');
            const envelope=JSON.parse(await boundedText(result)), fresh=envelope.data;
            if(!envelope.success||!fresh||fresh.mode!==mode||typeof fresh.time!=='string'||!/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2} UTC$/.test(fresh.time))throw Error('unexpected snapshot');
            if(stopped||window.wpiNavigation?.leaving())return;
            if(mode==='fast')mergeFast(fresh);else mergeFull(fresh,mode);
            document.getElementById('wpi-infra-fast-time').textContent='Live compute sample: '+fresh.time;
            observed(fresh.sample);history();
            if(mode==='storage'){
                const radio=document.getElementById('wpi-infra-select-storage');if(radio){radio.checked=true;selected.value='storage';}
            }
            normalStatus();
        }catch(e){
            failed=true;pending=null;toggle.checked=false;
            if(!stopped)setStatus('Monitoring stopped · refresh manually',false);
        }finally{
            clearTimeout(timeout);request=null;
            if(!stopped&&!failed&&!document.hidden&&pending){const next=pending;pending=null;run(next);}
            else schedule();
        }
    }
    document.querySelectorAll('.wpi-infra-choice').forEach(r=>r.addEventListener('change',()=>{if(r.checked)selected.value=r.value;}));
    toggle.closest('label').hidden=false;picker.hidden=false;
    toggle.checked=form.dataset.liveDefault==='1';
    toggle.addEventListener('change',()=>{
        clear();normalStatus();
        if(toggle.checked&&!document.hidden&&!request)run(null);
        // An already in-flight request may finish; no subsequent request is scheduled.
    });
    const onVisibility=()=>{
        clear();normalStatus();
        if(!document.hidden&&!request){if(pending){const next=pending;pending=null;run(next);}else if(toggle.checked)run(null);}
    };
    const onHide=()=>{stopped=true;clear();pending=null;samples=[];if(request)request.abort();};
    const onShow=e=>{if(e.persisted){stopped=false;lastFull=null;samples=[];if(!request&&toggle.checked&&!document.hidden)run(null);}};
    document.addEventListener('visibilitychange',onVisibility);
    window.addEventListener('pagehide',onHide);
    window.addEventListener('pageshow',onShow);
    form.addEventListener('submit',e=>{
        e.preventDefault();
        const mode=e.submitter?.value==='storage'?'storage':'full';
        if(request){pending=mode;setStatus('Refresh queued · current request finishing',toggle.checked);}
        else run(mode);
    });
    const initial=document.getElementById('wpi-infra-snapshot');
    if(initial?.dataset.time)observed(initial.dataset);
    history();normalStatus();
    if(toggle.checked&&!document.hidden){if(lastFull===null)run(null);else schedule();}
    return ()=>{onHide();document.removeEventListener('visibilitychange',onVisibility);window.removeEventListener('pagehide',onHide);window.removeEventListener('pageshow',onShow);};
}
if(window.wpiNavigation)window.wpiNavigation.register('infrastructure',wpiInitInfrastructure);
else wpiInitInfrastructure();

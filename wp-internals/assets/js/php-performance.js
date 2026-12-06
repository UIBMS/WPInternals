/* POL-01: session-only, native SVG runtime graphs. No storage or background jobs. */
(function(){
    'use strict';
    function init(){
        const root=document.getElementById('wpi-php-performance'),dashboard=document.getElementById('wpi-dashboard');
        if(!root||!dashboard||!root.dataset.phpNonce||typeof fetch!=='function'||typeof AbortController!=='function')return;
        const start=root.querySelector('#wpi-php-start'),picker=root.querySelector('#wpi-php-interval'),state=root.querySelector('#wpi-php-state'),snapshot=root.querySelector('#wpi-php-snapshot');
        const label=root.querySelector('#wpi-php-interval-label'),help=root.querySelector('#wpi-php-duration-help'),apply=root.querySelector('#wpi-php-apply'),restore=root.querySelector('#wpi-php-default');
        const fields=['hours','minutes','seconds'].map(k=>root.querySelector('#wpi-php-duration-'+k));
        if(!start||!picker||!state||!snapshot||!label||!help||!apply||!restore||fields.some(f=>!f))return;
        const validInterval=v=>Number.isSafeInteger(v)&&v>=1&&v<=359999;
        const saved=validInterval(Number(root.dataset.interval))?Number(root.dataset.interval):30;
        let interval=saved;
        function durationText(v){
            const h=Math.floor(v/3600),m=Math.floor(v%3600/60),s=v%60;
            return [h?h+' h':'',m?m+' min':'',s||(!h&&!m)?s+' s':''].filter(Boolean).join(' ');
        }
        function showDuration(v){
            [Math.floor(v/3600),Math.floor(v%3600/60),v%60].forEach((n,i)=>fields[i].value=String(n).padStart(2,'0'));
        }
        function readDuration(){
            const nums=fields.map((f,i)=>/^[0-9]{1,2}$/.test(f.value)&&Number(f.value)<=[99,59,59][i]?Number(f.value):NaN);
            const v=nums[0]*3600+nums[1]*60+nums[2];
            return validInterval(v)?v:null;
        }
        function validate(){
            const v=readDuration();
            apply.disabled=running||disposed||v===null;
            help.textContent=v===null?'Enter a valid duration of at least 1 second.':v<5?'Very frequent refreshes may increase server load.':'Minimum 1 second · Maximum 99 h 59 min 59 s';
            return v;
        }
        function applyInterval(){
            if(running||disposed)return;
            const v=validate();if(v===null)return;
            interval=v;label.textContent=durationText(v);picker.open=false;picker.querySelector('summary').focus();
        }
        function resetDuration(){if(!running&&!disposed){showDuration(saved);validate();}}
        function onPicker(){if(picker.open){showDuration(interval);validate();}}
        function durationKey(e){if(e.key==='Enter'){e.preventDefault();applyInterval();}}
        let endpoint;
        try{endpoint=new URL(root.dataset.sampleUrl,location.href);}catch(_){return;}
        if(endpoint.origin!==location.origin||endpoint.username||endpoint.password||endpoint.hash||endpoint.pathname!==location.pathname||endpoint.searchParams.get('page')!=='wp-internals'||endpoint.searchParams.get('wpi_view')!=='runtime'||[...endpoint.searchParams.keys()].length!==2)return;
        const unavailable=root.dataset.phpUnavailable||'Not available',unmeasured=root.dataset.phpUnmeasured||'Not measured';
        const text=(node,value)=>{if(node)node.textContent=String(value);};
        const finite=v=>typeof v==='number'&&Number.isFinite(v)&&v>=0&&v<=Number.MAX_SAFE_INTEGER;
        const whole=v=>finite(v)&&Number.isSafeInteger(v);
        const ratio=(n,d)=>finite(n)&&finite(d)&&d>0?n/d*100:null;
        const fmt=(n,d=0)=>finite(n)?n.toLocaleString(undefined,{maximumFractionDigits:d}):'—';
        const mib=n=>fmt(n/1048576,1)+' MiB';
        const bytes=n=>finite(n)?mib(n):unavailable;
        const pct=n=>finite(n)?fmt(n,1)+'%':unavailable;
        const svgNS='http://www.w3.org/2000/svg';
        const node=(tag,attrs,content)=>{const n=document.createElementNS(svgNS,tag);Object.entries(attrs).forEach(([k,v])=>n.setAttribute(k,String(v)));if(content!==undefined)n.textContent=content;return n;};
        let running=false,disposed=false,request=null,timer=null,generation=0,history=[];
        const panel=k=>root.querySelector('[data-chart="'+k+'"]');
        const fact=(k,v)=>text(root.querySelector('[data-fact="'+k+'"] strong'),v);
        const headline=(k,v)=>text(panel(k)?.querySelector('.chart-headline'),v);
        function meter(k,value,detail){
            const m=root.querySelector('[data-meter="'+k+'"]'),arc=m.querySelector('.ring-value'),label=m.querySelector('.ring-text');
            label.replaceChildren();
            if(finite(value)){
                label.append(document.createTextNode(fmt(value,1)),node('tspan',{'font-size':12},'%'));
                arc.setAttribute('stroke-dasharray',(Math.min(100,value)*2*Math.PI*44/100).toFixed(3)+' '+(2*Math.PI*44).toFixed(3));
                arc.setAttribute('visibility','visible');
            }else{label.textContent='—';arc.setAttribute('visibility','hidden');}
            text(m.querySelector('.meter-value'),detail);
            text(m.querySelector('[data-meter-description]'),finite(value)?pct(value):unavailable);
        }
        // Never coerce null or missing values to zero. Counter continuity needs
        // the same opaque pool identity, a nondecreasing counter and valid time.
        function sample(raw,previous,seconds){
            if(!raw||typeof raw!=='object'||!finite(raw.time)||raw.time<1||raw.time>8640000000000)throw Error('sample time');
            const s={time:raw.time};
            ['active','idle','total','queue','accepted','memory','peak'].forEach(k=>{s[k]=whole(raw[k])?raw[k]:null;});
            ['elapsed','op_used','op_free','op_wasted','op_total','op_hits'].forEach(k=>{s[k]=finite(raw[k])?raw[k]:null;});
            s.limit=raw.limit===-1?-1:whole(raw.limit)?raw.limit:null;
            s.pool_token=typeof raw.pool_token==='string'&&/^[a-f0-9]{64}$/.test(raw.pool_token)?raw.pool_token:null;
            if(!(whole(s.active)&&whole(s.idle)&&whole(s.total)&&s.active+s.idle===s.total)){s.active=null;s.idle=null;s.total=null;}
            if(s.op_hits!==null&&s.op_hits>100)s.op_hits=null;
            if(!(finite(s.op_used)&&finite(s.op_free)&&finite(s.op_wasted)&&finite(s.op_total)&&s.op_total>0&&Math.abs(s.op_total-s.op_used-s.op_free-s.op_wasted)<1)){
                s.op_used=s.op_free=s.op_wasted=s.op_total=null;
            }
            if(s.memory!==null&&s.peak!==null&&s.peak<s.memory)s.peak=null;
            s.rate=null;
            const elapsed=previous?s.time-previous.time:0;
            s.gap=!!previous&&(elapsed<=0||elapsed>seconds*2+5);
            s.poolGap=!!previous&&(!s.pool_token||s.pool_token!==previous.pool_token);
            if(previous&&!s.gap&&!s.poolGap&&whole(previous.accepted)&&whole(s.accepted)&&s.accepted>=previous.accepted){
                const rate=(s.accepted-previous.accepted)/elapsed;
                if(finite(rate))s.rate=rate;
            }
            return s;
        }
        function donut(s){
            const p=panel('opcache'),d=p.querySelector('.donut'),used=d.querySelector('.donut-used'),waste=d.querySelector('.donut-waste'),label=d.querySelector('.ring-text');
            const occupied=s.op_total!==null?ratio(s.op_used+s.op_wasted,s.op_total):null;
            for(const k of ['used','wasted','free','total'])text(p.querySelector('[data-op="'+k+'"]'),bytes(s['op_'+k]));
            label.replaceChildren();
            if(occupied!==null){
                const c=2*Math.PI*43,u=s.op_used/s.op_total*c,w=s.op_wasted/s.op_total*c;
                used.setAttribute('stroke-dasharray',u+' '+c);waste.setAttribute('stroke-dasharray',w+' '+c);
                waste.setAttribute('stroke-dashoffset',-u);used.setAttribute('visibility','visible');waste.setAttribute('visibility','visible');
                label.append(document.createTextNode(fmt(occupied,1)),node('tspan',{'font-size':12},'%'));
            }else{label.textContent='—';used.setAttribute('visibility','hidden');waste.setAttribute('visibility','hidden');}
        }
        const series={
            workers:{keys:['active','total'],scale:1,kind:'area',floor:4,pool:true},
            execution:{keys:['elapsed'],scale:1,kind:'line',floor:4},
            connections:{keys:['rate'],scale:1,kind:'bar',floor:4,pool:true},
            queue:{keys:['queue'],scale:1,kind:'step',floor:4,pool:true},
            memory:{keys:['memory','peak'],scale:1048576,kind:'line',floor:4}
        };
        function value(s,k,scale){return finite(s[k])?s[k]/scale:null;}
        function renderChart(key){
            const cfg=series[key],p=panel(key),svg=p.querySelector('svg.chart'),body=p.querySelector('tbody');
            svg.replaceChildren();body.replaceChildren();
            const latest=history[history.length-1];
            const rows=history.map(s=>({s,values:cfg.keys.map(k=>value(s,k,cfg.scale))}));
            // Always retain accessible observed-value rows even for partial data.
            for(const r of rows){
                const tr=document.createElement('tr'),th=document.createElement('th');th.scope='row';
                th.textContent=new Date(r.s.time*1000).toISOString().slice(11,19)+' UTC';tr.append(th);
                r.values.forEach(v=>{const td=document.createElement('td');td.textContent=v===null?'—':fmt(v,1);tr.append(td);});body.append(tr);
            }
            const values=rows.flatMap(r=>r.values).filter(v=>v!==null);
            if(!values.length){
                svg.append(node('text',{x:304,y:105,'text-anchor':'middle',class:'axis'},latest?unavailable:unmeasured));return;
            }
            const max=Math.max(cfg.floor,...values),magnitude=Math.pow(10,Math.floor(Math.log10(max/4)));
            const step=Math.ceil(max/4/magnitude)*magnitude,top=step*4;
            const end=latest.time,begin=end-300,x=t=>43+(t-begin)/300*522,y=n=>167-n/top*153;
            for(let i=0;i<=4;i++){
                const v=i*step,yy=y(v);
                svg.append(node('line',{class:'gridline',x1:43,x2:565,y1:yy,y2:yy}),node('text',{class:'axis',x:34,y:yy+4,'text-anchor':'end'},fmt(v,1)));
            }
            for(let i=0;i<=5;i++)svg.append(node('text',{class:'axis',x:43+i*104.4,y:190,'text-anchor':i===0?'start':i===5?'end':'middle'},i===5?'Now':'-'+(5-i)+'m'));
            function segments(index){
                const all=[];let current=[];
                for(const r of rows){
                    const v=r.values[index];
                    if(v===null||r.s.gap||(cfg.pool&&r.s.poolGap)){if(current.length)all.push(current);current=[];}
                    if(v!==null)current.push([x(r.s.time),y(v)]);
                }
                if(current.length)all.push(current);return all;
            }
            function draw(index,klass,area){
                for(const points of segments(index)){
                    const [first,...rest]=points;let d='M'+first[0]+' '+first[1];
                    for(const q of rest)d+=cfg.kind==='step'?' H'+q[0]+' V'+q[1]:' L'+q[0]+' '+q[1];
                    if(area&&points.length>1){
                        const last=points[points.length-1];
                        svg.append(node('path',{class:area,d:d+' L'+last[0]+' 167 L'+first[0]+' 167 Z'}));
                    }
                    if(points.length>1)svg.append(node('path',{class:klass,d}));
                    const last=points[points.length-1];
                    svg.append(node('circle',{class:'dot '+klass,cx:last[0],cy:last[1],r:3}));
                }
            }
            if(cfg.kind==='bar'){
                const barWidth=Math.min(24,Math.max(3,522/Math.max(11,rows.length)*.62));
                for(const r of rows){const v=r.values[0];if(v!==null){const h=167-y(v),xx=x(r.s.time);svg.append(node('rect',{class:'bar',x:Math.min(565-barWidth,Math.max(43,xx-barWidth/2)),y:167-h,width:barWidth,height:h}));}}
            }else if(cfg.kind==='area'){draw(1,'line-secondary','area-secondary');draw(0,'line-primary','area-primary');}
            else if(cfg.kind==='step')draw(0,'line-queue','area-queue');
            else{if(cfg.keys.length>1)draw(1,'line-secondary');draw(0,'line-primary');}
        }
        function render(s){
            meter('workers',ratio(s.active,s.total),whole(s.active)&&whole(s.total)?fmt(s.active)+' / '+fmt(s.total)+' busy':unavailable);
            const memText=finite(s.memory)?bytes(s.memory)+(s.limit===-1?' · unlimited':finite(s.limit)&&s.limit>0?' / '+bytes(s.limit):' · limit unavailable'):unavailable;
            meter('memory',ratio(s.memory,s.limit),memText);
            const occupied=s.op_total!==null?s.op_used+s.op_wasted:null;
            meter('opcache',ratio(occupied,s.op_total),occupied!==null?bytes(occupied)+' / '+bytes(s.op_total):unavailable);
            fact('idle',s.idle===null?unavailable:fmt(s.idle));fact('queue',s.queue===null?unavailable:fmt(s.queue));
            fact('rate',s.rate===null?unavailable:fmt(s.rate,1));fact('elapsed',s.elapsed===null?unavailable:fmt(s.elapsed,1)+' ms');
            fact('peak',bytes(s.peak));fact('hits',pct(s.op_hits));
            headline('workers',s.active!==null?fmt(s.active)+' busy / '+fmt(s.idle)+' idle':'—');
            headline('execution',s.elapsed!==null?fmt(s.elapsed,1)+' ms':'—');
            headline('connections',s.rate!==null?fmt(s.rate,1)+' / s':'—');
            headline('queue',s.queue!==null?fmt(s.queue)+' waiting':'—');
            headline('memory',s.memory!==null?bytes(s.memory):'—');
            headline('opcache',s.op_hits!==null?pct(s.op_hits)+' hits':'—');
            donut(s);Object.keys(series).forEach(renderChart);
            snapshot.textContent=new Date(s.time*1000).toISOString().slice(0,19).replace('T',' ')+' UTC';
        }
        function controls(){
            start.textContent=running?(root.dataset.phpStop||'Stop monitoring'):(root.dataset.phpStart||'Start monitoring');
            start.setAttribute('aria-pressed',String(running));
            start.disabled=disposed||(!running&&request!==null);
            fields.forEach(f=>f.disabled=running||disposed);restore.disabled=running||disposed;validate();
        }
        function stop(message){
            running=false;generation++;clearTimeout(timer);timer=null;
            if(request)request.abort();
            text(state,message||'Monitoring stopped · last readings retained for this view.');
            controls();
        }
        async function poll(){
            if(!running||disposed||request||document.hidden||window.wpiNavigation?.leaving()){if(running)stop();return;}
            const own=generation,controller=new AbortController();request=controller;
            const seconds=interval;
            const timeout=setTimeout(()=>controller.abort(),10000);
            try{
                const r=await fetch(endpoint.href,{method:'POST',credentials:'same-origin',cache:'no-store',redirect:'error',signal:controller.signal,headers:{'X-WPI-PHP-Sample':'1','X-WPI-PHP-Nonce':root.dataset.phpNonce,'Accept':'application/json'}});
                if(!r.ok||!/^application\/json\b/i.test(r.headers.get('content-type')||''))throw Error('response');
                const size=Number(r.headers.get('content-length')||0);if(size>16384)throw Error('size');
                let raw='';
                if(r.body&&r.body.getReader){
                    const reader=r.body.getReader(),decoder=new TextDecoder();let length=0;
                    try{for(;;){const part=await reader.read();if(part.done)break;length+=part.value.length;if(length>16384){await reader.cancel();throw Error('size');}raw+=decoder.decode(part.value,{stream:true});}raw+=decoder.decode();}
                    finally{reader.releaseLock();}
                }else{raw=await r.text();if(raw.length>16384)throw Error('size');}
                const env=JSON.parse(raw);
                if(env?.success!==true||env.data?.version!==dashboard.dataset.wpiVersion)throw Error('version');
                if(own!==generation||!running||disposed||document.hidden)return;
                const prev=history[history.length-1],s=sample(env.data.sample,prev,seconds);
                if(prev&&s.time<=prev.time)history=[];
                history.push(s);history=history.filter(p=>p.time>=s.time-300).slice(-61);
                render(s);
                text(state,s.pool_token?'Monitoring · FPM pool and sampled admin request; no storage.':'Monitoring · FPM identity unavailable; pool rates may be unavailable.');
            }catch(_){if(own===generation&&running)stop('Sampling unavailable. Monitoring stopped; start again to retry.');}
            finally{clearTimeout(timeout);if(request===controller)request=null;controls();
                if(running&&own===generation&&!disposed)timer=setTimeout(poll,seconds*1000);}
        }
        function toggle(){
            if(running){stop();return;}
            if(disposed||request||document.hidden||window.wpiNavigation?.leaving())return;
            if(!validInterval(interval))interval=saved;
            picker.open=false;
            history=[];running=true;generation++;controls();text(state,'Collecting first runtime observation…');poll();
        }
        function hidden(){if(document.hidden&&running)stop('Monitoring stopped because this page is hidden.');}
        function leaving(){if(running)stop('Monitoring stopped.');}
        start.addEventListener('click',toggle);document.addEventListener('visibilitychange',hidden);window.addEventListener('pagehide',leaving);
        fields.forEach(f=>{f.addEventListener('input',validate);f.addEventListener('keydown',durationKey);});
        apply.addEventListener('click',applyInterval);restore.addEventListener('click',resetDuration);picker.addEventListener('toggle',onPicker);
        showDuration(saved);label.textContent=durationText(saved);controls();
        // Only a previously saved explicit opt-in permits automatic start.
        // Never start on a hidden page or after leaving; hiding stops the session.
        if(root.dataset.liveDefault==='1'&&!document.hidden)toggle();
        return ()=>{
            disposed=true;stop();start.removeEventListener('click',toggle);document.removeEventListener('visibilitychange',hidden);window.removeEventListener('pagehide',leaving);
            fields.forEach(f=>{f.removeEventListener('input',validate);f.removeEventListener('keydown',durationKey);});
            apply.removeEventListener('click',applyInterval);restore.removeEventListener('click',resetDuration);picker.removeEventListener('toggle',onPicker);history=[];
        };
    }
    if(window.wpiNavigation)window.wpiNavigation.register('php',init);
    else init();
})();

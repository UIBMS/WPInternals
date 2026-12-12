/* POL-05: bounded visible-page observations; no frontend code or storage. */
(function(){
    'use strict';
    function init(){
        const root=document.getElementById('wpi-db-monitor'),dashboard=document.getElementById('wpi-dashboard');
        if(!root||!dashboard||!root.dataset.databaseNonce||!window.fetch||!window.AbortController)return;
        const $=s=>root.querySelector(s),buttons=[...root.querySelectorAll('[data-db-metric]')];
        const start=$('[data-db-start]'),stop=$('[data-db-stop]'),state=$('[data-db-state]'),svg=$('[data-db-chart]');
        const endpoint=new URL(root.dataset.endpoint,location.href);
        if(endpoint.origin!==location.origin||!endpoint.pathname.endsWith('/wp-admin/admin.php')||
            endpoint.searchParams.get('page')!=='wp-internals'||endpoint.searchParams.get('wpi_view')!=='database'||
            [...endpoint.searchParams].length!==2||endpoint.hash||endpoint.username||endpoint.password)return;
        const label=$('[data-db-empty]').textContent;
        const ns='http://www.w3.org/2000/svg',int=v=>Number.isSafeInteger(v)&&v>=0;
        const num=v=>typeof v==='number'&&Number.isFinite(v)&&v>=0&&v<=Number.MAX_SAFE_INTEGER;
        const integerKeys=['questions','slow_queries','threads_connected','threads_running','innodb_buffer_pool_pages_total','innodb_buffer_pool_pages_free','innodb_buffer_pool_read_requests','innodb_buffer_pool_reads','innodb_row_lock_current_waits','innodb_row_lock_waits','created_tmp_tables','created_tmp_disk_tables','aborted_connects','innodb_data_read','innodb_data_written','uptime','uptime_since_flush_status'];
        let timer=null,request=null,enabled=false,disposed=false,generation=0,previous=null,history=[],limits={},selected='latency',nextAt=0;
        function checked(s){
            if(!s||!['observed','partial','unsupported','unavailable'].includes(s.state)||!num(s.time)||s.time<=0||s.time>253402300799)throw Error('sample');
            const out={state:s.state,time:s.time,status:{},limits:{}};
            if(num(s.latency_ms))out.latency_ms=s.latency_ms;
            for(const k of integerKeys)if(int(s.status?.[k]))out.status[k]=s.status[k];
            for(const k of ['max_connections','innodb_buffer_pool_size','long_query_time'])if(num(s.limits?.[k]))out.limits[k]=s.limits[k];
            if(typeof s.server_token==='string'&&/^[a-f0-9]{64}$/.test(s.server_token))out.token=s.server_token;
            return out;
        }
        function comparable(a,b){
            if(!a||!a.token||a.token!==b.token)return false;
            const elapsed=b.time-a.time;
            if(elapsed<1||elapsed>60)return false;
            for(const key of ['uptime','uptime_since_flush_status']){
                const x=a.status[key],y=b.status[key];
                if(!int(x)||!int(y)||y<x||Math.abs(y-x-elapsed)>3)return false;
            }
            return true;
        }
        function values(s){
            const r=s.status,p=previous?.status,ok=comparable(previous,s),dt=ok?s.time-previous.time:0;
            const delta=k=>ok&&int(p[k])&&int(r[k])&&r[k]>=p[k]?r[k]-p[k]:null;
            const rate=(k,m=1)=>{const d=delta(k);return d===null?null:d/dt*m;};
            const logical=delta('innodb_buffer_pool_read_requests'),miss=delta('innodb_buffer_pool_reads');
            const total=r.innodb_buffer_pool_pages_total,free=r.innodb_buffer_pool_pages_free;
            return {latency:s.latency_ms??null,activity:rate('questions'),connections:r.threads_connected??null,running:r.threads_running??null,
                slow:rate('slow_queries',60),buffer:int(total)&&total>0&&int(free)&&free<=total?100*(total-free)/total:null,
                hits:logical>0&&miss!==null&&miss<=logical?100*(logical-miss)/logical:null,locks:r.innodb_row_lock_current_waits??null,
                lock_rate:rate('innodb_row_lock_waits',60),temporary:rate('created_tmp_tables',60),disk_temp:rate('created_tmp_disk_tables',60),
                errors:rate('aborted_connects',60),read:rate('innodb_data_read'),write:rate('innodb_data_written')};
        }
        function fmt(v,unit=''){
            if(!num(v))return '—';
            const places=unit==='ms'?3:unit==='%'?1:unit?2:0;
            return new Intl.NumberFormat(undefined,{maximumFractionDigits:places}).format(v)+(unit?' '+unit:'');
        }
        function el(tag,attrs={},text){
            const n=document.createElementNS(ns,tag);
            for(const [k,v] of Object.entries(attrs))n.setAttribute(k,String(v));
            if(text!==undefined)n.textContent=text;return n;
        }
        function clock(t){return new Date(t*1000).toISOString().slice(11,19);}
        function render(){
            const btn=buttons.find(b=>b.dataset.dbMetric===selected),unit=btn.dataset.unit;
            const last=history[history.length-1],v=last?.values[selected]??null;
            for(const b of buttons){
                b.setAttribute('aria-pressed',String(b===btn));
                b.querySelector('[data-db-value]').textContent=fmt(last?.values[b.dataset.dbMetric],b.dataset.unit);
            }
            $('[data-db-title]').textContent=btn.querySelector('span').textContent;
            $('[data-db-scope]').textContent=btn.dataset.scope;
            $('[data-db-current]').textContent=fmt(v,unit);
            $('[data-db-explanation]').textContent=btn.dataset.explanation;
            const valid=history.map(x=>x.values[selected]).filter(num);
            $('[data-db-min]').textContent=fmt(valid.length?Math.min(...valid):null,unit);
            $('[data-db-max]').textContent=fmt(valid.length?Math.max(...valid):null,unit);
            $('[data-db-count]').textContent=String(valid.length);
            for(const n of root.querySelectorAll('[data-db-limit]')){
                const k=n.dataset.dbLimit;
                n.textContent=fmt(limits[k],k==='innodb_buffer_pool_size'?'B':k==='long_query_time'?'s':'');
            }
            svg.replaceChildren();
            if(!valid.length)svg.append(el('text',{x:320,y:112,'text-anchor':'middle'},label));
            else{
                const top=Math.max(unit==='%'?100:0.001,...valid),first=history[0].time,end=Math.max(first+1,last.time);
                for(let i=0;i<=4;i++){
                    const y=16+i*45;
                    svg.append(el('line',{x1:80,y1:y,x2:628,y2:y,class:'wpi-db-axis'}),el('text',{x:74,y:y+4,'text-anchor':'end',class:'wpi-db-axis-text'},new Intl.NumberFormat(undefined,{notation:'compact',maximumFractionDigits:3}).format(top*(1-i/4))));
                }
                let segment=[],lastTime=null;
                const flush=()=>{if(segment.length>1)svg.append(el('polyline',{points:segment.map(a=>a.join(',')).join(' '),class:'wpi-db-line'}));segment=[];};
                for(const row of history){
                    const value=row.values[selected];
                    if(!num(value)){flush();lastTime=null;continue;}
                    if(lastTime!==null&&(row.time-lastTime>30||row.time<=lastTime))flush();
                    const x=80+548*(row.time-first)/(end-first),y=196-180*value/top;
                    segment.push([x,y]);svg.append(el('circle',{cx:x,cy:y,r:3,class:'wpi-db-dot'}));lastTime=row.time;
                }
                flush();
                svg.append(el('text',{x:80,y:218,class:'wpi-db-axis-text'},clock(first)),el('text',{x:628,y:218,'text-anchor':'end',class:'wpi-db-axis-text'},clock(last.time)+' UTC'));
            }
            const rows=$('[data-db-rows]');rows.replaceChildren();
            for(const row of [...history].reverse()){
                const tr=document.createElement('tr');
                for(const value of [clock(row.time),fmt(row.values[selected],unit)]){const td=document.createElement('td');td.textContent=value;tr.append(td);}
                rows.append(tr);
            }
        }
        function status(key,time){time=time||history[history.length-1]?.time;state.textContent=state.dataset[key]+(time?' · '+new Date(time*1000).toISOString().slice(0,19).replace('T',' ')+' UTC':'');}
        function controls(){start.disabled=enabled||!!request;stop.disabled=!enabled;}
        function active(){return enabled&&!disposed&&!document.hidden&&!window.wpiNavigation?.leaving()&&root.isConnected;}
        function halt(key){
            enabled=false;generation++;clearTimeout(timer);timer=null;previous=null;
            if(request)request.abort();status(key);controls();
        }
        async function bounded(response){
            if(!response.ok||!/^application\/json\b/i.test(response.headers.get('content-type')||''))throw Error('response');
            const max=32768;if(Number(response.headers.get('content-length')||0)>max)throw Error('size');
            if(!response.body?.getReader){const text=await response.text();if(text.length>max)throw Error('size');return JSON.parse(text);}
            const reader=response.body.getReader(),decoder=new TextDecoder();let text='',size=0;
            try{for(;;){const part=await reader.read();if(part.done)break;size+=part.value.length;if(size>max){await reader.cancel();throw Error('size');}text+=decoder.decode(part.value,{stream:true});}text+=decoder.decode();}
            finally{reader.releaseLock();}
            return JSON.parse(text);
        }
        function schedule(){
            clearTimeout(timer);timer=null;
            if(!enabled||disposed||document.hidden||request||!root.isConnected)return;
            timer=setTimeout(poll,Math.max(0,nextAt-performance.now(),window.wpiNavigation?.leaving()?1000:0));
        }
        async function poll(){
            timer=null;if(!active()){schedule();return;}if(request)return;
            const own=generation,controller=new AbortController();request=controller;controls();
            const timeout=setTimeout(()=>controller.abort(),10000);
            nextAt=performance.now()+10000;
            try{
                const env=await bounded(await fetch(endpoint.href,{method:'POST',credentials:'same-origin',cache:'no-store',redirect:'error',signal:controller.signal,headers:{'X-WPI-Database-Observation':'1','X-WPI-Database-Nonce':root.dataset.databaseNonce,'Accept':'application/json'}}));
                if(env?.success!==true||env.data?.version!==dashboard.dataset.wpiVersion)throw Error('envelope');
                const s=checked(env.data.sample);
                if(own!==generation||!active())return;
                if(s.state==='unsupported'||s.state==='unavailable'){halt(s.state);return;}
                if(previous&&s.time<=previous.time){history=[];previous=null;}
                history.push({time:s.time,values:values(s)});
                history=history.filter(x=>x.time>=s.time-600).slice(-60);
                limits=s.limits;previous=s;render();status(s.state,s.time);
            }catch(_){if(own===generation&&active())halt('unavailable');}
            finally{clearTimeout(timeout);if(request===controller)request=null;controls();schedule();}
        }
        function begin(){if(enabled||request||disposed)return;enabled=true;previous=null;history=[];limits={};render();status('running');controls();schedule();}
        function stopClick(){halt('stopped');}
        function visibility(){
            if(!enabled)return;
            if(document.hidden){generation++;clearTimeout(timer);timer=null;previous=null;if(request)request.abort();status('paused');}
            else{status('running');schedule();}
        }
        function leave(){halt('stopped');}
        function choose(e){const btn=e.target.closest('[data-db-metric]');if(btn&&root.contains(btn)){selected=btn.dataset.dbMetric;render();}}
        $('[data-db-start]').parentElement.hidden=false;
        for(const b of buttons)b.disabled=false;
        start.addEventListener('click',begin);stop.addEventListener('click',stopClick);
        $('.wpi-db-metrics').addEventListener('click',choose);
        document.addEventListener('visibilitychange',visibility);window.addEventListener('pagehide',leave);
        render();
        return ()=>{disposed=true;halt('stopped');start.removeEventListener('click',begin);stop.removeEventListener('click',stopClick);$('.wpi-db-metrics').removeEventListener('click',choose);document.removeEventListener('visibilitychange',visibility);window.removeEventListener('pagehide',leave);history=[];limits={};};
    }
    if(window.wpiNavigation)window.wpiNavigation.register('database',init);else init();
})();

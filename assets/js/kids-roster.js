/* Read-only, same-origin roster refresh. Never persist child data. */
(function () {
    'use strict';
    function mount() {
        var root=document.getElementById('kids-roster-live');
        if (!root) return;
        var content=document.getElementById('kids-roster-content');
        var status=document.getElementById('kids-roster-status');
        var refresh=document.getElementById('kids-roster-refresh');
        var session=document.getElementById('kids-roster-session');
        var classSelect=document.getElementById('kids-roster-class');
        var controller=null, timer=null;
        function clear(message) {
            content.replaceChildren();
            status.textContent=message;
        }
        function stop() {
            clearTimeout(timer);
            if (controller) { controller.abort(); controller=null; }
        }
        async function load() {
            if (document.hidden || controller) return;
            clearTimeout(timer);
            var current=new AbortController();
            controller=current;
            var deadline=setTimeout(function(){current.abort();},10000);
            refresh.disabled=true;
            try {
                var url=new URL(root.dataset.url,window.location.href);
                if (url.origin!==window.location.origin) throw Error('origin');
                var body=new URLSearchParams({action:'surfside_kids_roster',nonce:root.dataset.nonce,session_id:root.dataset.session,class_id:root.dataset.class});
                var response=await fetch(url.href,{method:'POST',credentials:'same-origin',cache:'no-store',body:body,signal:current.signal});
                if (!response.ok) throw Error('status');
                var result=await response.json();
                if (!result.success || typeof result.data?.html!=='string') throw Error('response');
                if (controller!==current || document.hidden) return;
                content.innerHTML=result.data.html;
                status.textContent='Live · refreshes every 15 seconds while visible.';
            } catch (_) {
                if (controller===current && !document.hidden) clear('Attendance refresh failed. Roster hidden until a fresh read succeeds.');
            } finally {
                clearTimeout(deadline);
                if (controller===current) {
                    controller=null;
                    refresh.disabled=false;
                    if (!document.hidden) timer=setTimeout(load,15000);
                }
            }
        }
        refresh.addEventListener('click',load);
        session.addEventListener('change',function(){classSelect.value='all';});
        document.addEventListener('visibilitychange',function(){
            if (document.hidden) { stop(); clear('Roster hidden while away.'); }
            else { refresh.disabled=false; load(); }
        });
        window.addEventListener('pagehide',function(){stop();clear('Roster hidden while away.');});
        window.addEventListener('pageshow',function(event){if(event.persisted){refresh.disabled=false;load();}});
        if (document.hidden) clear('Roster hidden while away.');
        else timer=setTimeout(load,15000);
    }
    if(document.readyState==='loading') document.addEventListener('DOMContentLoaded',mount);
    else mount();
}());

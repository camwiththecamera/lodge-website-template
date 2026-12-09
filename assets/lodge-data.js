// Renders lodge-managed data files maintained through the lodge portal:
//   assets/lodge-events.json    public lodge events, into #lodge-events
//   assets/announcements.json   announcements, into #announcements
//
// Either container may be present on a page; each renders only when its
// element exists. Lodge events show only public-audience entries dated
// today or later, soonest first. Announcements show until their expiry
// date (an item with no expiry date stays up). All text from the data
// files is escaped before it reaches the page. If a data file is
// missing or cannot be loaded, the containers simply stay empty and
// the rest of the page is unaffected.
(function(){
  var eventsBox = document.getElementById('lodge-events');
  var announceBox = document.getElementById('announcements');
  if(!eventsBox && !announceBox) return;
  var scriptSrc = (document.currentScript && document.currentScript.src) || '';
  var rootUrl = scriptSrc.replace(/assets\/lodge-data\.js(?:[?#].*)?$/, '') || new URL('./', document.baseURI).href;

  function esc(s){
    return String(s == null ? '' : s).replace(/[&<>"']/g, function(ch){
      return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[ch];
    });
  }
  function todayIso(){
    var n = new Date();
    function pad(x){ return (x < 10 ? '0' : '') + x; }
    return n.getFullYear() + '-' + pad(n.getMonth() + 1) + '-' + pad(n.getDate());
  }
  function fmtDate(iso){
    var p = String(iso || '').split('-');
    if(p.length !== 3) return esc(iso);
    var d = new Date(Number(p[0]), Number(p[1]) - 1, Number(p[2]));
    return d.toLocaleDateString('en-US', {weekday:'long', month:'long', day:'numeric', year:'numeric'});
  }
  function loadJson(name){
    return fetch(new URL('assets/' + name, rootUrl)).then(function(r){
      if(!r.ok) throw new Error('load failed');
      return r.json();
    });
  }

  if(eventsBox){
    loadJson('lodge-events.json').then(function(data){
      var today = todayIso();
      var events = (data && Array.isArray(data.events) ? data.events : []).filter(function(ev){
        return ev && ev.audience === 'public' && ev.date && String(ev.date) >= today;
      });
      events.sort(function(a, b){
        if(String(a.date) !== String(b.date)) return String(a.date) < String(b.date) ? -1 : 1;
        return String(a.title || '') < String(b.title || '') ? -1 : 1;
      });
      if(!events.length) return;
      eventsBox.innerHTML = events.map(function(ev){
        var html = '<div class="card"><h2>' + esc(ev.title) + '</h2>';
        html += '<p><strong>' + fmtDate(ev.date) + '</strong>';
        if(ev.time) html += '<br>' + esc(ev.time);
        html += '</p>';
        if(ev.description) html += '<p>' + esc(ev.description) + '</p>';
        html += '</div>';
        return html;
      }).join('');
    }).catch(function(){ /* data file unavailable: leave the section empty */ });
  }

  if(announceBox){
    loadJson('announcements.json').then(function(data){
      var today = todayIso();
      var items = (data && Array.isArray(data.items) ? data.items : []).filter(function(it){
        return it && (!it.expires || String(it.expires) >= today);
      });
      if(!items.length) return;
      announceBox.innerHTML = items.map(function(it){
        var html = '<div class="card">';
        if(it.title) html += '<h2>' + esc(it.title) + '</h2>';
        if(it.body) html += '<p>' + esc(it.body) + '</p>';
        html += '</div>';
        return html;
      }).join('');
    }).catch(function(){ /* data file unavailable: leave the section empty */ });
  }
})();

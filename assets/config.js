// Loads site.config.json (single edit point) and fills [data-config] elements.
//
// Path values in site.config.json are SITE-ROOT-RELATIVE (e.g. "assets/…",
// "members/library/…"). This script finds the site root from its own URL
// (it lives at <root>/assets/config.js), fetches the config from that root,
// and resolves every relative config value against the root before applying
// it — so pages at any depth (including members/index.html) bind correctly.
// Fallback values written in the HTML are page-relative, so they also work
// with JavaScript off.
//
// Binding mechanisms:
//   [data-config]       element value from config: sets href+text on <a> (text only
//                       if empty), src on <img>, textContent on anything else.
//   [data-config-href]  sets href only (link text untouched).
//   [data-config-text]  sets textContent only (href untouched) — e.g. a link whose
//                       visible text is itself the config value (email placeholder).
//   [data-config-src]   sets src only — e.g. seal <img> elements bound to seals.*.
//   [data-config-webcal] sets href to the webcal:// form of the resolved config
//                       value — e.g. the District 3 calendar subscribe button
//                       bound to districtCalendar.ics: the phone's calendar app
//                       subscribes to the same .ics file over webcal instead of
//                       downloading it once over https.
(async function(){
  try{
    const scriptSrc = (document.currentScript && document.currentScript.src) || '';
    const rootUrl = scriptSrc.replace(/assets\/config\.js(?:[?#].*)?$/, '') || new URL('./', document.baseURI).href;
    const r = await fetch(new URL('site.config.json', rootUrl)); if(!r.ok) return;
    const c = await r.json(); window.SITE_CONFIG = c;
    const get = path => path.split('.').reduce((o,k)=> (o&&o[k]!==undefined)?o[k]:undefined, c);
    const gaId = get('analytics.measurementId');
    if(gaId && !/\/members\//.test(location.pathname)){
      const gaScript = document.createElement('script');
      gaScript.async = true;
      gaScript.src = 'https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(gaId);
      document.head.appendChild(gaScript);
      window.dataLayer = window.dataLayer || [];
      window.gtag = function(){ window.dataLayer.push(arguments); };
      window.gtag('js', new Date());
      window.gtag('config', gaId);
    }
    const resolve = v => {
      if(typeof v!=='string' || !v || v.charAt(0)==='[') return v; // placeholders pass through
      if(/^(?:[a-z][a-z0-9+.-]*:|\/|#)/i.test(v)) return v;          // absolute URL / root path / anchor
      return new URL(v, rootUrl).href;                               // root-relative config path
    };
    document.querySelectorAll('[data-config]').forEach(el=>{
      const v = get(el.getAttribute('data-config'));
      if(v===undefined) return;
      if(el.tagName==='A'){ el.href = resolve(v); if(!el.textContent.trim()) el.textContent = v; }
      else if(el.tagName==='IMG'){ el.src = resolve(v); }
      else el.textContent = String(v);
    });
    document.querySelectorAll('[data-config-href]').forEach(el=>{
      const v = get(el.getAttribute('data-config-href'));
      if(v) el.href = resolve(v);
    });
    document.querySelectorAll('[data-config-text]').forEach(el=>{
      const v = get(el.getAttribute('data-config-text'));
      if(v!==undefined) el.textContent = String(v);
    });
    // The stock seal files are 1024px masters (~1.8 MB each) kept for print and
    // social previews; on-page seals display at 96-140px, so the stock seals are
    // swapped for their 280px (2x) copies. A custom image set in the config is
    // used exactly as given.
    const pageSeal = v => typeof v==='string'
      ? v.replace(/(^|\/)(assets\/omega-seal-(?:cream|gold|navy))-transparent\.png$/, '$1$2-280.png')
      : v;
    document.querySelectorAll('[data-config-src]').forEach(el=>{
      const v = get(el.getAttribute('data-config-src'));
      if(v) el.src = resolve(pageSeal(v));
    });
    document.querySelectorAll('[data-config-webcal]').forEach(el=>{
      const v = get(el.getAttribute('data-config-webcal'));
      if(v) el.href = resolve(v).replace(/^https?:\/\//i, 'webcal://');
    });
    // Brother testimonial videos ("What Brothers Say" on index.html):
    // c.testimonialVideos is a LIST, unlike the scalar bindings above.
    // Each entry: { name, prompt, source, poster (optional) } — see README.md.
    // source is a YouTube embed URL (rendered as an <iframe>) or a self-hosted
    // MP4/WebM path (root-relative, rendered as a <video>). An empty or missing
    // list leaves the section's written empty state exactly as authored.
    const vbox = document.getElementById('brother-videos');
    if(vbox && Array.isArray(c.testimonialVideos)){
      const list = c.testimonialVideos.filter(v=>v && v.source);
      if(list.length){
        const empty = document.getElementById('brother-videos-empty');
        if(empty) empty.hidden = true;
        list.forEach(v=>{
          const card = document.createElement('div'); card.className = 'card';
          const h = document.createElement('h3');
          h.textContent = v.prompt ? String(v.prompt) : 'A brother\u2019s story';
          card.appendChild(h);
          let media;
          if(/youtube\.com\/embed\//.test(String(v.source))){
            media = document.createElement('iframe');
            media.src = String(v.source);
            media.setAttribute('width','100%'); media.setAttribute('height','315');
            media.setAttribute('loading','lazy'); media.setAttribute('allowfullscreen','');
            media.title = h.textContent + (v.name ? ' \u2014 ' + String(v.name) : '');
          }else{
            media = document.createElement('video');
            media.controls = true; media.preload = 'none';
            media.setAttribute('width','100%');
            media.src = resolve(String(v.source));
            if(v.poster) media.poster = resolve(String(v.poster));
          }
          card.appendChild(media);
          if(v.name){ const p = document.createElement('p'); p.textContent = String(v.name); card.appendChild(p); }
          vbox.appendChild(card);
        });
      }
    }
    if(c.colors){ const s=document.documentElement.style;
      s.setProperty('--navy',c.colors.navy); s.setProperty('--gold',c.colors.gold);
      s.setProperty('--cream',c.colors.cream); s.setProperty('--black',c.colors.black); }
  }catch(e){ /* static fallback text in HTML remains visible */ }
})();

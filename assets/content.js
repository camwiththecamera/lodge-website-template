// Applies the lodge's edited page wording from assets/content.json,
// which the portal's Pages editor maintains. Elements opt in with a
// data-content="key" attribute; the homepage photo opts in with
// data-content-img="home.photo". Every element keeps its built-in
// text (or image) whenever the file is missing, a key is absent, or a
// value is empty, so the pages read exactly as built until an officer
// edits them. Values are plain text: they are escaped here, and line
// breaks become <br>.
(function(){
  var targets = document.querySelectorAll('[data-content]');
  var imgTargets = document.querySelectorAll('[data-content-img]');
  if(!targets.length && !imgTargets.length) return;
  var scriptSrc = (document.currentScript && document.currentScript.src) || '';
  var rootUrl = scriptSrc.replace(/assets\/content\.js(?:[?#].*)?$/, '') || new URL('./', document.baseURI).href;

  function esc(s){
    return String(s == null ? '' : s).replace(/[&<>"']/g, function(ch){
      return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[ch];
    });
  }

  fetch(new URL('assets/content.json', rootUrl), {cache: 'no-store'}).then(function(r){
    if(!r.ok) throw new Error('load failed');
    return r.json();
  }).then(function(data){
    var blocks = (data && data.blocks) || {};
    for(var i = 0; i < targets.length; i++){
      var key = targets[i].getAttribute('data-content');
      var value = blocks[key];
      if(typeof value === 'string' && value !== ''){
        targets[i].innerHTML = value.split('\n').map(esc).join('<br>');
      }
    }
    var photo = data && data.heroPhoto;
    if(typeof photo === 'string' && photo !== ''){
      for(var j = 0; j < imgTargets.length; j++){
        if(imgTargets[j].getAttribute('data-content-img') === 'home.photo'){
          imgTargets[j].src = new URL('assets/' + photo, rootUrl).href;
        }
      }
    }
  }).catch(function(){ /* no edited wording: the built-in text stands */ });
})();

(function(){
  if(typeof window.MCC_SCAN !== 'object') return;

  var endpoint = MCC_SCAN.endpoint;
  var nonce = MCC_SCAN.nonce;
  var intervalMs = parseInt(MCC_SCAN.intervalMs, 10) || 3000;

  function cookieNames(){
    var out = [];
    var seen = {};
    document.cookie.split(';').forEach(function(p){
      var s = p.trim();
      if(!s) return;
      var eq = s.indexOf('=');
      var n = (eq === -1 ? s : s.slice(0, eq)).trim();
      if(!n || seen[n]) return;
      seen[n] = true;
      out.push(n);
    });
    return out;
  }

  var lastSent = '';
  function tick(){
    try{
      var names = cookieNames().sort();
      var payload = JSON.stringify(names);
      if(payload === lastSent) return;
      lastSent = payload;

      fetch(endpoint, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/json',
          'X-WP-Nonce': nonce
        },
        body: JSON.stringify({cookies: names})
      }).catch(function(){});
    }catch(e){}
  }

  setInterval(tick, intervalMs);
  tick();
})();
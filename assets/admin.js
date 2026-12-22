(function(){
  // Keep admin JS tiny. Confirm destructive actions.
  document.addEventListener('click', function(e){
    var t = e.target;
    if(!t) return;
    if(t.matches && t.matches('input.delete, button.delete')){
      if(!confirm('¿Seguro? Esto borrará el listado de cookies detectadas.')) e.preventDefault();
    }
  }, true);

  function cookieNames(){
    var names = {};
    (document.cookie || '').split(';').forEach(function(p){
      var s = (p || '').trim();
      if(!s) return;
      var eq = s.indexOf('=');
      var n = (eq === -1 ? s : s.slice(0, eq)).trim();
      if(n) names[n] = true;
    });
    return Object.keys(names);
  }

  async function importBrowserCookies(){
    if(typeof MCC_ADMIN !== 'object' || !MCC_ADMIN.restEndpoint || !MCC_ADMIN.restNonce){
      alert('No se pudo inicializar el importador.');
      return;
    }

    var list = cookieNames();
    if(!list.length){
      alert('No se han encontrado cookies en este navegador.');
      return;
    }

    try{
      var res = await fetch(MCC_ADMIN.restEndpoint, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-WP-Nonce': MCC_ADMIN.restNonce
        },
        credentials: 'same-origin',
        body: JSON.stringify({ cookies: list })
      });
      var json = await res.json();
      if(json && json.ok){
        alert('Cookies importadas: ' + (json.saved || 0) + '. Recarga esta página para verlas en la tabla.');
      }else{
        alert('No se pudieron importar cookies.');
      }
    }catch(err){
      alert('Error al importar cookies.');
    }
  }

  document.addEventListener('DOMContentLoaded', function(){
    var btn = document.getElementById('mcc-import-browser-cookies');
    if(!btn) return;
    btn.addEventListener('click', function(){
      importBrowserCookies();
    });
  });
})();
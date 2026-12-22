(function(){
  function qs(sel, root){ return (root || document).querySelector(sel); }
  function qsa(sel, root){ return Array.prototype.slice.call((root || document).querySelectorAll(sel)); }

  function getCookie(name){
    var parts = document.cookie.split(';');
    for(var i=0;i<parts.length;i++){
      var p = parts[i].trim();
      if(!p) continue;
      if(p.indexOf(name + '=') === 0) return decodeURIComponent(p.substring(name.length + 1));
    }
    return '';
  }

  function lsGet(key){
    try{ return localStorage.getItem(key) || ''; }catch(e){ return ''; }
  }

  function lsSet(key, value){
    try{ localStorage.setItem(key, value); }catch(e){}
  }

  function lsDel(key){
    try{ localStorage.removeItem(key); }catch(e){}
  }

  function setCookie(name, value, days, domain){
    var d = new Date();
    d.setTime(d.getTime() + (days*24*60*60*1000));
    var expires = 'expires=' + d.toUTCString();
    var secure = location.protocol === 'https:' ? '; Secure' : '';
    var dom = (domain && typeof domain === 'string') ? ('; domain=' + domain) : '';
    document.cookie = name + '=' + encodeURIComponent(value) + '; ' + expires + '; path=/; SameSite=Lax' + dom + secure;
  }

  function delCookie(name, domain, path){
    var secure = location.protocol === 'https:' ? '; Secure' : '';
    var dom = (domain && typeof domain === 'string') ? ('; domain=' + domain) : '';
    var p = (path && typeof path === 'string') ? path : '/';
    if(p.charAt(0) !== '/') p = '/' + p;
    document.cookie = name + '=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=' + p + '; SameSite=Lax' + dom + secure;
  }

  function isLikelyIp(host){
    return /^\d{1,3}(\.\d{1,3}){3}$/.test(host);
  }

  function guessBaseDomain(host){
    if(!host) return '';
    host = String(host).toLowerCase();
    if(host === 'localhost' || isLikelyIp(host)) return '';
    var parts = host.split('.').filter(Boolean);
    if(parts.length < 2) return '';
    // Naive base domain: last 2 labels.
    return '.' + parts.slice(-2).join('.');
  }

  function setCookieAllDomains(name, value, days, forcedDomain){
    // Always set a host-only cookie.
    setCookie(name, value, days);

    // Best-effort: also set on base domain to survive www/non-www switches.
    var base = forcedDomain || guessBaseDomain(location.hostname);
    if(base){
      setCookie(name, value, days, base);
    }
  }

  function delCookieAllDomains(name, forcedDomain, path){
    delCookie(name, null, path);
    var base = forcedDomain || guessBaseDomain(location.hostname);
    if(base){
      delCookie(name, base, path);
    }
    if(forcedDomain && typeof forcedDomain === 'string'){
      delCookie(name, forcedDomain, path);
    }
  }

  function parseConsent(raw){
    var out = {v:1,t:0,necessary:true,preferences:false,analytics:false,marketing:false};
    if(!raw) return out;
    var parts = raw.split('|');
    for(var i=0;i<parts.length;i++){
      var p = parts[i].trim();
      if(!p || p === 'v1') continue;
      var eq = p.indexOf('=');
      if(eq === -1) continue;
      var k = p.slice(0, eq).trim();
      var v = p.slice(eq+1).trim();
      if(k === 't') out.t = parseInt(v,10) || 0;
      if(k === 'necessary') out.necessary = v === '1';
      if(k === 'preferences') out.preferences = v === '1';
      if(k === 'analytics') out.analytics = v === '1';
      if(k === 'marketing') out.marketing = v === '1';
    }
    out.necessary = true;
    return out;
  }

  function buildConsentValue(consent){
    var t = Math.floor(Date.now()/1000);
    return 'v1|t=' + t +
      '|necessary=1' +
      '|preferences=' + (consent.preferences ? '1' : '0') +
      '|analytics=' + (consent.analytics ? '1' : '0') +
      '|marketing=' + (consent.marketing ? '1' : '0');
  }

  function monthsToDays(m){
    var n = parseInt(m,10);
    if(!n || n < 1) n = 12;
    if(n > 24) n = 24;
    return n * 31;
  }

  function isExpired(consent, validMonths){
    if(!consent || !consent.t) return true;
    var maxAge = monthsToDays(validMonths) * 24 * 60 * 60;
    var age = Math.floor(Date.now()/1000) - consent.t;
    return age > maxAge;
  }

  function groupCookiesByCategory(cookies){
    var groups = {};
    (cookies || []).forEach(function(c){
      var cat = (c.category || 'unclassified');
      if(!groups[cat]) groups[cat] = [];
      groups[cat].push(c);
    });
    return groups;
  }

  function activeCookieNames(){
    var names = {};
    document.cookie.split(';').forEach(function(p){
      var s = p.trim();
      if(!s) return;
      var eq = s.indexOf('=');
      var n = (eq === -1 ? s : s.slice(0, eq)).trim();
      if(n) names[n] = true;
    });
    return names;
  }

  function decodeAttrs(b64){
    if(!b64) return {};
    try{
      var json = atob(b64);
      return JSON.parse(json) || {};
    }catch(e){
      return {};
    }
  }

  function unblockByConsent(consent){
    if(!consent) return;

    var allowed = {
      preferences: !!consent.preferences,
      analytics: !!consent.analytics,
      marketing: !!consent.marketing
    };

    qsa('script[type="text/plain"][data-mcc-src][data-mcc-category]').forEach(function(ph){
      var cat = ph.getAttribute('data-mcc-category') || '';
      if(!allowed[cat]) return;
      var src = ph.getAttribute('data-mcc-src');
      if(!src) return;
      var attrs = decodeAttrs(ph.getAttribute('data-mcc-attrs'));

      var s = document.createElement('script');
      s.src = src;

      Object.keys(attrs || {}).forEach(function(k){
        if(k === 'src' || k === 'type') return;
        var v = attrs[k];
        try{
          if(v === true) s.setAttribute(k, k);
          else s.setAttribute(k, String(v));
        }catch(e){}
      });

      ph.parentNode.insertBefore(s, ph);
      ph.parentNode.removeChild(ph);
    });

    qsa('iframe[data-mcc-src][data-mcc-category]').forEach(function(ph){
      var cat = ph.getAttribute('data-mcc-category') || '';
      if(!allowed[cat]) return;
      var src = ph.getAttribute('data-mcc-src');
      if(!src) return;
      var attrs = decodeAttrs(ph.getAttribute('data-mcc-attrs'));

      var f = document.createElement('iframe');
      f.src = src;

      Object.keys(attrs || {}).forEach(function(k){
        if(k === 'src') return;
        var v = attrs[k];
        try{
          if(v === true) f.setAttribute(k, k);
          else f.setAttribute(k, String(v));
        }catch(e){}
      });

      ph.parentNode.insertBefore(f, ph);
      ph.parentNode.removeChild(ph);
    });

    // Unblock inline scripts that were converted to placeholders server-side.
    qsa('script[type="text/plain"][data-mcc-inline="1"][data-mcc-code][data-mcc-category]').forEach(function(ph){
      var cat = ph.getAttribute('data-mcc-category') || '';
      if(!allowed[cat]) return;

      var codeB64 = ph.getAttribute('data-mcc-code') || '';
      if(!codeB64) return;

      var attrs = decodeAttrs(ph.getAttribute('data-mcc-attrs'));
      var s = document.createElement('script');

      Object.keys(attrs || {}).forEach(function(k){
        if(k === 'src' || k === 'type') return;
        var v = attrs[k];
        try{
          if(v === true) s.setAttribute(k, k);
          else s.setAttribute(k, String(v));
        }catch(e){}
      });

      try{
        s.text = atob(codeB64);
      }catch(e){
        return;
      }

      ph.parentNode.insertBefore(s, ph);
      ph.parentNode.removeChild(ph);
    });
  }

  function cleanupDisallowedCookies(consent, discovered, cookieDomain){
    if(!consent) return;
    var allowed = {
      necessary: true,
      preferences: !!consent.preferences,
      analytics: !!consent.analytics,
      marketing: !!consent.marketing
    };

    (discovered || []).forEach(function(c){
      if(!c || !c.name) return;
      var cat = (c.category || 'unclassified');

      // Treat unknown/unclassified as the most restrictive bucket.
      // If the user hasn't explicitly opted in to marketing, we should not keep these.
      if(cat === 'unclassified') cat = 'marketing';

      if(cat === 'necessary') return;
      if(allowed[cat]) return;

      var forced = (c.domain || '').trim();
      var path = (c.path || '/').trim();

      // Best-effort deletions. Note: JS cannot delete HttpOnly cookies.
      delCookieAllDomains(c.name, cookieDomain || forced, '/');
      if(path && path !== '/'){
        delCookieAllDomains(c.name, cookieDomain || forced, path);
      }
      if(forced){
        delCookieAllDomains(c.name, forced, '/');
        if(path && path !== '/') delCookieAllDomains(c.name, forced, path);
      }
    });
  }

  function renderCats(container, consent, categories){
    container.innerHTML = '';
    Object.keys(categories).forEach(function(key){
      if(key === 'unclassified') return;
      var meta = categories[key];
      var card = document.createElement('div');
      card.className = 'mcc-cat';
      card.setAttribute('data-cat', key);

      var left = document.createElement('div');
      var h = document.createElement('div');
      h.className = 'mcc-cat__title';
      h.textContent = meta.label || key;
      var d = document.createElement('p');
      d.className = 'mcc-cat__desc';
      d.textContent = meta.desc || '';
      left.appendChild(h);
      left.appendChild(d);

      var sw = document.createElement('div');
      sw.className = 'mcc-switch';

      var input = document.createElement('input');
      input.type = 'checkbox';
      input.setAttribute('aria-label', meta.label || key);

      if(key === 'necessary'){
        input.checked = true;
        input.disabled = true;
      }else{
        input.checked = !!consent[key];
      }
      sw.appendChild(input);

      card.appendChild(left);
      card.appendChild(sw);
      container.appendChild(card);
    });
  }

  function readConsentFromUI(container){
    var out = {necessary:true,preferences:false,analytics:false,marketing:false};
    qsa('.mcc-cat', container).forEach(function(card){
      var key = card.getAttribute('data-cat');
      var input = qs('input[type="checkbox"]', card);
      if(!key || !input) return;
      if(key === 'necessary') out.necessary = true;
      else out[key] = !!input.checked;
    });
    out.necessary = true;
    return out;
  }

  function renderCookieList(container, discovered, categories){
    var groups = groupCookiesByCategory(discovered);
    var actives = activeCookieNames();
    container.innerHTML = '';

    // Track discovered names so we can show active-but-not-registered cookies.
    var discoveredNames = {};
    (discovered || []).forEach(function(c){
      if(c && c.name) discoveredNames[c.name] = true;
    });

    var order = ['necessary','preferences','analytics','marketing','unclassified'];
    order.forEach(function(cat){
      var list = groups[cat] || [];
      if(!list.length) return;
      var title = document.createElement('div');
      title.className = 'mcc-section-title';
      title.textContent = (categories[cat] && categories[cat].label) ? categories[cat].label : cat;
      container.appendChild(title);

      list.sort(function(a,b){
        return (a.name || '').localeCompare(b.name || '');
      });

      list.forEach(function(c){
        var row = document.createElement('div');
        row.className = 'mcc-cookie-item';

        var left = document.createElement('div');
        var nm = document.createElement('div');
        nm.className = 'mcc-cookie-name';
        nm.textContent = c.name || '';
        var meta = document.createElement('div');
        meta.className = 'mcc-cookie-meta';

        var provider = (c.provider || '').trim();
        var purpose = (c.purpose || '').trim();
        var duration = (c.duration || '').trim();

        // Fallback duration from Set-Cookie attrs if present.
        if(!duration){
          var maxAge = (c.maxAge || c.max_age || '').toString();
          var expires = (c.expires || '').toString();
          duration = durationFromAttrs(expires, maxAge);
        }
        var bits = [];
        if(provider) bits.push(provider);
        if(purpose) bits.push(purpose);
        if(duration) bits.push('Duración: ' + duration);
        if(!bits.length) bits.push('Sin información. Revisa en el panel.');
        meta.textContent = bits.join(' · ');

        left.appendChild(nm);
        left.appendChild(meta);

        var badge = document.createElement('div');
        badge.className = 'mcc-badge';
        badge.textContent = actives[c.name] ? 'Activa' : 'Detectada';

        row.appendChild(left);
        row.appendChild(badge);

        container.appendChild(row);
      });
    });

    // Show cookies currently present in the browser even if the server scan didn't register them
    // (JS-set cookies or HttpOnly limitations).
    var extra = Object.keys(actives || {}).filter(function(n){
      return n && !discoveredNames[n];
    }).sort();

    if(extra.length){
      var t = document.createElement('div');
      t.className = 'mcc-section-title';
      t.textContent = 'Cookies activas (no registradas)';
      container.appendChild(t);

      extra.forEach(function(name){
        var row = document.createElement('div');
        row.className = 'mcc-cookie-item';

        var left = document.createElement('div');
        var nm = document.createElement('div');
        nm.className = 'mcc-cookie-name';
        nm.textContent = name;
        var meta = document.createElement('div');
        meta.className = 'mcc-cookie-meta';
        var txt = 'Detectada en este navegador. Duración: desconocida. Clasifícala en el panel si corresponde.';
        meta.textContent = txt;
        left.appendChild(nm);
        left.appendChild(meta);

        var right = document.createElement('div');
        right.style.display = 'flex';
        right.style.gap = '8px';
        right.style.alignItems = 'center';

        var badge = document.createElement('div');
        badge.className = 'mcc-badge';
        badge.textContent = 'Activa';

        right.appendChild(badge);

        // If admin is viewing the site, allow importing these cookies into the registry.
        if(window.MCC && window.MCC.canManage && window.MCC.restEndpoint && window.MCC.restNonce){
          var btn = document.createElement('button');
          btn.type = 'button';
          btn.className = 'mcc-mini-btn';
          btn.textContent = 'Añadir';
          btn.addEventListener('click', function(ev){
            ev.preventDefault();
            ev.stopPropagation();
            importClientCookies([name]);
          });
          right.appendChild(btn);
        }

        row.appendChild(left);
        row.appendChild(right);
        container.appendChild(row);
      });
    }
  }

  function durationFromAttrs(expires, maxAge){
    expires = (expires || '').trim();
    maxAge = (maxAge || '').trim();
    if(maxAge && /^\d+$/.test(maxAge)){
      var sec = parseInt(maxAge, 10);
      if(sec > 0) return humanDuration(sec);
    }
    if(expires){
      var ts = Date.parse(expires);
      if(!isNaN(ts)){
        var sec2 = Math.round((ts - Date.now())/1000);
        if(sec2 > 0) return humanDuration(sec2);
      }
    }
    return 'Sesión';
  }

  function humanDuration(seconds){
    seconds = Math.max(0, parseInt(seconds, 10) || 0);
    if(!seconds) return '';
    var minute = 60, hour = 60*minute, day = 24*hour, month = 30*day, year = 365*day;
    if(seconds >= year){
      var y = Math.round(seconds/year);
      return y === 1 ? '1 año' : (y + ' años');
    }
    if(seconds >= month){
      var m = Math.round(seconds/month);
      return m === 1 ? '1 mes' : (m + ' meses');
    }
    if(seconds >= day){
      var d = Math.round(seconds/day);
      return d === 1 ? '1 día' : (d + ' días');
    }
    if(seconds >= hour){
      var h = Math.round(seconds/hour);
      return h === 1 ? '1 hora' : (h + ' horas');
    }
    var mn = Math.round(seconds/minute);
    return mn === 1 ? '1 minuto' : (mn + ' minutos');
  }

  async function importClientCookies(names){
    try{
      if(!window.MCC || !window.MCC.canManage || !window.MCC.restEndpoint || !window.MCC.restNonce) return;
      if(!Array.isArray(names) || !names.length) return;

      var res = await fetch(window.MCC.restEndpoint, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-WP-Nonce': window.MCC.restNonce
        },
        credentials: 'same-origin',
        body: JSON.stringify({ cookies: names })
      });
      var json = await res.json();
      if(json && json.ok){
        // Update in-memory list so the user sees it immediately.
        window.MCC.discoveredCookies = window.MCC.discoveredCookies || [];
        names.forEach(function(n){
          var exists = window.MCC.discoveredCookies.some(function(c){ return c && c.name === n; });
          if(!exists){
            window.MCC.discoveredCookies.push({ name: n, provider: '', purpose: '', duration: '', category: 'unclassified', source: 'client' });
          }
        });
      }
    }catch(e){}
  }

  function show(el){ el.hidden = false; }
  function hide(el){ el.hidden = true; }

  function init(){
    // If the footer is injected twice (cache/optimizer) or two plugin versions overlap,
    // we may end up with multiple #mcc-root nodes. Keep just one to avoid a "dead" banner.
    var roots = document.querySelectorAll('#mcc-root');
    if(!roots || !roots.length) return;
    for(var r=1; r<roots.length; r++){
      try{ roots[r].parentNode && roots[r].parentNode.removeChild(roots[r]); }catch(e){}
    }
    var root = roots[0];
    if(root.getAttribute('data-mcc-inited') === '1') return;
    root.setAttribute('data-mcc-inited','1');

    // Config source priority:
    // 1) window.MCC (wp_localize_script)
    // 2) data-mcc-config attribute (CSP-friendly fallback)
    var cfg = (typeof window.MCC === 'object' && window.MCC) ? window.MCC : null;
    if(!cfg){
      var b64 = root.getAttribute('data-mcc-config');
      if(b64){
        try{ cfg = JSON.parse(atob(b64)); }catch(e){}
      }
    }
    if(typeof cfg !== 'object' || !cfg) return;

    // Keep the rest of the code unchanged by aliasing.
    var MCC = cfg;

    var banner = qs('.mcc-banner', root);
    var modal = qs('.mcc-modal', root);
    var catsWrap = qs('[data-mcc-cats]', root);
    var cookiesWrap = qs('[data-mcc-cookies]', root);
    var manageBtn = qs('.mcc-manage', root);

    var cookieName = (MCC.consent && MCC.consent.cookieName) ? MCC.consent.cookieName : 'mcc_consent';
    var optoutName = (MCC.consent && MCC.consent.optoutCookieName) ? MCC.consent.optoutCookieName : 'mcc_optout';
    var cookieDomain = (MCC.consent && MCC.consent.cookieDomain) ? MCC.consent.cookieDomain : '';

    var lsKey = 'mcc:' + cookieName;
    var lsOpt = 'mcc:' + optoutName;

    function getStored(){
      var raw = getCookie(cookieName);
      if(!raw){
        raw = lsGet(lsKey);
      }
      return parseConsent(raw);
    }

    function hasOptOut(){
      return !!getCookie(optoutName) || !!lsGet(lsOpt);
    }

    function hideBannerUI(){
      banner.style.display = 'none';
      // The floating "Cookies" button should only be shown AFTER the user has made a choice.
      if(manageBtn) manageBtn.style.display = '';
    }

    function showBannerUI(){
      banner.style.display = '';
      // Avoid the impression of "two banners" on first load.
      // While the main banner is visible, hide the floating manage button.
      if(manageBtn) manageBtn.style.display = 'none';
    }

    function openModal(){
      show(modal);
      modal.focus && modal.focus();
    }

    function closeModal(){
      hide(modal);
    }

    function applyAndPersist(consent){
      var validMonths = (MCC.banner && MCC.banner.consent_valid_months) ? MCC.banner.consent_valid_months : 12;
      var days = monthsToDays(validMonths);
      var value = buildConsentValue(consent);
      setCookieAllDomains(cookieName, value, days, cookieDomain);
      lsSet(lsKey, value);

      // If user explicitly accepts analytics/marketing/prefs, remove opt-out cookie.
      if(consent.preferences || consent.analytics || consent.marketing){
        delCookieAllDomains(optoutName, cookieDomain);
        lsDel(lsOpt);
      }

      // Best-effort cleanup of cookies that belong to categories now disabled.
      // Note: JS cannot delete HttpOnly cookies.
      cleanupDisallowedCookies(consent, MCC.discoveredCookies || [], cookieDomain);

      unblockByConsent(consent);
      hideBannerUI();
    }

    function acceptAll(){
      applyAndPersist({necessary:true,preferences:true,analytics:true,marketing:true});
      closeModal();
    }

    function rejectAll(){
      // Keep an opt-out cookie to remember rejection.
      setCookieAllDomains(optoutName, '1', 365, cookieDomain);
      lsSet(lsOpt, '1');
      applyAndPersist({necessary:true,preferences:false,analytics:false,marketing:false});
      closeModal();
    }

    function saveFromUI(){
      var consent = readConsentFromUI(catsWrap);
      applyAndPersist(consent);
      if(MCC.banner && MCC.banner.close_on_save){
        closeModal();
      }
    }

    function toggleModal(){
      if(modal.hidden) openModal();
      else closeModal();
    }

    // Attach actions (capture) to survive themes/plugins that stop propagation on buttons.
    function handleActionClick(e){
      var t = e.target;
      if(!t) return;

      // Edge-case: text node click target.
      if(t.nodeType === 3) t = t.parentNode;
      if(!t || !t.closest) return;

      var btn = t.closest('[data-mcc-action]');
      if(!btn || !root.contains(btn)) return;

      var action = (btn.getAttribute('data-mcc-action') || '').trim();
      if(!action) return;

      e.preventDefault();
      e.stopPropagation();

      if(action === 'accept') { acceptAll(); return; }
      if(action === 'reject') { rejectAll(); return; }
      if(action === 'dismiss') { rejectAll(); return; }
      if(action === 'open') {
        renderCookieList(cookiesWrap, MCC.discoveredCookies || [], MCC.categories || {});
        openModal();
        return;
      }
      if(action === 'close') { closeModal(); return; }
      if(action === 'save') { saveFromUI(); return; }
    }

    document.addEventListener('click', handleActionClick, true);


    // Close modal when clicking the overlay.
    modal.addEventListener('click', function(e){
      if(e.target === modal) closeModal();
    });

    // Inline manage buttons anywhere
    document.addEventListener('click', function(e){
      var t = e.target;
      if(!t) return;
      if(t.getAttribute && t.getAttribute('data-mcc-action') === 'open' && t.classList.contains('mcc-inline-manage')){
        openModal();
      }
    }, true);

    // Initial render
    var stored = getStored();
    renderCats(catsWrap, stored, MCC.categories || {});
    renderCookieList(cookiesWrap, MCC.discoveredCookies || [], MCC.categories || {});

    // Decide whether to show banner
    var expired = isExpired(stored, (MCC.banner && MCC.banner.consent_valid_months) ? MCC.banner.consent_valid_months : 12);

    if(getCookie(cookieName) && !expired){
      hideBannerUI();
      unblockByConsent(stored);
    }else{
      showBannerUI();
    }

    // If DNT is enabled and respected, do not auto-enable anything.
    // Banner still shows, user can opt-in.
    if(MCC.consent && MCC.consent.respectDNT && MCC.consent.dnt){
      // Pre-select off except necessary
      renderCats(catsWrap, {necessary:true,preferences:false,analytics:false,marketing:false}, MCC.categories || {});
    }

    // Ensure modal can close via Escape
    document.addEventListener('keydown', function(e){
      if(e.key === 'Escape' && !modal.hidden){
        closeModal();
      }
    });
  }

  if(document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
})();
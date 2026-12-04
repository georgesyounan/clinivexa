/* Small, keyboard-friendly homepage interactions; no autoplay. */
(function(){
  'use strict';
  var home=document.querySelector('.clinivexa-editorial-home');
  if(!home)return;
  var reduced=window.matchMedia&&window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var translate=function(value){return typeof window.cfT==='function'?window.cfT(value):value;};

  var toggle=home.querySelector('[data-price-toggle]');
  if(toggle){
    var buttons=Array.prototype.slice.call(toggle.querySelectorAll('[data-cycle]'));
    var cards=Array.prototype.slice.call(home.querySelectorAll('[data-plan-card]'));
    function applyCycle(cycle){
      buttons.forEach(function(button){
        var selected=button.dataset.cycle===cycle;
        button.classList.toggle('active',selected);
        button.setAttribute('aria-pressed',String(selected));
      });
      cards.forEach(function(card){
        var price=card.querySelector('.cx-dynamic-price');
        var amount=price&&price.querySelector('strong');
        var period=price&&price.querySelector('span');
        var note=card.querySelector('[data-billing-note]');
        var link=card.querySelector('.cx-plan-cta');
        if(!price)return;
        var annualUnavailable=cycle==='annual'&&price.dataset.annualAvailable==='false';
        if(amount)amount.textContent=annualUnavailable?translate('Unavailable'):(cycle==='annual'?price.dataset.annual:price.dataset.monthly);
        if(period)period.textContent=annualUnavailable?'':translate(cycle==='annual'?'/ year':'/ month');
        if(note)note.textContent=annualUnavailable?translate('Annual billing is not available for this plan.'):(cycle==='annual'?translate('Billed once per year after the trial'):translate('Billed monthly after the trial'));
        if(link){
          if(!link.dataset.defaultLabel)link.dataset.defaultLabel=link.textContent.trim();
          link.textContent=annualUnavailable?translate('Choose monthly billing'):link.dataset.defaultLabel;
          try{var target=new URL(link.dataset.baseHref||link.href,window.location.href);target.searchParams.set('cycle',annualUnavailable?'monthly':cycle);link.href=target.href;}catch(_e){}
        }
      });
    }
    buttons.forEach(function(button){
      button.type='button';
      button.setAttribute('aria-pressed',String(button.classList.contains('active')));
      button.addEventListener('click',function(){applyCycle(button.dataset.cycle==='annual'?'annual':'monthly');});
    });
  }

  var anchors=home.querySelectorAll('.ce-index-row a');
  anchors.forEach(function(anchor){anchor.addEventListener('click',function(event){
    var id=(anchor.getAttribute('href')||'').split('#')[1];
    var target=id&&document.getElementById(id);
    if(!target)return;
    event.preventDefault();
    target.scrollIntoView({behavior:reduced?'auto':'smooth',block:'start'});
    if(history&&history.replaceState)history.replaceState(null,'','#'+id);
  });});

  // Homepage content stays visible; motion never gates access to sections.

})();

/* Region-aware reference prices. Stripe Checkout remains authoritative for the final amount/currency. */
(function () {
  'use strict';
  var root = document.querySelector('.clinivexa-editorial-home');
  if (!root) return;
  var picker = root.querySelector('[data-price-region]');
  var note = root.querySelector('[data-price-region-note]');
  var cards = Array.prototype.slice.call(root.querySelectorAll('[data-plan-card]'));
  if (!picker || !cards.length) return;

  var rates = { USD: 1 };
  var rateDate = '';
  var savedRegion = '';
  try { savedRegion = localStorage.getItem('clinivexa-price-region') || ''; } catch (_e) {}
  var euroCountries = ['AT','BE','BG','CY','DE','EE','ES','FI','FR','GR','HR','IE','IT','LT','LU','LV','MT','NL','PT','SI','SK'];
  function localeRegion() {
    var language = (navigator.language || '').split('-');
    var region = (language.length > 1 ? language[language.length - 1] : '').toUpperCase();
    if (region === 'MX') return 'mx';
    if (region === 'US') return 'us';
    if (euroCountries.indexOf(region) !== -1) return 'eu';
    return 'other';
  }
  picker.value = savedRegion && picker.querySelector('option[value="' + savedRegion + '"]') ? savedRegion : localeRegion();

  function selectedCurrency() {
    var option = picker.options[picker.selectedIndex];
    return option ? option.getAttribute('data-currency') || 'USD' : 'USD';
  }
  function selectedLocale(currency) {
    var lang = (document.documentElement.lang || 'en').toLowerCase().split('-')[0];
    if (currency === 'MXN') return 'es-MX';
    if (currency === 'EUR') return ({ es:'es-ES', fr:'fr-FR', it:'it-IT', pt:'pt-PT', de:'de-DE' })[lang] || 'en-IE';
    return 'en-US';
  }
  function currentCycle() {
    var active = root.querySelector('[data-price-toggle] [data-cycle].active');
    return active ? active.getAttribute('data-cycle') : 'monthly';
  }
  function translate(text) {
    return typeof window.cfT === 'function' ? window.cfT(text) : text;
  }
  function showNote(message) {
    if (note) note.textContent = translate(message);
  }
  function render() {
    var currency = selectedCurrency();
    var rate = rates[currency];
    if (!rate) {
      cards.forEach(function (card) {
        var price = card.querySelector('.cx-dynamic-price strong');
        var value = card.querySelector('.cx-dynamic-price');
        var usd = value && (currentCycle() === 'annual' ? value.dataset.annualUsd : value.dataset.monthlyUsd);
        if (price && usd) price.textContent = new Intl.NumberFormat('en-US', {style:'currency',currency:'USD'}).format(Number(usd));
      });
      showNote('Local conversion is temporarily unavailable. Prices are shown in USD. Stripe Checkout will confirm the final amount and currency.');
      return;
    }
    cards.forEach(function (card) {
      var price = card.querySelector('.cx-dynamic-price');
      var amount = price && price.querySelector('strong');
      if (!price || !amount) return;
      var cycle = currentCycle();
      var raw = cycle === 'annual' ? price.dataset.annualUsd : price.dataset.monthlyUsd;
      if (cycle === 'annual' && price.dataset.annualAvailable !== 'true') return;
      if (raw === undefined || raw === '') return;
      amount.textContent = new Intl.NumberFormat(selectedLocale(currency), {style:'currency',currency:currency,minimumFractionDigits:2,maximumFractionDigits:2}).format(Number(raw) * rate);
    });
    if (currency === 'USD') {
      showNote('Prices are shown in USD, the subscription billing currency. Stripe Checkout confirms the final charge.');
    } else {
      var stamp = rateDate ? translate(' (reference rate date: ') + rateDate + ')' : '';
      showNote(translate('Approximate conversion from USD') + stamp + translate('. Stripe Checkout confirms the final currency and amount; USD is used if local-currency pricing is unavailable.'));
    }
  }
  picker.addEventListener('change', function () {
    try { localStorage.setItem('clinivexa-price-region', picker.value); } catch (_e) {}
    render();
  });
  root.addEventListener('click', function (event) {
    if (event.target.closest && event.target.closest('[data-price-toggle] [data-cycle]')) window.setTimeout(render, 0);
  });
  render();

  var cached = null;
  try { cached = JSON.parse(localStorage.getItem('clinivexa-usd-reference-rates') || 'null'); } catch (_e) {}
  if (cached && cached.savedAt && Date.now() - cached.savedAt < 12 * 60 * 60 * 1000 && cached.rates) {
    rates = Object.assign(rates, cached.rates);
    rateDate = cached.date || '';
    render();
  }
  var controller = window.AbortController ? new AbortController() : null;
  var timer = window.setTimeout(function () { if (controller) controller.abort(); }, 5000);
  fetch('https://api.frankfurter.dev/v2/rates?base=usd&quotes=eur,mxn', {signal: controller ? controller.signal : undefined})
    .then(function (response) { if (!response.ok) throw new Error('Rates unavailable'); return response.json(); })
    .then(function (rows) {
      var next = { USD: 1 };
      (Array.isArray(rows) ? rows : []).forEach(function (row) {
        if (row && row.quote && Number(row.rate) > 0) next[String(row.quote).toUpperCase()] = Number(row.rate);
        if (row && row.date) rateDate = String(row.date);
      });
      if (!next.EUR || !next.MXN) throw new Error('Required rates unavailable');
      rates = next;
      try { localStorage.setItem('clinivexa-usd-reference-rates', JSON.stringify({savedAt:Date.now(),date:rateDate,rates:rates})); } catch (_e) {}
      render();
    })
    .catch(function () { render(); })
    .finally(function () { window.clearTimeout(timer); });
})();

/* User-led product tour and subtle one-time section entrances. Nothing is required to reveal page content. */
(function () {
  'use strict';
  var root = document.querySelector('.cx-v5');
  if (!root) return;
  var tour = root.querySelector('[data-v5-tour]');
  if (tour) {
    var tabs = Array.prototype.slice.call(tour.querySelectorAll('[data-v5-tab]'));
    var panels = Array.prototype.slice.call(tour.querySelectorAll('[data-v5-panel]'));
    function activate(name, focus) {
      tabs.forEach(function (tab) {
        var selected = tab.getAttribute('data-v5-tab') === name;
        tab.classList.toggle('active', selected);
        tab.setAttribute('aria-selected', String(selected));
        tab.tabIndex = selected ? 0 : -1;
        if (selected && focus) tab.focus();
      });
      panels.forEach(function (panel) {
        var panelName = panel.getAttribute('data-v5-panel');
        var selected = panelName === name;
        panel.id = 'v5-panel-' + panelName;
        panel.hidden = !selected;
        var tab = tour.querySelector('[data-v5-tab="' + panelName + '"]');
        if (tab) {
          tab.id = 'v5-tab-' + panelName;
          tab.setAttribute('aria-controls', panel.id);
          panel.setAttribute('aria-labelledby', tab.id);
        }
      });
    }
    tabs.forEach(function (tab, index) {
      tab.addEventListener('click', function () { activate(tab.getAttribute('data-v5-tab'), false); });
      tab.addEventListener('keydown', function (event) {
        if (event.key !== 'ArrowRight' && event.key !== 'ArrowLeft' && event.key !== 'Home' && event.key !== 'End') return;
        event.preventDefault();
        var next = event.key === 'Home' ? 0 : event.key === 'End' ? tabs.length - 1 : (index + (event.key === 'ArrowRight' ? 1 : tabs.length - 1)) % tabs.length;
        activate(tabs[next].getAttribute('data-v5-tab'), true);
      });
    });
    activate('before', false);
  }
  if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches && 'IntersectionObserver' in window) {
    var observer = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (!entry.isIntersecting) return;
        entry.target.classList.add('v5-in-view');
        observer.unobserve(entry.target);
      });
    }, {threshold: 0.12});
    root.querySelectorAll('.v5-visit-map,.v5-tour-shell,.v5-people-grid,.v5-region-cards,.v5-pricing .ce-plan,.v5-close').forEach(function (node) { observer.observe(node); });
  }
})();

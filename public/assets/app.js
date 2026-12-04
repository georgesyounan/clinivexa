// Public registration: keep plan cards synchronized with the selected billing cycle.
(() => {
  const registerForm = document.querySelector('.register-form');
  if (!registerForm) return;

  const cycleInputs = [...registerForm.querySelectorAll('input[name="billing_cycle"]')];
  const planInputs = [...registerForm.querySelectorAll('.register-plan-choice > input[name="plan_id"]')];
  if (!cycleInputs.length || !planInputs.length) return;

  const t = text => typeof window.cfT === 'function' ? window.cfT(text) : text;
  const money = value => {
    const number = Number(value || 0);
    return Number.isFinite(number)
      ? new Intl.NumberFormat(document.documentElement.lang || 'en', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(number)
      : '0.00';
  };

  const updatePlanPrices = () => {
    const annualInput = cycleInputs.find(input => input.value === 'annual');
    if (annualInput && planInputs.every(input => Number(input.dataset.annual || 0) <= 0)) {
      annualInput.disabled = true;
      if (annualInput.checked) cycleInputs.find(input => input.value === 'monthly').checked = true;
    }
    const selected = cycleInputs.find(input => input.checked);
    const cycle = selected?.value === 'annual' ? 'annual' : 'monthly';

    planInputs.forEach(input => {
      const box = input.closest('.register-plan-choice')?.querySelector('.register-plan-box');
      if (!box) return;
      const monthly = Number(input.dataset.monthly || 0);
      const annual = Number(input.dataset.annual || 0);
      const unavailable = cycle === 'annual' && annual <= 0;
      input.disabled = unavailable;
      if (unavailable) input.checked = false;
      const amount = cycle === 'annual' ? annual : monthly;
      const amountEl = box.querySelector('.plan-price-amount');
      const periodEl = box.querySelector('.plan-price-period');
      const detailEl = box.querySelector('.plan-price-detail');
      const savingsEl = box.querySelector('[data-annual-savings]');
      if (savingsEl) savingsEl.hidden = cycle !== 'annual' || unavailable;

      if (amountEl) amountEl.textContent = unavailable ? '—' : money(amount);
      if (periodEl) periodEl.textContent = unavailable ? '' : t(cycle === 'annual' ? '/ year' : '/ month');

      if (detailEl) {
        if (unavailable) { detailEl.textContent = t('Annual billing is not available for this plan.'); return; }
        if (cycle === 'annual' && annual > 0 && monthly > 0) {
          const equivalent = annual / 12;
          detailEl.textContent = `USD ${money(equivalent)}/month equivalent`;
        } else if (cycle === 'monthly' && annual > 0 && monthly > 0) {
          const saving = Math.max(0, Math.round(monthly * 100) * 12 - Math.round(annual * 100)) / 100;
          detailEl.textContent = saving > 0 ? `Annual billing saves USD ${money(saving)}/year` : 'Billed monthly after the free trial';
        } else {
          detailEl.textContent = '';
        }
      }
    });
    if (!planInputs.some(input => input.checked && !input.disabled)) {
      const available = planInputs.find(input => !input.disabled);
      if (available) available.checked = true;
    }
  };

  cycleInputs.forEach(input => input.addEventListener('change', updatePlanPrices));
  updatePlanPrices();
})();


// Clinivexa premium workspace interactions.
(() => {
  const body = document.body;
  if (!body.classList.contains('app-body')) return;

  const updateScrollState = () => body.classList.toggle('has-scrolled', window.scrollY > 8);
  updateScrollState();
  window.addEventListener('scroll', updateScrollState, { passive: true });

  // Give select-driven appointment status changes visible feedback while the request submits.
  document.querySelectorAll('.status-form select').forEach(select => {
    select.addEventListener('change', () => select.closest('.status-form')?.classList.add('is-changing'));
  });

  // Accessible visual validation without changing server-side validation behavior.
  document.querySelectorAll('input,select,textarea').forEach(control => {
    control.addEventListener('invalid', () => control.classList.add('field-invalid'));
    control.addEventListener('input', () => control.classList.remove('field-invalid'));
    control.addEventListener('change', () => control.classList.remove('field-invalid'));
  });

  // When navigating to a clinical anchor, briefly emphasize the destination card.
  const highlightHash = () => {
    if (!location.hash) return;
    let target;
    try { target = document.getElementById(decodeURIComponent(location.hash.slice(1))); } catch (_) { return; }
    if (!target) return;
    target.classList.remove('hash-highlight');
    requestAnimationFrame(() => target.classList.add('hash-highlight'));
    setTimeout(() => target.classList.remove('hash-highlight'), 1200);
  };
  window.addEventListener('hashchange', highlightHash);
  setTimeout(highlightHash, 100);
})();

/* Clinivexa Public Website 6.0 interactions */
(function(){
  const home=document.querySelector('.premium-public-home');
  if(!home)return;

  const toggle=document.querySelector('[data-price-toggle]');
  if(toggle){
    const buttons=[...toggle.querySelectorAll('[data-cycle]')];
    const cards=[...document.querySelectorAll('[data-plan-card]')];
    const applyCycle=(cycle)=>{
      buttons.forEach(b=>{b.classList.toggle('active',b.dataset.cycle===cycle);b.setAttribute('aria-pressed',String(b.dataset.cycle===cycle));});
      cards.forEach(card=>{
        const price=card.querySelector('.cx-dynamic-price');
        const strong=price&&price.querySelector('strong');
        const period=price&&price.querySelector('span');
        const note=card.querySelector('[data-billing-note]');
        const savings=card.querySelector('[data-annual-savings]');
        const link=card.querySelector('.cx-plan-cta');
        const t = text => typeof window.cfT === 'function' ? window.cfT(text) : text;
        const unavailable = cycle === 'annual' && price?.dataset.annualAvailable === 'false';
        if(savings) savings.hidden=cycle!=='annual'||unavailable;
        if(strong) strong.textContent=unavailable?t('Unavailable'):(cycle==='annual'?price.dataset.annual:price.dataset.monthly);
        if(period) period.textContent=window.cfT?window.cfT(cycle==='annual'?'/ year':'/ month'):(cycle==='annual'?'/ year':'/ month');
        if(note){const label=cycle==='annual'?'Billed once per year after the free trial':'Billed monthly after the free trial';note.textContent=window.cfT?window.cfT(label):label;}
        if(unavailable){if(period)period.textContent='';if(note)note.textContent=t('Annual billing is not available for this plan.');}
        if(link){if(!link.dataset.defaultLabel)link.dataset.defaultLabel=link.textContent;link.textContent=unavailable?t('Choose monthly billing'):link.dataset.defaultLabel;const target=new URL(link.dataset.baseHref||link.href,window.location.href);target.searchParams.set('cycle',unavailable?'monthly':cycle);link.href=target.href;}
      });
    };
    buttons.forEach(btn=>{btn.type='button';btn.setAttribute('aria-pressed',String(btn.classList.contains('active')));btn.addEventListener('click',()=>applyCycle(btn.dataset.cycle));});
  }

  const stage=document.querySelector('[data-parallax-stage]');
  const card=document.querySelector('[data-parallax-card]');
  if(stage&&card&&window.matchMedia('(pointer:fine)').matches&&!window.matchMedia('(prefers-reduced-motion: reduce)').matches){
    stage.addEventListener('mousemove',e=>{
      const r=stage.getBoundingClientRect();
      const x=(e.clientX-r.left)/r.width-.5,y=(e.clientY-r.top)/r.height-.5;
      card.style.transform=`rotateY(${-6+x*4}deg) rotateX(${2-y*3}deg) rotateZ(1.2deg) translate3d(${x*5}px,${y*5}px,0)`;
    });
    stage.addEventListener('mouseleave',()=>{card.style.transform='rotateY(-6deg) rotateX(2deg) rotateZ(1.2deg)';});
  }
})();

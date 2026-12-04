/* CliniVexa 8: progressive enhancements; authorization always stays on the server. */
(() => {
  'use strict';
  const t = text => typeof window.cfT === 'function' ? window.cfT(text) : text;
  const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
  let toast;
  let toastTimer;
  const announce = message => {
    if (!toast) {
      toast = document.createElement('div');
      toast.className = 'experience-toast';
      toast.setAttribute('role', 'status');
      toast.setAttribute('aria-live', 'polite');
      document.body.append(toast);
    }
    clearTimeout(toastTimer);
    toast.hidden = false;
    toast.textContent = t(message);
    toastTimer = setTimeout(() => { toast.hidden = true; }, 5000);
  };

  // Native details remains usable with JavaScript disabled.
  const createMenu = document.querySelector('.quick-create');
  createMenu?.addEventListener('toggle', () => {
    createMenu.querySelector('summary').setAttribute('aria-expanded', String(createMenu.open));
  });
  document.addEventListener('click', event => {
    if (createMenu && !createMenu.contains(event.target)) createMenu.open = false;
  });
  document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && createMenu?.open) {
      createMenu.open = false;
      createMenu.querySelector('summary').focus();
    }
  });
  createMenu?.addEventListener('focusout', event => {
    if (event.relatedTarget && !createMenu.contains(event.relatedTarget)) createMenu.open = false;
  });

  // Tables stay keyboard-scrollable without adding tab stops to small tables.
  const tables = [...document.querySelectorAll('.table-wrap')];
  const labelTables = () => tables.forEach((wrap, index) => {
    const overflow = wrap.scrollWidth > wrap.clientWidth + 1;
    if (overflow) {
      wrap.tabIndex = 0;
      wrap.setAttribute('role', 'region');
      wrap.setAttribute('aria-label', wrap.closest('.card')?.querySelector('h2')?.textContent.trim() || t('Scrollable table') + ' ' + (index + 1));
    } else {
      wrap.removeAttribute('tabindex');
      wrap.removeAttribute('role');
      wrap.removeAttribute('aria-label');
    }
  });
  labelTables();
  if ('ResizeObserver' in window) {
    const sizeObserver = new ResizeObserver(labelTables);
    tables.forEach(wrap => sizeObserver.observe(wrap));
  } else window.addEventListener('resize', labelTables, { passive: true });

  // Clipboard failures must not display a false success message.
  document.querySelectorAll('[data-copy-target]').forEach(button => {
    button.addEventListener('click', async () => {
      const input = document.getElementById(button.dataset.copyTarget);
      if (!input) return;
      try {
        if (!navigator.clipboard || !window.isSecureContext) throw new Error('Clipboard unavailable');
        await navigator.clipboard.writeText(input.value);
        announce('Link copied');
      } catch (_) {
        input.focus();
        input.select();
        announce('Select and copy the link from the field.');
      }
    });
  });

  // Only apply reveal state after its observer is ready; no blank content without JS.
  const revealItems = [...document.querySelectorAll('.premium-public-home .reveal-up')];
  if (!reducedMotion.matches && 'IntersectionObserver' in window) {
    const observer = new IntersectionObserver((entries, obs) => {
      entries.forEach(entry => {
        if (entry.isIntersecting) {
          entry.target.classList.add('is-visible');
          obs.unobserve(entry.target);
        }
      });
    }, { threshold: 0.06, rootMargin: '0px 0px 20px 0px' });
    revealItems.forEach(item => {
      const rect = item.getBoundingClientRect();
      if (rect.top <= window.innerHeight) return;
      item.classList.remove('is-visible');
      item.classList.add('experience-reveal-ready');
      observer.observe(item);
    });
    reducedMotion.addEventListener('change', event => {
      if (event.matches) { observer.disconnect(); revealItems.forEach(item => item.classList.add('is-visible')); }
    });
  }

  // Missing parent-page exits used to force people to abandon the form via the menu.
  const body = document.body;
  if (body.classList.contains('app-body')) {
    const parent = document.querySelector('.workspace-breadcrumbs a:last-of-type');
    document.querySelectorAll('form.form-card .form-actions').forEach(actions => {
      if (actions.querySelector('a') || !parent) return;
      const form = actions.closest('form');
      if (!form.querySelector('input[name="action"][value^="save_"]')) return;
      const cancel = document.createElement('a');
      cancel.className = 'btn'; cancel.href = parent.href; cancel.textContent = t('Cancel');
      actions.append(cancel);
    });
  }
})();

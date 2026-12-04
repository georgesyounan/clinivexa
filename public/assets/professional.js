/* Clinivexa 7.0: progressive enhancements. Server permissions remain authoritative. */
(() => {
  'use strict';
  const t = text => typeof window.cfT === 'function' ? window.cfT(text) : text;
  const body = document.body;
  const mobile = window.matchMedia('(max-width: 960px)');
  const publicMobile = window.matchMedia('(max-width: 1280px)');
  const focusables = root => [...root.querySelectorAll('a[href],button,input,select,textarea,summary,[tabindex="0"]')]
    .filter(el => !el.disabled && !el.closest('[hidden]') && el.getClientRects().length);

  // Keep menu state, keyboard focus, and screen-reader state synchronized.
  const sidebar = document.getElementById('workspace-navigation');
  const sidebarNav = sidebar?.querySelector('nav');
  const sidebarScrollKey = 'clinivexa.sidebar-scroll.v1.' + (body.dataset.navScope || 'clinic');
  if (sidebarNav) {
    sidebarNav.addEventListener('click', event => {
      if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
      const link = event.target.closest('a[href]');
      if (!link || link.target && link.target !== '_self') return;
      try {
        const destination = new URL(link.href, window.location.href);
        if (destination.origin === window.location.origin) sessionStorage.setItem(sidebarScrollKey, String(sidebarNav.scrollTop));
      } catch (_) {}
    }, true);
  }
  const navToggle = document.querySelector('[data-toggle-navigation]');
  const appMain = document.querySelector('.app-shell > main');
  const setNavigation = (open, restore = false) => {
    open = Boolean(open && mobile.matches);
    body.classList.toggle('nav-open', open);
    navToggle?.setAttribute('aria-expanded', String(open));
    navToggle?.setAttribute('aria-label', t(open ? 'Close navigation' : 'Open navigation'));
    if (sidebar) sidebar.inert = mobile.matches && !open;
    if (appMain) appMain.inert = open;
    if (open) focusables(sidebar)[0]?.focus();
    else if (restore) navToggle?.focus();
  };
  navToggle?.addEventListener('click', () => setNavigation(!body.classList.contains('nav-open'), true));
  document.querySelectorAll('[data-close-navigation]').forEach(el => el.addEventListener('click', () => setNavigation(false, true)));
  sidebar?.querySelectorAll('a').forEach(a => a.addEventListener('click', () => setNavigation(false)));
  setNavigation(false);

  // Save only expanded section names, separately for clinic and platform navigation.
  const navPreferenceKey = 'clinivexa.nav.v8.' + (body.dataset.navScope || 'clinic');
  let expanded = {};
  try { expanded = JSON.parse(localStorage.getItem(navPreferenceKey) || '{}') || {}; } catch (_) {}
  if (typeof expanded !== 'object' || Array.isArray(expanded)) expanded = {};
  document.querySelectorAll('[data-nav-group]').forEach(section => {
    const group = section.dataset.navGroup;
    if (section.hasAttribute('data-active-group')) section.open = true;
    else if (typeof expanded[group] === 'boolean') section.open = expanded[group];
    section.addEventListener('toggle', () => {
      expanded[group] = section.open;
      try { localStorage.setItem(navPreferenceKey, JSON.stringify(expanded)); } catch (_) {}
    });
  });

  if (sidebarNav) {
    try {
      const savedScroll = Number(sessionStorage.getItem(sidebarScrollKey));
      if (Number.isFinite(savedScroll) && savedScroll > 0) {
        requestAnimationFrame(() => {
          sidebarNav.scrollTop = savedScroll;
          requestAnimationFrame(() => { sidebarNav.scrollTop = savedScroll; });
        });
      }
    } catch (_) {}
  }

  const publicToggle = document.querySelector('[data-public-menu]');
  const publicNav = document.getElementById('public-navigation');
  const setPublicNavigation = (open, restore = false) => {
    open = Boolean(open && publicMobile.matches);
    body.classList.toggle('marketing-nav-open', open);
    publicToggle?.setAttribute('aria-expanded', String(open));
    publicToggle?.setAttribute('aria-label', t(open ? 'Close menu' : 'Open menu'));
    if (publicNav) publicNav.inert = publicMobile.matches && !open;
    if (restore) publicToggle?.focus();
  };
  publicToggle?.addEventListener('click', () => setPublicNavigation(!body.classList.contains('marketing-nav-open')));
  publicNav?.querySelectorAll('a').forEach(link => link.addEventListener('click', () => setPublicNavigation(false)));
  document.addEventListener('click', event => {
    if (body.classList.contains('marketing-nav-open') && !event.target.closest('.marketing-nav')) setPublicNavigation(false);
  });
  setPublicNavigation(false);
  mobile.addEventListener('change', () => { setNavigation(false); setPublicNavigation(false); });
  publicMobile.addEventListener('change', () => setPublicNavigation(false));

  // Page finder: reads only links already rendered for this account's permissions.
  const dialog = document.getElementById('workspace-command');
  const query = dialog?.querySelector('[data-command-query]');
  const results = dialog?.querySelector('[data-command-results]');
  let commandOpener;
  const normalize = value => value.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase();
  const renderResults = () => {
    if (!dialog) return;
    const words = normalize(query.value.trim()).split(/\s+/).filter(Boolean);
    results.replaceChildren();
    sidebar.querySelectorAll('[data-nav-link],.sidebar-user').forEach(source => {
      const label = source.classList.contains('sidebar-user') ? t('My Account') : source.querySelector('b').textContent.trim();
      const group = source.closest('details')?.querySelector('summary span')?.textContent.trim() || t('Overview');
      if (!words.every(word => normalize(label + ' ' + group).includes(word))) return;
      const link = document.createElement('a');
      link.href = source.href;
      const icon = source.querySelector('svg')?.cloneNode(true);
      if (icon) link.append(icon);
      const name = document.createElement('span'); name.textContent = label; link.append(name);
      const section = document.createElement('small'); section.textContent = group; link.append(section);
      results.append(link);
    });
    dialog.querySelector('[data-command-empty]').hidden = Boolean(results.children.length);
  };
  const openCommand = opener => {
    if (!dialog || typeof dialog.showModal !== 'function' || dialog.open) return;
    commandOpener = opener || document.activeElement;
    if (body.classList.contains('nav-open')) { setNavigation(false); commandOpener = navToggle; }
    query.value = '';
    renderResults();
    dialog.showModal();
    query.focus();
  };
  document.querySelectorAll('[data-open-command]').forEach(button => button.addEventListener('click', () => openCommand(button)));
  dialog?.querySelector('[data-close-command]')?.addEventListener('click', () => dialog.close());
  dialog?.addEventListener('close', () => commandOpener?.focus());
  dialog?.addEventListener('click', event => {
    if (event.target === dialog) {
      const r = dialog.getBoundingClientRect();
      if (event.clientX < r.left || event.clientX > r.right || event.clientY < r.top || event.clientY > r.bottom) dialog.close();
    }
  });
  query?.addEventListener('input', renderResults);
  dialog?.addEventListener('keydown', event => {
    const links = [...results.querySelectorAll('a')];
    if (event.key === 'Enter' && document.activeElement === query && links.length) { event.preventDefault(); links[0].click(); }
    if (!['ArrowDown','ArrowUp'].includes(event.key) || !links.length) return;
    event.preventDefault();
    const current = links.indexOf(document.activeElement);
    if (current === 0 && event.key === 'ArrowUp') { query.focus(); return; }
    const next = current < 0 ? (event.key === 'ArrowUp' ? links.length - 1 : 0) : (current + (event.key === 'ArrowDown' ? 1 : -1) + links.length) % links.length;
    links[next].focus();
  });
  document.querySelectorAll('[data-command-shortcut]').forEach(el => {
    el.textContent = /Mac|iPhone|iPad/.test(navigator.platform) ? '⌘ K' : 'Ctrl K';
  });
  document.addEventListener('keydown', event => {
    const typing = event.target.closest('input,textarea,select,[contenteditable="true"]');
    if (dialog && (event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k') {
      event.preventDefault(); openCommand(document.querySelector('.topbar-search')); return;
    }
    if (!typing && !dialog?.open && event.key === '/' && !event.ctrlKey && !event.metaKey && !event.altKey) {
      const search = document.querySelector('.toolbar input[name="q"], .toolbar input[type="search"]');
      if (search) { event.preventDefault(); search.focus(); search.select(); }
    }
    if (event.key === 'Escape') {
      if (body.classList.contains('nav-open')) setNavigation(false, true);
      if (body.classList.contains('marketing-nav-open')) setPublicNavigation(false, true);
    }
    if (event.key === 'Tab' && body.classList.contains('nav-open') && sidebar) {
      const items = focusables(sidebar); const first = items[0]; const last = items[items.length - 1];
      if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last?.focus(); }
      else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first?.focus(); }
    }
  });

  document.querySelectorAll('[data-local-date]').forEach(el => {
    try { el.textContent = new Intl.DateTimeFormat(document.documentElement.lang || 'en', { month:'short', day:'numeric', year:'numeric' }).format(new Date(el.dataset.localDate + 'T12:00:00')); } catch (_) {}
  });
  // Explicit Show/Hide controls do not change autocomplete or save password values.
  document.querySelectorAll('input[type="password"]').forEach((input, index) => {
    if (input.closest('.password-control') || input.disabled) return;
    const wrapper = document.createElement('span'); wrapper.className = 'password-control';
    input.replaceWith(wrapper); wrapper.append(input);
    if (!input.id) input.id = 'password-field-' + index;
    const inputLabel = input.closest('label');
    if (inputLabel) inputLabel.htmlFor = input.id;
    const button = document.createElement('button'); button.type = 'button'; button.className = 'password-toggle';
    button.textContent = t('Show'); button.setAttribute('aria-label', t('Show password')); button.setAttribute('aria-controls', input.id); button.setAttribute('aria-pressed','false');
    button.addEventListener('click', () => {
      const reveal = input.type === 'password'; input.type = reveal ? 'text' : 'password';
      button.textContent = t(reveal ? 'Hide' : 'Show'); button.setAttribute('aria-pressed', String(reveal)); button.setAttribute('aria-label', t(reveal ? 'Hide password' : 'Show password'));
    });
    wrapper.append(button);
  });
  // Success messages remain available until dismissed. Errors stay visible.
  document.querySelectorAll('.alert').forEach(alert => {
    if (!alert.hasAttribute('role')) alert.setAttribute('role', alert.classList.contains('error') ? 'alert' : 'status');
    if (!alert.classList.contains('success')) return;
    alert.dataset.dismissible = '';
    const close = document.createElement('button'); close.type = 'button'; close.className = 'alert-dismiss'; close.textContent = '×'; close.setAttribute('aria-label',t('Dismiss message'));
    close.addEventListener('click', () => { const next = document.getElementById('main-content'); alert.remove(); next?.focus(); }); alert.append(close);
  });
  document.querySelectorAll('form').forEach(form => {
    form.addEventListener('submit', event => {
      if (event.defaultPrevented) return;
      const button = event.submitter;
      if (!button || button.dataset.noLoading || button.closest('.status-form')) return;
      button.classList.add('is-loading'); button.setAttribute('aria-busy','true');
      // Do not disable the button: its name/value can be part of the server action.
    });
  });
  window.addEventListener('pageshow', () => document.querySelectorAll('.is-loading').forEach(button => { button.classList.remove('is-loading'); button.removeAttribute('aria-busy'); }));
  document.querySelectorAll('input,select,textarea').forEach(control => {
    control.addEventListener('invalid', () => control.setAttribute('aria-invalid','true'));
    const clearError = () => { if (control.validity.valid) control.removeAttribute('aria-invalid'); };
    control.addEventListener('input', clearError); control.addEventListener('change', clearError);
  });

  // Accessible keyboard tabs for the existing public product previews.
  document.querySelectorAll('[data-product-showcase]').forEach(showcase => {
    const tabs = [...showcase.querySelectorAll('[data-show]')];
    const panels = [...showcase.querySelectorAll('[data-screen]')];
    showcase.querySelector('[role="tablist"]')?.setAttribute('aria-label',t('Product preview'));
    const selectTab = chosen => {
      tabs.forEach(tab => { const active = tab === chosen; tab.classList.toggle('active',active); tab.setAttribute('aria-selected',String(active)); tab.tabIndex = active ? 0 : -1; });
      panels.forEach(panel => { const active = panel.dataset.screen === chosen.dataset.show; panel.hidden = !active; panel.classList.toggle('active',active); });
    };
    tabs.forEach((tab,index) => {
      tab.type = 'button'; tab.id = 'preview-tab-' + tab.dataset.show; tab.setAttribute('role','tab'); tab.setAttribute('aria-controls','preview-panel-' + tab.dataset.show);
      tab.addEventListener('click', () => selectTab(tab));
      tab.addEventListener('keydown', event => {
        const direction = document.documentElement.dir === 'rtl' ? -1 : 1;
        let next;
        if (event.key === 'ArrowRight') next = (index + direction + tabs.length) % tabs.length;
        if (event.key === 'ArrowLeft') next = (index - direction + tabs.length) % tabs.length;
        if (event.key === 'Home') next = 0;
        if (event.key === 'End') next = tabs.length - 1;
        if (next !== undefined) { event.preventDefault(); selectTab(tabs[next]); tabs[next].focus(); }
      });
    });
    panels.forEach(panel => { panel.id = 'preview-panel-' + panel.dataset.screen; panel.setAttribute('role','tabpanel'); panel.setAttribute('aria-labelledby','preview-tab-' + panel.dataset.screen); panel.tabIndex = 0; });
    selectTab(tabs.find(tab => tab.classList.contains('active')) || tabs[0]);
  });
  // Decorative sample controls are not presented as working product actions.
  document.querySelectorAll('.cx-app-top button,.cx-calendar-ui button,.cx-showcase-screen button').forEach(button => {
    const label = document.createElement('span'); label.className = 'preview-control'; label.textContent = button.textContent; button.replaceWith(label);
  });
})();

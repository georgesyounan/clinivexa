/* Run: node tests/pricing-state.cjs. Uses synthetic controls; no browser or network. */
const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const source = fs.readFileSync(require('node:path').join(__dirname, '../public/assets/app.js'), 'utf8');
function input(value, checked) { return { value, checked, disabled: false, listeners: {}, addEventListener(name, fn) { this.listeners[name] = fn; } }; }
function run(annualPrices) {
  const monthly = input('monthly', true), annual = input('annual', false);
  const plans = annualPrices.map((price, index) => {
    const nodes = Object.fromEntries(['.plan-price-amount', '.plan-price-period', '.plan-price-detail'].map(key => [key, { textContent: '' }]));
    if (price > 0 && price < 1200) nodes['[data-annual-savings]'] = { hidden: true };
    const plan = input(String(index + 1), index === 0);
    plan.dataset = { monthly: '100', annual: String(price) };
    plan.nodes = nodes;
    plan.closest = () => ({ querySelector: () => ({ querySelector: selector => nodes[selector] }) });
    return plan;
  });
  const form = { querySelectorAll: selector => selector.includes('billing_cycle') ? [monthly, annual] : plans };
  const document = { documentElement: { lang: 'en' }, body: { classList: { contains: () => false } }, querySelector: selector => selector === '.register-form' ? form : null };
  vm.runInNewContext(source, { document, window: { cfT: text => text }, Intl, Number });
  return { monthly, annual, plans, change(cycle) { monthly.checked = cycle === 'monthly'; annual.checked = cycle === 'annual'; (cycle === 'annual' ? annual : monthly).listeners.change(); } };
}
const mixed = run([0, 900]);
assert.equal(mixed.plans[0].nodes['.plan-price-amount'].textContent, '100.00');
assert.equal(mixed.plans[1].nodes['[data-annual-savings]'].hidden, true);
mixed.change('annual');
assert.equal(mixed.plans[0].disabled, true);
assert.equal(mixed.plans[0].checked, false);
assert.equal(mixed.plans[0].nodes['.plan-price-amount'].textContent, '—');
assert.equal(mixed.plans[0].nodes['.plan-price-detail'].textContent, 'Annual billing is not available for this plan.');
assert.equal(mixed.plans[1].checked, true);
assert.equal(mixed.plans[1].nodes['.plan-price-amount'].textContent, '900.00');
assert.equal(mixed.plans[1].nodes['.plan-price-period'].textContent, '/ year');
assert.equal(mixed.plans[1].nodes['[data-annual-savings]'].hidden, false);
mixed.change('monthly');
assert.equal(mixed.plans[0].disabled, false);
assert.equal(mixed.plans[1].nodes['.plan-price-amount'].textContent, '100.00');
assert.equal(mixed.plans[1].nodes['[data-annual-savings]'].hidden, true);
const monthlyOnly = run([0, 0]);
assert.equal(monthlyOnly.annual.disabled, true);
monthlyOnly.change('annual');
assert.equal(monthlyOnly.monthly.checked, true);
assert.equal(monthlyOnly.plans[0].disabled, false);

// Homepage: annual savings and trial links must follow the selected cycle together.
function runHomepage() {
  const button = cycle => ({ dataset: { cycle }, listeners: {}, attributes: {}, classList: { toggle() {}, contains: () => cycle === 'monthly' }, setAttribute(name, value) { this.attributes[name] = value; }, addEventListener(name, fn) { this.listeners[name] = fn; } });
  const monthly = button('monthly'), annual = button('annual');
  const cards = [
    ['59.00', '590.00', true], ['119.00', '1,190.00', true], ['249.00', '2,490.00', true], ['99.00', 'Unavailable', false], ['100.00', '1,200.00', false]
  ].map(([month, year, discounted], index) => {
    const strong = { textContent: `US$ ${month}` }, period = { textContent: '/ month' };
    const price = { dataset: { monthly: `US$ ${month}`, annual: `US$ ${year}`, annualAvailable: String(year !== 'Unavailable') }, querySelector: selector => selector === 'strong' ? strong : period };
    const link = { textContent: 'Start 30-day trial', dataset: { baseHref: `https://example.test/index.php?page=register&plan=${index + 1}` } };
    const savings = discounted ? { hidden: true } : null;
    const note = { textContent: '' };
    return { strong, period, link, savings, note, querySelector: selector => ({ '.cx-dynamic-price': price, '[data-billing-note]': note, '.cx-plan-cta': link, '[data-annual-savings]': savings })[selector] };
  });
  const toggle = { querySelectorAll: () => [monthly, annual] };
  const document = { body: { classList: { contains: () => false } }, querySelector: selector => ({ '.premium-public-home': {}, '[data-price-toggle]': toggle })[selector] || null, querySelectorAll: () => cards };
  vm.runInNewContext(source, { document, window: { cfT: text => text, location: { href: 'https://example.test/' } }, URL });
  return { cards, monthly, annual };
}
const home = runHomepage();
home.annual.listeners.click();
assert.deepEqual(home.cards.slice(0, 3).map(card => card.strong.textContent), ['US$ 590.00', 'US$ 1,190.00', 'US$ 2,490.00']);
assert.ok(home.cards.slice(0, 3).every(card => !card.savings.hidden && new URL(card.link.href).searchParams.get('cycle') === 'annual'));
assert.equal(home.cards[3].strong.textContent, 'Unavailable');
assert.equal(new URL(home.cards[3].link.href).searchParams.get('cycle'), 'monthly');
assert.equal(home.cards[4].savings, null);
assert.equal(home.annual.attributes['aria-pressed'], 'true');
home.monthly.listeners.click();
assert.ok(home.cards.slice(0, 3).every(card => card.savings.hidden));
assert.deepEqual(home.cards.slice(0, 3).map(card => card.strong.textContent), ['US$ 59.00', 'US$ 119.00', 'US$ 249.00']);
assert.ok(home.cards.every(card => new URL(card.link.href).searchParams.get('cycle') === 'monthly'));
assert.equal(home.annual.attributes['aria-pressed'], 'false');
console.log('26 pricing-state assertions passed.');

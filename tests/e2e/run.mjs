// End-to-end tests against a real Bagisto and a real Turmite server in demo mode.
//
//   node run.mjs [regular expression for the names]
//
// Start both first: turmite-testbed up, shop.sh up. The first test fills in the settings, so it must run one time before the others.
// Use the same TESTBED_NAME, TESTBED_PORT, SHOP_NAME and SHOP_PORT for each command. Screenshots go to SCREENSHOTS (default: no
// screenshots).
import { execFileSync } from 'node:child_process';
import { createHmac } from 'node:crypto';
import { mkdirSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { chromium } from 'playwright';

const filter = new RegExp(process.argv[2] ?? '');
const here = dirname(fileURLToPath(import.meta.url));
const name = process.env.SHOP_NAME ?? 'tm-bagisto';
const port = Number(process.env.SHOP_PORT ?? 18530);
const shop = `http://localhost:${port}`;
const shots = process.env.SCREENSHOTS;
if (shots) mkdirSync(shots, { recursive: true });

const run = (file, ...args) => execFileSync(file, args, { encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'] }).trim();
const testbed = (...args) => run(join(here, 'turmite-testbed'), ...args);
const sql = (query) => run('docker', 'exec', '-e', 'MYSQL_PWD=bagisto', name, 'mysql', '-h127.0.0.1', `-P${port + 1}`, '-ubagisto', '-N', 'bagisto', '-e', query);
const env = Object.fromEntries(testbed('env').split('\n').map((line) => line.split(/=(.*)/s).slice(0, 2)));

const sleep = (ms) => new Promise((done) => setTimeout(done, ms));
const assert = (ok, message) => {
  if (!ok) throw new Error(message);
};
const equal = (got, want, what) => assert(String(got) === String(want), `${what}: want ${want}, got ${got}`);
async function until(read, want, what) {
  let got;
  for (let i = 0; i < 120; i++) {
    got = await read();
    if (String(got) === String(want)) return;
    await sleep(500);
  }
  equal(got, want, what);
}

const browser = await chromium.launch();
let page;
async function open(width = 1280) {
  const context = await browser.newContext({ viewport: { width, height: 1000 }, locale: 'en-US' });
  await context.route((url) => url.hostname !== 'localhost', (route) => route.abort());
  page = await context.newPage();
  page.setDefaultTimeout(60000);
}
const shot = (file) => shots && page.screenshot({ path: join(shots, `${file}.png`), fullPage: true });

const status = (id) => sql(`select status from orders where id=${id}`);
const invoices = (id) => sql(`select group_concat(state,':',round(grand_total,2)) from invoices where order_id=${id}`);
const transactions = (id) => sql(`select group_concat(transaction_id,':',status,':',round(amount,2) order by id) from order_transactions where order_id=${id}`);
const comments = (id) => sql(`select group_concat(comment order by id separator '\\n') from order_comments where order_id=${id}`);
const events = (id) => sql(`select group_concat(status order by id) from turmite_events where order_id=${id}`);
const turmiteInvoice = (id) => sql(`select turmite_id from turmite_invoices where order_id=${id}`);
const key = (id) => sql(`select \`key\` from turmite_invoices where order_id=${id}`);
const reserved = (product) => Number(sql(`select coalesce(sum(qty),0) from product_ordered_inventories where product_id=${product}`));
const config = (field, value) => {
  sql(`update core_config set value='${value}' where code='sales.payment_methods.turmite.${field}'`);
  run(join(here, 'shop.sh'), 'artisan', 'cache:clear');
};
const PRODUCT = sql("select p.id from products p join product_inventories i on i.product_id=p.id where p.type='simple' and p.parent_id is null and i.qty>50 order by p.id limit 1");

/** Sends a request of the shop API, as the pages of the shop do. */
async function api(path, body) {
  const answer = await page.evaluate(
    async ([url, data]) => {
      const token = decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
      const response = await fetch(url, {
        method: 'POST',
        headers: { 'content-type': 'application/json', accept: 'application/json', 'x-requested-with': 'XMLHttpRequest', 'x-xsrf-token': token },
        body: JSON.stringify(data),
      });
      return { status: response.status, text: await response.text() };
    },
    [`${shop}/api/${path}`, body],
  );
  assert(answer.status < 300, `${path}: HTTP ${answer.status} ${answer.text.slice(0, 300)}`);
  return JSON.parse(answer.text);
}
async function fillCart(product = PRODUCT, quantity = 1) {
  await open();
  // The page also sends requests, and the last one that ends saves the session.
  await page.goto(shop);
  await page.waitForLoadState('networkidle');
  await api('checkout/cart', { product_id: Number(product), quantity });
}
/** Goes through the checkout of the shop as a guest. Returns the address that the shop sends the customer to. */
async function checkout() {
  await api('checkout/onepage/addresses', {
    billing: {
      first_name: 'Ada', last_name: 'Miller', email: 'ada@example.com', address: ['1 Main Street'], city: 'Sheridan', country: 'US', state: 'WY', postcode: '82801',
      phone: '3075550100', use_for_shipping: true,
    },
  });
  const methods = await api('checkout/onepage/shipping-methods', { shipping_method: 'flatrate_flatrate' });
  const method = methods.payment_methods.find((entry) => entry.method === 'turmite');
  assert(method, 'the shop offers the payment method');
  await api('checkout/onepage/payment-methods', { payment: method });
  return (await api('checkout/onepage/orders', {})).data.redirect_url;
}
/** Places an order and goes to the Turmite invoice. */
async function order(...cart) {
  await fillCart(...cart);
  await page.goto(await checkout());
  assert(page.url().startsWith(`${env.TURMITE_URL}/i/`), `the customer is on the Turmite invoice: ${page.url()}`);
  const id = sql('select max(id) from orders');
  equal(status(id), 'pending_payment', 'status of the new order');
  return { id, total: Number(sql(`select grand_total from orders where id=${id}`)), invoice: turmiteInvoice(id), url: page.url() };
}

function ipn(body, { secret = env.TURMITE_IPN_SECRET, time = Math.floor(Date.now() / 1000), headers } = {}) {
  const raw = typeof body === 'string' ? body : JSON.stringify(body);
  return fetch(`${shop}/turmite/ipn`, {
    method: 'POST',
    redirect: 'manual',
    body: raw,
    headers: headers ?? {
      'content-type': 'application/json',
      'x-turmite-timestamp': String(time),
      'x-turmite-signature': `v1=${createHmac('sha256', secret).update(`${time}.${raw}`).digest('hex')}`,
    },
  }).then(async (r) => {
    equal(JSON.parse(await r.text()).ok, r.status === 200, 'answer body');
    assert(!r.headers.get('set-cookie'), 'the answer has no session');
    return r.status;
  });
}
let nextPayment = Date.now() * 1000;
const now = () => new Date().toISOString();
const payment = (o, state, change = {}) => ({
  payment_id: nextPayment++, purchase_id: '1', invoice_id: Number(o.invoice), payment_status: state, pay_address: 'bc1qxy2kgdygjrsqtzq2n0yrf2493p83kkfjhx0wlh',
  price_amount: o.total, price_currency: 'usd', pay_amount: 0.001, actually_paid: 0.001, pay_currency: 'btc', order_id: String(o.id),
  order_description: null, outcome_amount: null, outcome_currency: 'btc', network: 'btc', network_precision: 8, smart_contract: null, payin_hash: null,
  payout_hash: null, payment_url: `${env.TURMITE_URL}/pay/x`, created_at: now(), updated_at: now(), expiration_estimate_date: now(), ...change,
});

async function admin(path) {
  await open(1440);
  await page.goto(`${shop}/admin/login`);
  await page.getByPlaceholder('Email').fill('admin@example.com');
  await page.getByPlaceholder('Password').fill('admin123');
  await page.getByRole('button', { name: 'Sign In' }).click();
  await page.waitForURL((url) => !url.pathname.includes('login'));
  await page.goto(`${shop}/admin/${path}`);
}

const tests = {
  async 'settings page'() {
    await admin('configuration/sales/payment_methods');
    const field = (key) => page.locator(`[name="sales[payment_methods][turmite][${key}]"]:not([type=hidden])`);
    const active = page.locator('input[type=checkbox][name="sales[payment_methods][turmite][active]"]');
    if (!(await active.isChecked())) await page.locator('label[for="sales[payment_methods][turmite][active]"]').last().click();
    await field('url').fill(`${env.TURMITE_URL}/`);
    await field('api_key').fill(env.TURMITE_API_KEY);
    await field('ipn_secret').fill(env.TURMITE_IPN_SECRET);
    for (const key of ['api_key', 'ipn_secret']) equal(await field(key).getAttribute('type'), 'password', key);
    await page.getByRole('button', { name: 'Save Configuration' }).click();
    await page.getByText('Configuration saved successfully').first().waitFor();
    equal(sql("select value from core_config where code='sales.payment_methods.turmite.api_key'"), env.TURMITE_API_KEY, 'saved key');
    // The page has all payment methods, so show only the part of this one.
    await page.waitForLoadState('networkidle');
    await field('url').evaluate((input) => input.scrollIntoView({ block: 'center' }));
    if (shots) await page.screenshot({ path: join(shots, 'settings.png') });
  },

  async 'checkout page'() {
    await fillCart();
    await page.goto(`${shop}/checkout/onepage`);
    const billing = (key) => page.locator(`[name="billing.${key}"]`);
    await billing('first_name').fill('Ada');
    await billing('last_name').fill('Miller');
    await billing('email').fill('ada@example.com');
    await page.locator('[name="billing.address.[0]"]').fill('1 Main Street');
    await billing('country').selectOption('US');
    await billing('state').selectOption('WY');
    await billing('city').fill('Sheridan');
    await billing('postcode').fill('82801');
    await billing('phone').fill('3075550100');
    await page.getByRole('button', { name: 'Proceed' }).click();
    await page.locator('label[for="flatrate_flatrate"]').last().click();
    // The button is there before the shop saved the payment method.
    const saved = page.waitForResponse((response) => response.url().endsWith('/onepage/payment-methods'));
    await page.locator('label[for="turmite"]').last().click();
    await saved;
    await page.waitForLoadState('networkidle');
    await shot('checkout');
    await page.getByRole('button', { name: 'Place Order' }).click();
    await page.waitForURL(`${env.TURMITE_URL}/i/**`);
    equal(status(sql('select max(id) from orders')), 'pending_payment', 'status');
  },

  async 'paid, and the same IPN again'() {
    const o = await order();
    const paid = JSON.parse(testbed('pay', o.id));
    await until(() => status(o.id), 'processing', 'status');
    const total = o.total.toFixed(2);
    equal(invoices(o.id), `paid:${total}`, 'invoices');
    equal(transactions(o.id), `${paid.payment_id}:paid:${total}`, 'transactions');
    await page.goto(`${shop}/turmite/success/${o.id}/${key(o.id)}`);
    await page.getByText('We received your crypto payment.').waitFor();
    await shot('success');
    const before = events(o.id);
    equal(await ipn(payment(o, 'finished', { payment_id: Number(paid.payment_id), actually_paid: paid.actually_paid, updated_at: paid.updated_at })), 200, 'repeat');
    equal(events(o.id), before, 'events after the repeat');
    equal(invoices(o.id), `paid:${total}`, 'invoices after the repeat');
  },

  async 'success page before the payment'() {
    const o = await order();
    await page.goto(`${shop}/turmite/success/${o.id}/wrong-key`);
    assert(!page.url().includes('success'), 'the link needs the key');
    await page.goto(`${shop}/turmite/success/${o.id}/${key(o.id)}`);
    await page.getByText('The payment is not confirmed yet.').waitFor();
    equal(await page.getByRole('link', { name: 'Open the payment page' }).getAttribute('href'), o.url, 'payment link');
    await shot('waiting');
    equal(status(o.id), 'pending_payment', 'status after the success page');
  },

  async 'two IPNs at the same moment'() {
    const o = await order();
    const body = payment(o, 'finished');
    equal(await Promise.all([1, 2, 3, 4].map(() => ipn(body))), '200,200,200,200', 'answers');
    equal(invoices(o.id), `paid:${o.total.toFixed(2)}`, 'invoices');
    equal(transactions(o.id), `${body.payment_id}:paid:${o.total.toFixed(2)}`, 'transactions');
    equal(await ipn(payment(o, 'finished')), 200, 'a second payment');
    equal(invoices(o.id), `paid:${o.total.toFixed(2)}`, 'invoices after the second payment');
    assert(comments(o.id).includes('Examine it for a double payment.'), 'the second payment has a comment');
  },

  async 'half paid, then the rest'() {
    const o = await order();
    testbed('pay', o.id, 'btc', '0.5');
    await until(() => comments(o.id).includes('The customer can send the rest'), true, 'comment after half');
    equal(status(o.id), 'pending_payment', 'status after half');
    const half = JSON.parse(testbed('status', o.id)).at(-1);
    const old = { payment_id: Number(half.payment_id), actually_paid: 0.00000001, updated_at: '2020-01-01T00:00:00.000Z' };
    equal(await ipn(payment(o, 'waiting', old)), 200, 'an old update arrives last');
    await page.goto(`${shop}/turmite/cancel/${o.id}/${key(o.id)}`);
    equal(status(o.id), 'pending_payment', 'an order with money cannot be canceled by the customer');
    testbed('pay', o.id, 'btc', '0.5');
    await until(() => status(o.id), 'processing', 'status after the rest');
  },

  async 'refunded'() {
    const o = await order();
    testbed('pay', o.id);
    await until(() => status(o.id), 'processing', 'status');
    testbed('action', o.id, 'refunded');
    await until(() => status(o.id), 'closed', 'status after the refund');
    equal(sql(`select round(sum(grand_total),2) from refunds where order_id=${o.id}`), o.total.toFixed(2), 'refund');
  },

  async 'expired, then a late payment'() {
    const before = reserved(PRODUCT);
    const o = await order(PRODUCT, 2);
    equal(reserved(PRODUCT), before + 2, 'reserved products');
    const old = payment(o, 'waiting', { actually_paid: 0 });
    equal(await ipn(old), 200, 'first coin');
    const current = payment(o, 'waiting', { actually_paid: 0 });
    equal(await ipn(current), 200, 'second coin');
    equal(await ipn({ ...old, payment_status: 'expired', updated_at: now() }), 200, 'the first coin expires');
    equal(status(o.id), 'pending_payment', 'status after the older payment expired');
    equal(await ipn({ ...current, payment_status: 'expired', updated_at: now() }), 200, 'the second coin expires');
    equal(status(o.id), 'canceled', 'status');
    equal(reserved(PRODUCT), before, 'reserved products after the cancellation');
    equal(await ipn({ ...current, payment_status: 'finished', actually_paid: 0.001, updated_at: now() }), 200, 'late payment');
    equal(status(o.id), 'processing', 'status after the late payment');
    equal(invoices(o.id), `paid:${o.total.toFixed(2)}`, 'invoices');
    equal(reserved(PRODUCT), before + 2, 'reserved products after the late payment');
    equal(await ipn({ ...current, payment_status: 'partially_paid', actually_paid: 0.0005, updated_at: '2020-01-01T00:00:00.000Z' }), 200, 'an old update');
    equal(status(o.id), 'processing', 'status after an old update');
  },

  async 'a late payment for sold out products'() {
    const o = await order();
    const body = payment(o, 'expired', { actually_paid: 0 });
    equal(await ipn(body), 200, 'expired');
    const stock = sql(`select id, qty from product_inventories where product_id=${PRODUCT}`).split('\n').map((line) => line.split('\t'));
    sql(`update product_inventories set qty=0 where product_id=${PRODUCT}`);
    try {
      equal(await ipn({ ...body, payment_status: 'finished', actually_paid: 0.001, updated_at: now() }), 200, 'late payment');
    } finally {
      for (const [id, qty] of stock) sql(`update product_inventories set qty=${qty} where id=${id}`);
    }
    equal(status(o.id), 'canceled', 'status');
    equal(invoices(o.id), 'NULL', 'invoices');
    assert(comments(o.id).includes('not in stock any more'), 'comment');
  },

  async 'back to the shop without a payment'() {
    const before = reserved(PRODUCT);
    const o = await order();
    await page.goto(`${shop}/turmite/cancel/${o.id}/${key(o.id)}`);
    await page.getByText('You can place the order again.').first().waitFor();
    await page.waitForLoadState('networkidle');
    await shot('returned');
    equal(status(o.id), 'canceled', 'status');
    equal(reserved(PRODUCT), before, 'reserved products');
    await page.goto(await checkout());
    assert(page.url().startsWith(`${env.TURMITE_URL}/i/`), 'the cart works again');
    const again = sql('select max(id) from orders');
    assert(again !== o.id && turmiteInvoice(again) !== o.invoice, 'the second order has its own Turmite invoice');
  },

  async 'double click'() {
    await fillCart();
    const url = await checkout();
    const first = Number(sql('select max(id) from orders'));
    await page.evaluate((target) => Promise.allSettled([1, 2].map(() => fetch(target, { redirect: 'manual' }))), url);
    equal(Number(sql('select max(id) from orders')), first + 1, 'orders');
    await page.goto(url);
    assert(page.url().startsWith(`${env.TURMITE_URL}/i/`), 'the second click also opens the invoice');
    equal(Number(sql('select max(id) from orders')), first + 1, 'orders after one more click');
  },

  async 'refused IPNs'() {
    const o = await order();
    const body = payment(o, 'finished');
    equal(await ipn(body, { secret: 'wrong' }), 401, 'wrong signature');
    equal(await ipn(body, { headers: { 'content-type': 'application/json' } }), 401, 'no signature');
    equal(await ipn(body, { time: Math.floor(Date.now() / 1000) - 310 }), 401, 'old timestamp');
    equal(await ipn('nope'), 400, 'not JSON');
    equal(await ipn({ event: 'test', delivery_id: 'x', created_at: 1, data: { message: 'Test event from Turmite.' } }), 200, 'test event');
    equal(await ipn({ ...body, order_id: '99999999' }), 404, 'unknown order');
    equal(await ipn({ ...body, order_id: 'x' }), 404, 'order ID that is not a number');
    equal(status(o.id), 'pending_payment', 'status');
  },

  async 'wrong amount, currency and invoice'() {
    for (const [change, field] of [[{ price_amount: 1 }, 'price_amount'], [{ price_currency: 'xau' }, 'price_currency'], [{ invoice_id: 1 }, 'invoice_id']]) {
      const o = await order();
      equal(await ipn(payment(o, 'finished', change)), 200, field);
      equal(status(o.id), 'pending_payment', `status with a wrong ${field}`);
      equal(invoices(o.id), 'NULL', 'invoices');
      assert(comments(o.id).includes(`does not agree with the order: ${field}.`), 'comment');
    }
  },

  async 'order page of a customer'() {
    const o = await order();
    const customer = 'grace@example.com';
    await page.goto(`${shop}/customer/register`);
    await page.locator('[name=first_name]').fill('Grace');
    await page.locator('[name=last_name]').fill('Miller');
    await page.locator('form [name=email]').last().fill(customer);
    await page.locator('[name=password]').fill('turmite-testbed-only');
    await page.locator('[name=password_confirmation]').fill('turmite-testbed-only');
    const terms = page.locator('label[for=agreement]');
    if (await terms.count()) await terms.first().click();
    await page.locator('form button.primary-button').click();
    await until(() => sql(`select count(*) from customers where email='${customer}'`), 1, 'customers');
    sql(`update customers set is_verified=1, status=1 where email='${customer}'`);
    sql(`update orders set customer_id=(select id from customers where email='${customer}'), is_guest=0, customer_type='Webkul\\\\\\\\Customer\\\\\\\\Models\\\\\\\\Customer' where id=${o.id}`);
    await page.goto(`${shop}/customer/login`);
    await page.locator('form [name=email]').last().fill(customer);
    await page.locator('[name=password]').fill('turmite-testbed-only');
    await page.locator('form button.primary-button').click();
    await page.waitForURL((url) => !url.pathname.includes('login'));
    await page.goto(`${shop}/customer/account/orders/view/${o.id}`);
    equal(await page.getByRole('link', { name: 'Open the payment page' }).first().getAttribute('href'), o.url, 'payment link');
    await shot('customer-order');
  },

  async 'order page in the admin area'() {
    const o = await order();
    equal(await ipn(payment(o, 'partially_paid', { actually_paid: 0.0004, updated_at: '2026-01-01T00:00:01.000Z' })), 200, 'part');
    equal(await ipn(payment(o, 'finished', { payin_hash: '4a5e1e4baab89f3a32518a88c31bc87f618f76673e2cc77ab2127b7afdeda33b' })), 200, 'rest');
    await page.context().close();
    await admin(`sales/orders/view/${o.id}`);
    const box = page.locator('#turmite-payments');
    await box.waitFor();
    const text = await box.innerText();
    for (const want of [o.invoice, '0.0004 of 0.001 BTC received', 'finished', '4a5e1e4b']) assert(text.includes(want), `the box has "${want}"`);
    await shot('order');
  },

  async 'Turmite refuses the invoice'() {
    config('api_key', 'tm_wrong');
    try {
      await fillCart();
      await page.goto(await checkout());
      await page.getByText('The crypto payment could not start.').first().waitFor();
      await shot('error');
      const id = sql('select max(id) from orders');
      equal(status(id), 'canceled', 'status');
      assert(comments(id).includes('HTTP 401') && !comments(id).includes('tm_wrong'), 'the comment has the reason and no key');
      equal(sql(`select is_active from cart where id=(select cart_id from orders where id=${id})`), 1, 'the customer keeps the cart');
    } finally {
      config('api_key', env.TURMITE_API_KEY);
    }
  },

  async 'not configured'() {
    config('url', '');
    try {
      await fillCart();
      await checkout().then(
        () => assert(false, 'the shop offers the payment method without a URL'),
        (e) => assert(e.message.includes('offers the payment method'), e.message),
      );
    } finally {
      config('url', env.TURMITE_URL);
    }
  },
};

let failed = 0;
for (const [title, test] of Object.entries(tests)) {
  if (!filter.test(title)) continue;
  const start = Date.now();
  try {
    await test();
    console.log(`ok    ${title} (${((Date.now() - start) / 1000).toFixed(1)} s)`);
  } catch (e) {
    failed++;
    console.log(`FAIL  ${title}: ${e.message}\n      at ${page?.url()}`);
    await Promise.resolve(shot(`failed-${title.replace(/\W+/g, '-')}`)).catch(() => {});
  }
  await page?.context().close();
  page = undefined;
}
await browser.close();
process.exit(failed ? 1 : 0);

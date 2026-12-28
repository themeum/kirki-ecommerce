const assert = require('node:assert');
const fs = require('node:fs');
const http = require('node:http');
const os = require('node:os');
const path = require('node:path');
const { afterEach, beforeEach, describe, it } = require('node:test');

const { accept, check } = require('../../.claude/skills/gateway-api-monitor/scripts/check');

describe('gateway API monitor', () => {
  let root;
  let server;
  let url;
  let response;
  let options;

  const writeSources = (sources) => fs.writeFileSync(options.sourcesFile, JSON.stringify(sources));
  const page = (body) => ({ status: 200, body: `<h1>Acme API</h1>${body}` });

  beforeEach(async () => {
    root = fs.mkdtempSync(path.join(os.tmpdir(), 'gateway-monitor-'));
    fs.mkdirSync(path.join(root, 'payments/kirki-ecommerce-acme'), { recursive: true });

    server = http.createServer((request, reply) => {
      reply.writeHead(response.status, { 'Content-Type': 'text/html' });
      reply.end(response.body);
    });
    await new Promise((resolve) => server.listen(0, '127.0.0.1', resolve));
    url = `http://127.0.0.1:${server.address().port}/changelog`;

    options = { root, sourcesFile: path.join(root, 'sources.json'), stateDir: path.join(root, 'state') };
    writeSources({ acme: { code: 'payments/kirki-ecommerce-acme', pages: [{ url, expect: 'Acme API' }] } });

    response = page('<p>Version 1</p>');
  });

  afterEach(() => {
    server.closeAllConnections();
    server.close();
    fs.rmSync(root, { recursive: true, force: true });
  });

  it('saves the first snapshot and does not report it as a change', async () => {
    const result = await check(options);

    assert.deepStrictEqual(result.firstSnapshot, [{ gateway: 'acme', url }]);
    assert.deepStrictEqual(result.changed, []);
  });

  it('finds changed text on each check until it is accepted', async () => {
    await check(options);
    accept(options);
    response = page('<p>Version 1 retires in May</p>');

    const first = await check(options);
    const second = await check(options);

    assert.strictEqual(first.changed.length, 1);
    assert.strictEqual(second.changed.length, 1);
    assert.strictEqual(second.changed[0].code, 'payments/kirki-ecommerce-acme');
    assert.match(fs.readFileSync(second.changed[0].diff, 'utf8'), /^-Version 1\n\+Version 1 retires in May$/m);

    accept(options);
    assert.strictEqual((await check(options)).unchanged.length, 1);
  });

  it('ignores a change of the markup only', async () => {
    await check(options);
    accept(options);
    response = page('<script>build = 2</script>\n<div class="new"><p id="x">Version  1</p></div>');

    assert.strictEqual((await check(options)).unchanged.length, 1);
  });

  for (const [name, failure, reason] of [
    ['a refused request', { status: 403, body: 'Acme API' }, /HTTP 403/],
    ['a wrong page with status 200', { status: 200, body: '<p>Sign in</p>' }, /does not contain "Acme API"/],
  ]) {
    it(`reports ${name} as not checked and keeps the last good snapshot`, async () => {
      await check(options);
      accept(options);
      const good = response;
      response = failure;

      const result = await check(options);
      assert.strictEqual(result.notChecked.length, 1);
      assert.match(result.notChecked[0].reason, reason);
      assert.deepStrictEqual(result.changed, []);

      accept(options);
      response = good;
      assert.strictEqual((await check(options)).unchanged.length, 1);
    });
  }

  it('reports an unreachable page as not checked', async () => {
    writeSources({
      acme: { code: 'payments/kirki-ecommerce-acme', pages: [{ url: 'http://127.0.0.1:1/', expect: 'Acme' }] },
    });

    assert.strictEqual((await check(options)).notChecked.length, 1);
  });

  it('reports a gateway without a readable page with its reason', async () => {
    writeSources({ acme: { code: 'payments/kirki-ecommerce-acme', pages: [], unavailable: 'Refuses robots' } });

    assert.deepStrictEqual((await check(options)).notChecked, [{ gateway: 'acme', reason: 'Refuses robots' }]);
  });

  it('reports the limit of a gateway that has only a secondary page, and still checks the page', async () => {
    writeSources({
      acme: { code: 'payments/kirki-ecommerce-acme', pages: [{ url, expect: 'Acme API' }], unavailable: 'Plugin only' },
    });

    const result = await check(options);

    assert.deepStrictEqual(result.notChecked, [{ gateway: 'acme', reason: 'Plugin only' }]);
    assert.strictEqual(result.firstSnapshot.length, 1);
  });

  it('reports a gateway folder without an entry and an entry without code', async () => {
    writeSources({ gone: { code: 'payments/kirki-ecommerce-gone', pages: [{ url, expect: 'Acme API' }] } });

    const result = await check(options);

    assert.deepStrictEqual(result.notMonitored, ['payments/kirki-ecommerce-acme']);
    assert.deepStrictEqual(result.codeMissing, [{ gateway: 'gone', code: 'payments/kirki-ecommerce-gone' }]);
  });

  it('refuses to accept without a finished check', () => {
    assert.throws(() => accept(options), /no finished check/);
  });
});

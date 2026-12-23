'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const crypto = require('node:crypto');
const { createWebhookServer } = require('../webhook_server');

async function startServer(onEvent) {
  const server = createWebhookServer({
    verifyToken: 'verify-test',
    appSecret: 'app-secret-test',
    onEvent,
    logger: { error() {} }
  });
  await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
  const address = server.address();
  return {
    server,
    baseUrl: `http://127.0.0.1:${address.port}`,
    close: () => new Promise(resolve => server.close(resolve))
  };
}

test('answers Meta webhook verification only for the configured token', async t => {
  const app = await startServer(async () => {});
  t.after(app.close);

  const valid = await fetch(`${app.baseUrl}/webhook?hub.mode=subscribe&hub.verify_token=verify-test&hub.challenge=challenge-123`);
  assert.equal(valid.status, 200);
  assert.equal(await valid.text(), 'challenge-123');

  const invalid = await fetch(`${app.baseUrl}/webhook?hub.mode=subscribe&hub.verify_token=wrong&hub.challenge=challenge-123`);
  assert.equal(invalid.status, 403);
});

test('accepts a signed event and rejects invalid signatures', async t => {
  const events = [];
  const app = await startServer(async payload => events.push(payload));
  t.after(app.close);
  const body = JSON.stringify({ object: 'whatsapp_business_account', entry: [] });
  const signature = 'sha256=' + crypto.createHmac('sha256', 'app-secret-test').update(body).digest('hex');

  const accepted = await fetch(`${app.baseUrl}/webhook`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', 'X-Hub-Signature-256': signature },
    body
  });
  assert.equal(accepted.status, 200);
  assert.equal(await accepted.text(), 'EVENT_RECEIVED');
  assert.deepEqual(events, [{ object: 'whatsapp_business_account', entry: [] }]);

  const rejected = await fetch(`${app.baseUrl}/webhook`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', 'X-Hub-Signature-256': 'sha256=invalid' },
    body
  });
  assert.equal(rejected.status, 401);
  assert.equal(events.length, 1);
});

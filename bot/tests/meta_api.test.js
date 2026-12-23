'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const { WhatsAppCloudApi, MetaApiError } = require('../meta_api');

function jsonResponse(data, status = 200) {
  return {
    ok: status >= 200 && status < 300,
    status,
    text: async () => JSON.stringify(data)
  };
}

function makeApi(fetchImpl) {
  return new WhatsAppCloudApi({
    accessToken: 'test-token',
    phoneNumberId: 'phone-id',
    apiVersion: 'v27.0',
    fetchImpl
  });
}

test('sends text to a phone recipient using the Graph API', async () => {
  let request;
  const api = makeApi(async (url, options) => {
    request = { url: String(url), options };
    return jsonResponse({ messages: [{ id: 'wamid.text' }] });
  });

  const id = await api.sendText({ type: 'phone', value: '+504 3232-3560' }, 'Hola');
  assert.equal(id, 'wamid.text');
  assert.equal(request.url, 'https://graph.facebook.com/v27.0/phone-id/messages');
  assert.equal(request.options.headers.Authorization, 'Bearer test-token');
  assert.deepEqual(JSON.parse(request.options.body), {
    messaging_product: 'whatsapp',
    recipient_type: 'individual',
    to: '50432323560',
    type: 'text',
    text: { body: 'Hola', preview_url: false }
  });
});

test('uses the business-scoped recipient field when a phone is unavailable', async () => {
  let body;
  const api = makeApi(async (_url, options) => {
    body = JSON.parse(options.body);
    return jsonResponse({ messages: [{ id: 'wamid.bsuid' }] });
  });

  await api.sendText({ type: 'bsuid', value: 'US.1234567890' }, 'Hola');
  assert.equal(body.recipient, 'US.1234567890');
  assert.equal(Object.prototype.hasOwnProperty.call(body, 'to'), false);
});

test('uploads an image before sending its media ID', async () => {
  const calls = [];
  const api = makeApi(async (url, options) => {
    calls.push({ url: String(url), options });
    return calls.length === 1
      ? jsonResponse({ id: 'media-1' })
      : jsonResponse({ messages: [{ id: 'wamid.image' }] });
  });

  const id = await api.sendImage(
    { type: 'phone', value: '50432323560' },
    { buffer: Buffer.from('image bytes'), mime: 'image/png', filename: 'test.png', caption: 'Foto' }
  );
  assert.equal(id, 'wamid.image');
  assert.equal(calls[0].url, 'https://graph.facebook.com/v27.0/phone-id/media');
  assert.ok(calls[0].options.body instanceof FormData);
  assert.equal(calls[1].url, 'https://graph.facebook.com/v27.0/phone-id/messages');
  assert.deepEqual(JSON.parse(calls[1].options.body), {
    messaging_product: 'whatsapp',
    recipient_type: 'individual',
    to: '50432323560',
    type: 'image',
    image: { id: 'media-1', caption: 'Foto' }
  });
});

test('rejects invalid images and surfaces permanent Graph API errors', async () => {
  const api = makeApi(async () => jsonResponse({
    error: { message: 'Outside customer service window', code: 131047 }
  }, 400));

  await assert.rejects(
    api.sendImage({ type: 'phone', value: '50432323560' }, {
      buffer: Buffer.from('x'),
      mime: 'image/gif'
    }),
    /solo admite imágenes/
  );
  await assert.rejects(api.sendText({ type: 'phone', value: '50432323560' }, 'Hola'), error => {
    assert.ok(error instanceof MetaApiError);
    assert.equal(error.retryable, false);
    assert.equal(error.code, 131047);
    return true;
  });
});

test('downloads image bytes only from Meta media hosts', async () => {
  let call = 0;
  const api = makeApi(async () => {
    call += 1;
    if (call === 1) return jsonResponse({
      mime_type: 'image/jpeg',
      file_size: 4,
      url: 'https://lookaside.fbsbx.com/whatsapp/123'
    });
    return { ok: true, arrayBuffer: async () => Buffer.from('jpeg') };
  });

  const image = await api.downloadImage('media-id');
  assert.equal(image.mime, 'image/jpeg');
  assert.equal(image.buffer.toString(), 'jpeg');

  const invalid = makeApi(async () => jsonResponse({
    mime_type: 'image/jpeg',
    file_size: 4,
    url: 'https://example.com/image.jpg'
  }));
  await assert.rejects(invalid.downloadImage('media-id'), /URL de descarga/);
});

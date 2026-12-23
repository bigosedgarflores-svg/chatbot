'use strict';

const crypto = require('node:crypto');
const http = require('node:http');

const MAX_BODY_BYTES = 1024 * 1024;

function isValidSignature(rawBody, signature, appSecret) {
  if (!appSecret || typeof signature !== 'string' || !signature.startsWith('sha256=')) return false;
  const expected = Buffer.from('sha256=' + crypto.createHmac('sha256', appSecret).update(rawBody).digest('hex'));
  const received = Buffer.from(signature);
  return expected.length === received.length && crypto.timingSafeEqual(expected, received);
}

async function readBody(request) {
  const chunks = [];
  let length = 0;
  for await (const chunk of request) {
    length += chunk.length;
    if (length > MAX_BODY_BYTES) {
      const error = new Error('El cuerpo del webhook excede el tamaño permitido.');
      error.statusCode = 413;
      throw error;
    }
    chunks.push(chunk);
  }
  return Buffer.concat(chunks);
}

function createWebhookServer({ path = '/webhook', verifyToken, appSecret, onEvent, logger = console }) {
  if (!verifyToken || !appSecret || typeof onEvent !== 'function') {
    throw new Error('Configura el token de verificación, el secreto de Meta y el manejador del webhook.');
  }

  return http.createServer(async (request, response) => {
    const url = new URL(request.url || '/', 'http://localhost');
    if (url.pathname !== path) {
      response.writeHead(404).end();
      return;
    }

    if (request.method === 'GET') {
      const mode = url.searchParams.get('hub.mode');
      const token = url.searchParams.get('hub.verify_token');
      const challenge = url.searchParams.get('hub.challenge');
      if (mode === 'subscribe' && token === verifyToken && challenge) {
        response.writeHead(200, { 'Content-Type': 'text/plain' }).end(challenge);
      } else {
        response.writeHead(403).end('Forbidden');
      }
      return;
    }

    if (request.method !== 'POST') {
      response.writeHead(405, { Allow: 'GET, POST' }).end();
      return;
    }

    try {
      const rawBody = await readBody(request);
      if (!isValidSignature(rawBody, request.headers['x-hub-signature-256'], appSecret)) {
        response.writeHead(401).end('Invalid signature');
        return;
      }
      let payload;
      try {
        payload = JSON.parse(rawBody.toString('utf8'));
      } catch {
        response.writeHead(400).end('Invalid JSON');
        return;
      }
      await onEvent(payload);
      response.writeHead(200, { 'Content-Type': 'text/plain' }).end('EVENT_RECEIVED');
    } catch (error) {
      logger.error('Error recibiendo webhook de Meta:', error.message);
      response.writeHead(error.statusCode || 500).end('Webhook processing failed');
    }
  });
}

module.exports = { createWebhookServer, isValidSignature, MAX_BODY_BYTES };

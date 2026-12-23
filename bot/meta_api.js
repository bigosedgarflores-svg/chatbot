'use strict';

const { Blob } = require('node:buffer');

const MAX_IMAGE_BYTES = 5 * 1024 * 1024;
const IMAGE_TYPES = new Set(['image/jpeg', 'image/png', 'image/webp']);

class MetaApiError extends Error {
  constructor(message, { status = 0, code = null, subcode = null, retryable = false } = {}) {
    super(message);
    this.name = 'MetaApiError';
    this.status = status;
    this.code = code;
    this.subcode = subcode;
    this.retryable = retryable;
  }
}

class WhatsAppCloudApi {
  constructor({ accessToken, phoneNumberId, apiVersion = 'v27.0', fetchImpl = globalThis.fetch }) {
    if (!accessToken || !phoneNumberId) {
      throw new Error('Configura META_ACCESS_TOKEN y META_PHONE_NUMBER_ID.');
    }
    if (typeof fetchImpl !== 'function') {
      throw new Error('La versión de Node.js debe incluir fetch global.');
    }
    this.accessToken = accessToken;
    this.phoneNumberId = phoneNumberId;
    this.apiVersion = apiVersion;
    this.fetch = fetchImpl;
    this.baseUrl = `https://graph.facebook.com/${apiVersion}`;
  }

  async request(path, options = {}) {
    let response;
    try {
      response = await this.fetch(`${this.baseUrl}/${path}`, {
        ...options,
        headers: {
          Authorization: `Bearer ${this.accessToken}`,
          ...(typeof FormData !== 'undefined' && options.body instanceof FormData
            ? {}
            : { 'Content-Type': 'application/json' }),
          ...options.headers
        }
      });
    } catch (error) {
      throw new MetaApiError('No fue posible conectarse con Meta: ' + error.message, { retryable: true });
    }
    const raw = await response.text();
    let data = {};
    if (raw) {
      try {
        data = JSON.parse(raw);
      } catch {
        data = {};
      }
    }
    if (!response.ok) {
      const error = data.error || {};
      throw new MetaApiError(error.message || `Meta Graph API respondió HTTP ${response.status}.`, {
        status: response.status,
        code: error.code,
        subcode: error.error_subcode,
        retryable: response.status >= 500 || error.is_transient === true || [4, 17, 613].includes(Number(error.code))
      });
    }
    return data;
  }

  recipientFields(recipient) {
    if (recipient?.type === 'bsuid' && recipient.value) {
      return { recipient: recipient.value };
    }
    const phone = String(recipient?.value || '').replace(/\D/g, '');
    if (!phone) {
      throw new Error('No hay un número de teléfono o identificador de WhatsApp válido para enviar.');
    }
    return { to: phone };
  }

  async sendText(recipient, text) {
    const result = await this.request(`${this.phoneNumberId}/messages`, {
      method: 'POST',
      body: JSON.stringify({
        messaging_product: 'whatsapp',
        recipient_type: 'individual',
        ...this.recipientFields(recipient),
        type: 'text',
        text: { body: String(text), preview_url: false }
      })
    });
    const messageId = result.messages?.[0]?.id;
    if (!messageId) throw new Error('Meta no devolvió el identificador del mensaje enviado.');
    return messageId;
  }

  async sendImage(recipient, { buffer, mime, filename, caption = '' }) {
    if (!Buffer.isBuffer(buffer) || buffer.length === 0 || buffer.length > MAX_IMAGE_BYTES) {
      throw new Error('La imagen debe tener contenido y pesar como máximo 5 MB.');
    }
    if (!IMAGE_TYPES.has(mime)) {
      throw new Error('La API de WhatsApp solo admite imágenes JPG, PNG o WebP.');
    }

    const form = new FormData();
    form.set('messaging_product', 'whatsapp');
    form.set('file', new Blob([buffer], { type: mime }), filename || 'image');
    const media = await this.request(`${this.phoneNumberId}/media`, {
      method: 'POST',
      body: form
    });
    if (!media.id) {
      throw new Error('Meta no devolvió un identificador para la imagen cargada.');
    }

    const result = await this.request(`${this.phoneNumberId}/messages`, {
      method: 'POST',
      body: JSON.stringify({
        messaging_product: 'whatsapp',
        recipient_type: 'individual',
        ...this.recipientFields(recipient),
        type: 'image',
        image: { id: media.id, caption: String(caption || '').slice(0, 1024) }
      })
    });
    const messageId = result.messages?.[0]?.id;
    if (!messageId) throw new Error('Meta no devolvió el identificador del mensaje enviado.');
    return messageId;
  }

  async downloadImage(mediaId) {
    const media = await this.request(encodeURIComponent(mediaId));
    const mime = String(media.mime_type || '').split(';')[0].toLowerCase();
    const size = Number(media.file_size || 0);
    if (!IMAGE_TYPES.has(mime)) {
      throw new Error('Tipo de imagen entrante no permitido: ' + (mime || 'desconocido'));
    }
    if (size > MAX_IMAGE_BYTES) {
      throw new Error('La imagen entrante excede el máximo permitido de 5 MB.');
    }
    const url = new URL(media.url || '');
    if (url.protocol !== 'https:' || !this.isMetaMediaHost(url.hostname)) {
      throw new Error('Meta devolvió una URL de descarga de imagen no válida.');
    }
    let response;
    try {
      response = await this.fetch(url, { headers: { Authorization: `Bearer ${this.accessToken}` } });
    } catch (error) {
      throw new MetaApiError('No fue posible descargar la imagen de Meta: ' + error.message, { retryable: true });
    }
    if (!response.ok) {
      throw new MetaApiError(`No se pudo descargar la imagen de WhatsApp (HTTP ${response.status}).`, {
        status: response.status,
        retryable: response.status >= 500
      });
    }
    const buffer = Buffer.from(await response.arrayBuffer());
    if (!buffer.length || buffer.length > MAX_IMAGE_BYTES) {
      throw new Error('La imagen descargada está vacía o excede el máximo permitido de 5 MB.');
    }
    return { buffer, mime, filename: `whatsapp-${mediaId}` };
  }

  isMetaMediaHost(hostname) {
    return hostname === 'lookaside.fbsbx.com'
      || hostname.endsWith('.fbsbx.com')
      || hostname.endsWith('.fbcdn.net')
      || hostname.endsWith('.whatsapp.net');
  }
}

module.exports = { WhatsAppCloudApi, MetaApiError, MAX_IMAGE_BYTES };

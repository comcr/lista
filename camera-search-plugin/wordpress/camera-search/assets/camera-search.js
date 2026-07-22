/*!
 * CameraSearch — Búsqueda visual con la cámara del celular
 * Plugin embebible, sin dependencias, para cualquier sitio web.
 *
 * Uso mínimo:
 *   CameraSearch.init({
 *     searchUrl: 'https://tusitio.com/buscar?q={query}'
 *   });
 *
 * Uso con callback:
 *   CameraSearch.init({
 *     onResult: (query, meta) => { ... }
 *   });
 *
 * Licencia: MIT
 */
(function (global) {
  'use strict';

  var DEFAULTS = {
    // Selector del botón que abre la cámara. Si es null, se crea un botón flotante.
    trigger: null,
    // Plantilla de URL de búsqueda. {query} se reemplaza por el término detectado.
    searchUrl: null,
    // Callback: (query, meta) => void. Tiene prioridad sobre searchUrl.
    onResult: null,
    // Modo de reconocimiento: 'auto' | 'barcode' | 'vision'
    //   barcode -> detecta códigos de barras / QR (nativo del navegador)
    //   vision  -> envía la foto al endpoint de visión (visionEndpoint)
    //   auto    -> intenta barcode; si no hay lectura, ofrece visión
    mode: 'auto',
    // Endpoint HTTP que recibe la imagen (POST) y responde { query: "..." }.
    // Necesario para el modo 'vision'. Ver server/vision-endpoint.example.js
    visionEndpoint: null,
    // Textos de la interfaz (personalizables / traducibles).
    labels: {
      buttonTitle: 'Buscar con la cámara',
      scanning: 'Apunta la cámara al producto o código…',
      capture: 'Buscar lo que veo',
      close: 'Cerrar',
      analyzing: 'Analizando imagen…',
      noCamera: 'No se pudo acceder a la cámara.',
      permissionDenied: 'Permiso de cámara denegado. Habilítalo en los ajustes del navegador.',
      nothingFound: 'No se detectó nada. Intenta acercarte o mejorar la luz.',
      httpsRequired: 'La cámara solo funciona en sitios con HTTPS.'
    },
    // Preferencia de cámara: 'environment' (trasera) o 'user' (frontal).
    facingMode: 'environment'
  };

  function extend(base, override) {
    var out = {};
    for (var k in base) if (Object.prototype.hasOwnProperty.call(base, k)) out[k] = base[k];
    if (override) {
      for (var j in override) {
        if (!Object.prototype.hasOwnProperty.call(override, j)) continue;
        if (j === 'labels' && override.labels) {
          out.labels = extend(base.labels, override.labels);
        } else {
          out[j] = override[j];
        }
      }
    }
    return out;
  }

  function el(tag, attrs, children) {
    var node = document.createElement(tag);
    if (attrs) {
      for (var a in attrs) {
        if (!Object.prototype.hasOwnProperty.call(attrs, a)) continue;
        if (a === 'class') node.className = attrs[a];
        else if (a === 'text') node.textContent = attrs[a];
        else node.setAttribute(a, attrs[a]);
      }
    }
    (children || []).forEach(function (c) { if (c) node.appendChild(c); });
    return node;
  }

  function CameraSearch(options) {
    this.opt = extend(DEFAULTS, options);
    this.stream = null;
    this.overlay = null;
    this.video = null;
    this.statusEl = null;
    this.barcodeDetector = null;
    this.scanLoop = null;
    this._buildTrigger();
  }

  CameraSearch.prototype._buildTrigger = function () {
    var self = this;
    var t = this.opt.trigger;
    if (typeof t === 'string') t = document.querySelector(t);

    if (t) {
      t.addEventListener('click', function (e) { e.preventDefault(); self.open(); });
      this.triggerEl = t;
      return;
    }

    // Botón flotante por defecto.
    var btn = el('button', {
      'class': 'cs-fab',
      'type': 'button',
      'aria-label': this.opt.labels.buttonTitle,
      'title': this.opt.labels.buttonTitle
    });
    btn.innerHTML = cameraIconSVG();
    btn.addEventListener('click', function () { self.open(); });
    document.body.appendChild(btn);
    this.triggerEl = btn;
  };

  CameraSearch.prototype.open = function () {
    var self = this;
    var L = this.opt.labels;

    if (!window.isSecureContext) {
      alert(L.httpsRequired);
      return;
    }
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
      alert(L.noCamera);
      return;
    }

    this._buildOverlay();

    navigator.mediaDevices.getUserMedia({
      video: { facingMode: { ideal: this.opt.facingMode } },
      audio: false
    }).then(function (stream) {
      self.stream = stream;
      self.video.srcObject = stream;
      self.video.setAttribute('playsinline', '');
      self.video.play();
      self._startBarcodeScan();
    }).catch(function (err) {
      var msg = (err && (err.name === 'NotAllowedError' || err.name === 'SecurityError'))
        ? L.permissionDenied : L.noCamera;
      self._setStatus(msg);
    });
  };

  CameraSearch.prototype._buildOverlay = function () {
    var self = this;
    var L = this.opt.labels;

    this.video = el('video', { 'class': 'cs-video', 'muted': '', 'autoplay': '', 'playsinline': '' });
    this.video.muted = true;

    this.statusEl = el('div', { 'class': 'cs-status', 'text': L.scanning });

    var captureBtn = el('button', { 'class': 'cs-btn cs-capture', 'type': 'button', 'text': L.capture });
    captureBtn.addEventListener('click', function () { self._captureAndAnalyze(); });

    var closeBtn = el('button', { 'class': 'cs-btn cs-close', 'type': 'button', 'aria-label': L.close });
    closeBtn.innerHTML = '&times;';
    closeBtn.addEventListener('click', function () { self.close(); });

    var frame = el('div', { 'class': 'cs-frame' }, [
      this.video,
      el('div', { 'class': 'cs-reticle' })
    ]);

    var controls = el('div', { 'class': 'cs-controls' }, [
      this.statusEl,
      // El botón de captura solo es útil en modo visión.
      (this.opt.mode === 'barcode') ? null : captureBtn
    ]);

    this.overlay = el('div', { 'class': 'cs-overlay', 'role': 'dialog', 'aria-modal': 'true' }, [
      closeBtn, frame, controls
    ]);

    document.body.appendChild(this.overlay);
    document.body.classList.add('cs-no-scroll');
  };

  CameraSearch.prototype._startBarcodeScan = function () {
    if (this.opt.mode === 'vision') return; // solo visión
    var self = this;

    if (!('BarcodeDetector' in window)) return; // sin soporte nativo: se usa captura/visión

    try {
      this.barcodeDetector = new window.BarcodeDetector();
    } catch (e) {
      return;
    }

    var tick = function () {
      if (!self.stream || !self.video || self.video.readyState < 2) {
        self.scanLoop = requestAnimationFrame(tick);
        return;
      }
      self.barcodeDetector.detect(self.video).then(function (codes) {
        if (codes && codes.length) {
          var value = codes[0].rawValue;
          self._deliver(value, { source: 'barcode', format: codes[0].format });
          return;
        }
        self.scanLoop = requestAnimationFrame(tick);
      }).catch(function () {
        self.scanLoop = requestAnimationFrame(tick);
      });
    };
    this.scanLoop = requestAnimationFrame(tick);
  };

  CameraSearch.prototype._captureAndAnalyze = function () {
    var self = this;
    var L = this.opt.labels;

    if (!this.opt.visionEndpoint) {
      // Sin endpoint de visión no hay nada que analizar más allá del código.
      this._setStatus(L.nothingFound);
      return;
    }

    var canvas = document.createElement('canvas');
    var w = this.video.videoWidth || 1280;
    var h = this.video.videoHeight || 720;
    // Reduce el tamaño para acelerar el envío.
    var maxW = 1024;
    if (w > maxW) { h = Math.round(h * (maxW / w)); w = maxW; }
    canvas.width = w;
    canvas.height = h;
    canvas.getContext('2d').drawImage(this.video, 0, 0, w, h);

    this._setStatus(L.analyzing);

    canvas.toBlob(function (blob) {
      var form = new FormData();
      form.append('image', blob, 'capture.jpg');
      fetch(self.opt.visionEndpoint, { method: 'POST', body: form })
        .then(function (r) { return r.json(); })
        .then(function (data) {
          var q = data && (data.query || data.q || data.label);
          if (q) self._deliver(String(q), { source: 'vision', raw: data });
          else self._setStatus(L.nothingFound);
        })
        .catch(function () { self._setStatus(L.nothingFound); });
    }, 'image/jpeg', 0.85);
  };

  CameraSearch.prototype._deliver = function (query, meta) {
    query = (query || '').trim();
    if (!query) { this._setStatus(this.opt.labels.nothingFound); return; }
    this.close();

    if (typeof this.opt.onResult === 'function') {
      this.opt.onResult(query, meta || {});
      return;
    }
    if (this.opt.searchUrl) {
      var url = this.opt.searchUrl.replace('{query}', encodeURIComponent(query));
      window.location.href = url;
      return;
    }
    // Sin destino configurado: se emite un evento para que el sitio lo maneje.
    var ev;
    try {
      ev = new CustomEvent('camerasearch:result', { detail: { query: query, meta: meta } });
    } catch (e) {
      ev = document.createEvent('CustomEvent');
      ev.initCustomEvent('camerasearch:result', false, false, { query: query, meta: meta });
    }
    document.dispatchEvent(ev);
  };

  CameraSearch.prototype._setStatus = function (text) {
    if (this.statusEl) this.statusEl.textContent = text;
  };

  CameraSearch.prototype.close = function () {
    if (this.scanLoop) { cancelAnimationFrame(this.scanLoop); this.scanLoop = null; }
    if (this.stream) {
      this.stream.getTracks().forEach(function (t) { t.stop(); });
      this.stream = null;
    }
    if (this.overlay && this.overlay.parentNode) {
      this.overlay.parentNode.removeChild(this.overlay);
    }
    this.overlay = null;
    this.video = null;
    this.statusEl = null;
    document.body.classList.remove('cs-no-scroll');
  };

  function cameraIconSVG() {
    return '<svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" ' +
      'stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +
      '<path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"></path>' +
      '<circle cx="12" cy="13" r="4"></circle></svg>';
  }

  // API pública
  var api = {
    init: function (options) { return new CameraSearch(options); },
    version: '1.0.0'
  };

  if (typeof module !== 'undefined' && module.exports) {
    module.exports = api;
  } else {
    global.CameraSearch = api;
  }

})(typeof window !== 'undefined' ? window : this);

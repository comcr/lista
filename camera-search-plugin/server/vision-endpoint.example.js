/*
 * Endpoint de visión de ejemplo (Node.js + Express).
 *
 * El plugin envía la foto capturada como multipart/form-data (campo "image").
 * Este servidor la reenvía a la API de visión de Claude y devuelve un término
 * de búsqueda en JSON: { "query": "..." }.
 *
 * Instalación:
 *   npm install express multer @anthropic-ai/sdk
 *   export ANTHROPIC_API_KEY=sk-ant-...
 *   node vision-endpoint.example.js
 *
 * IMPORTANTE: la clave de API vive SOLO en el servidor, nunca en el navegador.
 */
const express = require('express');
const multer = require('multer');
const Anthropic = require('@anthropic-ai/sdk');

const app = express();
const upload = multer({ storage: multer.memoryStorage(), limits: { fileSize: 8 * 1024 * 1024 } });
const anthropic = new Anthropic({ apiKey: process.env.ANTHROPIC_API_KEY });

app.post('/api/vision-search', upload.single('image'), async (req, res) => {
  try {
    if (!req.file) return res.status(400).json({ error: 'Falta la imagen' });

    const base64 = req.file.buffer.toString('base64');

    const message = await anthropic.messages.create({
      model: 'claude-opus-4-8',
      max_tokens: 60,
      messages: [{
        role: 'user',
        content: [
          {
            type: 'image',
            source: { type: 'base64', media_type: req.file.mimetype || 'image/jpeg', data: base64 }
          },
          {
            type: 'text',
            text: 'Identifica el objeto o producto principal de la imagen y responde ' +
                  'ÚNICAMENTE con un término de búsqueda corto (2 a 5 palabras), sin explicaciones.'
          }
        ]
      }]
    });

    const query = (message.content[0] && message.content[0].text || '').trim();
    res.json({ query });
  } catch (err) {
    console.error(err);
    res.status(500).json({ error: 'Error al analizar la imagen' });
  }
});

const PORT = process.env.PORT || 3000;
app.listen(PORT, () => console.log(`Vision endpoint escuchando en :${PORT}`));

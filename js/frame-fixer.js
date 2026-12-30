(() => {
  'use strict';
  const $ = id => document.getElementById(id);
  const canvas = $('ff-canvas'), ctx = canvas.getContext('2d', { alpha: true });
  const width = $('ff-width'), height = $('ff-height'), scaleField = $('ff-scale'), xField = $('ff-x'), yField = $('ff-y');
  const existing = $('ff-existing'), file = $('ff-file'), empty = $('ff-empty'), state = $('ff-preview-state');
  let image = null, scale = 1, x = 0, y = 0, start = null, naturalWidth = 0, naturalHeight = 0;
  const frameWidth = () => Math.max(1, Math.min(6000, Number.parseInt(width.value, 10) || 800));
  const frameHeight = () => Math.max(1, Math.min(6000, Number.parseInt(height.value, 10) || 600));
  function sync() { scaleField.value = String(scale); xField.value = String(x); yField.value = String(y); }
  function draw() {
    const w = frameWidth(), h = frameHeight();
    canvas.width = w; canvas.height = h;
    canvas.style.aspectRatio = `${w} / ${h}`;
    ctx.clearRect(0, 0, w, h);
    ctx.fillStyle = '#f3f4f6'; ctx.fillRect(0, 0, w, h);
    ctx.save(); ctx.strokeStyle = '#7c72f2'; ctx.lineWidth = Math.max(2, Math.min(w, h) / 240); ctx.setLineDash([12, 8]); ctx.strokeRect(1, 1, w - 2, h - 2); ctx.restore();
    if (image) { empty.hidden = true; ctx.drawImage(image, x, y, Math.max(1, naturalWidth * scale), Math.max(1, naturalHeight * scale)); }
    else empty.hidden = false;
    sync();
  }
  function center() { x = (frameWidth() - naturalWidth * scale) / 2; y = (frameHeight() - naturalHeight * scale) / 2; draw(); }
  function fit() { if (!image) return; scale = Math.min(frameWidth() / naturalWidth, frameHeight() / naturalHeight); center(); }
  function reset() { if (!image) return; scale = 1; center(); state.textContent = 'Reset'; }
  function load(src) {
    const next = new Image(); next.onload = () => { image = next; naturalWidth = next.naturalWidth; naturalHeight = next.naturalHeight; fit(); state.textContent = 'Live preview'; };
    next.onerror = () => { image = null; draw(); state.textContent = 'Could not load image'; };
    next.src = src;
  }
  function loadSelected() {
    if (Number(existing.value) > 0) { file.value = ''; load(`document-download.php?id=${encodeURIComponent(existing.value)}&inline=1`); }
    else { image = null; draw(); }
  }
  existing.addEventListener('change', loadSelected);
  file.addEventListener('change', () => {
    existing.value = '0'; const f = file.files && file.files[0];
    if (!f) return;
    if (!['image/jpeg', 'image/png', 'image/webp'].includes(f.type)) { file.value = ''; window.alert('Choose a JPG, PNG, or WebP image.'); return; }
    load(URL.createObjectURL(f));
  });
  width.addEventListener('input', draw); height.addEventListener('input', draw);
  $('ff-min').addEventListener('click', () => { if (image) { scale = Math.max(0.01, scale * 0.9); center(); } });
  $('ff-max').addEventListener('click', () => { if (image) { scale = Math.min(20, scale * 1.1); center(); } });
  $('ff-fit').addEventListener('click', fit); $('ff-center').addEventListener('click', center); $('ff-reset').addEventListener('click', reset);
  $('ff-preview').addEventListener('click', () => { draw(); state.textContent = 'Preview updated'; });
  function point(e) { const r = canvas.getBoundingClientRect(); return { x: (e.clientX - r.left) * canvas.width / r.width, y: (e.clientY - r.top) * canvas.height / r.height }; }
  canvas.addEventListener('pointerdown', e => { if (!image) return; canvas.setPointerCapture(e.pointerId); const p = point(e); start = { px: p.x, py: p.y, x, y }; });
  canvas.addEventListener('pointermove', e => { if (!start) return; const p = point(e); x = start.x + p.x - start.px; y = start.y + p.y - start.py; draw(); });
  canvas.addEventListener('pointerup', () => { start = null; }); canvas.addEventListener('pointercancel', () => { start = null; });
  $('frame-fixer-form').addEventListener('submit', e => {
    const hasSaved = Number(existing.value) > 0, hasUpload = file.files && file.files.length > 0;
    if (!hasSaved && !hasUpload) { e.preventDefault(); window.alert('Choose an image from ECHO or your device first.'); return; }
    const w = frameWidth(), h = frameHeight();
    if (w * h > 12000000) { e.preventDefault(); window.alert('Frame can be at most 12 megapixels.'); return; }
    if (!image) { e.preventDefault(); window.alert('Wait for the image preview to load.'); return; }
    sync(); const button = $('ff-save'); button.disabled = true; button.textContent = 'Saving framed copy…';
  });
  draw();
  if (window.ECHO_FRAME_SOURCE && window.ECHO_FRAME_SOURCE.url) load(window.ECHO_FRAME_SOURCE.url);
})();

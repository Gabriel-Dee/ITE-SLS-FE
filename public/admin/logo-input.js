// Sponsor logo fields (add and edit): previews the chosen image, and turns a PDF into a transparent PNG in the browser
// (first page, blank margins trimmed) before upload. The server still accepts only PNG, JPG and WebP.
const PDFJS = 'https://cdn.jsdelivr.net/npm/pdfjs-dist@6.5.438/build/'; // loaded only when a PDF is picked
const MAX_BYTES = 2 * 1024 * 1024;

// Works on every <input type="file" data-logo id="X"> with a note #X-note and a preview #X-preview (add and edit forms).
for (const input of document.querySelectorAll('input[data-logo]')) setup(input);

function setup(input) {
  const note = document.getElementById(input.id + '-note');
  const preview = document.getElementById(input.id + '-preview');
  const defaultNote = note.textContent;

  function say(text, isError = false) {
    note.textContent = text;
    note.classList.toggle('err', isError);
  }

  function show(file) {
    preview.src = URL.createObjectURL(file);
    preview.hidden = false;
  }

  input.addEventListener('change', async () => {
    const file = input.files[0];
    preview.hidden = true;
    if (!file) return say(defaultNote);
    if (file.type !== 'application/pdf') {
      show(file);
      return say(file.size > MAX_BYTES ? 'That file is over 2 MB. Pick a smaller one.' : defaultNote, file.size > MAX_BYTES);
    }

    say('Turning the PDF into a PNG…');
    try {
      const png = await pdfToPng(file);
      const dt = new DataTransfer();
      dt.items.add(new File([png.blob], file.name.replace(/\.pdf$/i, '') + '.png', { type: 'image/png' }));
      input.files = dt.files; // the form now uploads the PNG instead of the PDF
      show(input.files[0]);
      say(`Done: the PDF's first page is now a ${png.width} × ${png.height} PNG. Check the preview below.`);
    } catch (e) {
      console.error(e);
      input.value = '';
      say("Couldn't read that PDF. Ask the sponsor for a PNG, or export one from the PDF.", true);
    }
  });
}

async function pdfToPng(file) {
  const pdfjs = await import(PDFJS + 'pdf.min.mjs');
  pdfjs.GlobalWorkerOptions.workerSrc = PDFJS + 'pdf.worker.min.mjs';
  const pdf = await pdfjs.getDocument({ data: await file.arrayBuffer() }).promise;
  const page = await pdf.getPage(1);
  const natural = page.getViewport({ scale: 1 });

  // Big enough to stay sharp on the site; step down if the PNG would pass the 2 MB limit.
  for (const width of [1600, 1000, 600]) {
    const viewport = page.getViewport({ scale: width / natural.width });
    const canvas = document.createElement('canvas');
    canvas.width = Math.ceil(viewport.width);
    canvas.height = Math.ceil(viewport.height);
    // Render on white like a PDF viewer (a transparent canvas turns some PDFs' masked logos black), then make the white transparent.
    await page.render({ canvas, viewport }).promise;
    whiteToAlpha(canvas);
    const out = trim(canvas);
    const blob = await new Promise((resolve) => out.toBlob(resolve, 'image/png'));
    if (blob && blob.size <= MAX_BYTES) return { blob, width: out.width, height: out.height };
  }
  throw new Error('PNG over 2 MB even at 600 px wide');
}

// "Color to alpha" for white: white becomes transparent and anti-aliased edges keep their true color.
// ponytail: white shapes inside a logo (white text on a colored box) turn see-through too; ask for a PNG for those.
function whiteToAlpha(canvas) {
  const ctx = canvas.getContext('2d');
  const img = ctx.getImageData(0, 0, canvas.width, canvas.height);
  const d = img.data;
  for (let i = 0; i < d.length; i += 4) {
    const a = Math.max(255 - d[i], 255 - d[i + 1], 255 - d[i + 2]); // how far from white
    if (a === 0) { d[i + 3] = 0; continue; }
    for (let c = 0; c < 3; c++) d[i + c] = Math.round(255 - (255 - d[i + c]) * 255 / a);
    d[i + 3] = a;
  }
  ctx.putImageData(img, 0, 0);
}

// Crops away transparent margins, keeping a small pad.
function trim(canvas) {
  const { width, height } = canvas;
  const data = canvas.getContext('2d').getImageData(0, 0, width, height).data;
  let top = height, left = width, right = -1, bottom = -1;
  for (let y = 0; y < height; y++) {
    for (let x = 0; x < width; x++) {
      const i = (y * width + x) * 4;
      if (data[i + 3] < 10) continue;
      if (x < left) left = x;
      if (x > right) right = x;
      if (y < top) top = y;
      if (y > bottom) bottom = y;
    }
  }
  if (right < 0) return canvas; // blank page: leave as is
  const pad = Math.round(Math.max(width, height) * 0.01);
  left = Math.max(0, left - pad); top = Math.max(0, top - pad);
  right = Math.min(width - 1, right + pad); bottom = Math.min(height - 1, bottom + pad);
  const out = document.createElement('canvas');
  out.width = right - left + 1;
  out.height = bottom - top + 1;
  out.getContext('2d').drawImage(canvas, left, top, out.width, out.height, 0, 0, out.width, out.height);
  return out;
}

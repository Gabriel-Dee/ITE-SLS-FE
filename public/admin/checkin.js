// Check-in page: the search box filters the list as you type, and "Scan ticket" reads a ticket QR with the
// iPad/phone camera (jsQR from jsDelivr, loaded on first scan) and fills in its code. Then one tap on Check in.
const JSQR = 'https://cdn.jsdelivr.net/npm/jsqr@1.4.0/dist/jsQR.js';

const box = document.getElementById('q');
const rows = [...document.querySelectorAll('#checkin-list tr')];
const noMatch = document.getElementById('no-match');

function filter() {
  const q = box.value.trim().toLowerCase();
  const digits = q.replace(/\D/g, '');
  const byCode = digits.length >= 4 && digits.length === q.replace(/\s/g, '').length; // "1234 5678"
  let shown = 0;
  for (const tr of rows) {
    const hit = !q || (byCode ? tr.dataset.find.includes(digits) : tr.dataset.find.includes(q));
    tr.hidden = !hit;
    shown += hit;
  }
  if (noMatch) noMatch.hidden = shown > 0;
}
box.addEventListener('input', filter);
filter();

// Scanner
const dialog = document.getElementById('scan-dialog');
const video = document.getElementById('scan-video');
const note = document.getElementById('scan-note');
const canvas = document.createElement('canvas');
let stream = null;

function stop() {
  if (stream) stream.getTracks().forEach((t) => t.stop());
  stream = null;
}

function loadJsQR() {
  if (window.jsQR) return Promise.resolve();
  return new Promise((resolve, reject) => {
    const s = document.createElement('script');
    s.src = JSQR;
    s.onload = resolve;
    s.onerror = () => reject(new Error('jsQR failed to load'));
    document.head.append(s);
  });
}

document.getElementById('scan-btn').addEventListener('click', async () => {
  note.textContent = 'Starting the camera…';
  note.classList.remove('err');
  video.hidden = false;
  dialog.showModal();
  try {
    await loadJsQR();
    stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
    video.srcObject = stream;
    await video.play();
    note.textContent = 'Point the camera at the QR code on the ticket.';
    requestAnimationFrame(tick);
  } catch (e) {
    console.error(e);
    stop();
    video.hidden = true;
    note.textContent = "Couldn't open the camera. Allow camera access for this site in Safari (aA button > Website Settings), or type the name instead.";
    note.classList.add('err');
  }
});

function tick() {
  if (!stream) return;
  if (video.readyState === video.HAVE_ENOUGH_DATA) {
    canvas.width = video.videoWidth;
    canvas.height = video.videoHeight;
    const ctx = canvas.getContext('2d', { willReadFrequently: true });
    ctx.drawImage(video, 0, 0);
    const img = ctx.getImageData(0, 0, canvas.width, canvas.height);
    const code = window.jsQR(img.data, img.width, img.height, { inversionAttempts: 'dontInvert' });
    // Our QRs hold .../index.php?action=checkin&t=12345678; accept a bare 8-digit code too.
    const id = code && (code.data.match(/[?&]t=(\d{8})/) || code.data.match(/^\s*(\d{8})\s*$/));
    if (id) {
      stop();
      dialog.close();
      box.value = id[1].slice(0, 4) + ' ' + id[1].slice(4);
      filter();
      return;
    }
    if (code) note.textContent = "That QR isn't an SLS ticket. Try the one on the ticket.";
  }
  requestAnimationFrame(tick);
}

dialog.addEventListener('close', stop);
document.querySelectorAll('[data-close]').forEach((b) => (b.onclick = () => b.closest('dialog').close()));

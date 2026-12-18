// "Download PDF" on the Tickets page: opens the blank SLS ticket design (tickets/ticket-<type>.pdf, made from
// ITE-SLS-Tickets/design/ticket-template.html) and writes the name, organization, QR and code into it.
// Positions are the template's CSS pixels (page 528×816 px = 396×612 pt), measured from the design.
import { PDFDocument, StandardFonts, rgb } from 'https://cdn.jsdelivr.net/npm/pdf-lib@1.17.1/+esm';
import QRCode from 'https://cdn.jsdelivr.net/npm/qrcode@1.5.4/+esm';

const PT = 0.75;                     // CSS px → PDF points
const CENTER = 264;                  // page center, px
const NAVY = rgb(10 / 255, 35 / 255, 63 / 255);
const SLATE = rgb(42 / 255, 58 / 255, 79 / 255);
// ponytail: positions measured once from the template; if the design moves, re-measure (README, "Tickets").
const NAME = { baseline: 329.5, size: 26, maxWidth: 360 };
const ORG = { baseline: 350.5, size: 13, maxWidth: 360 };
const CODE = { baseline: 581, size: 16, cell: 12.8 };   // SF Mono 16px is 9.6px wide + 3.2px letter-spacing
const QR = { x: 182.39, y: 393.02, size: 163.19 };

const panel = document.getElementById('tickets');

export async function ticketPdf({ id, name, type, org }, checkinBase) {
  const tpl = await fetch(`tickets/ticket-${type.toLowerCase()}.pdf`).then(r => {
    if (!r.ok) throw new Error('Ticket design not found on the server.');
    return r.arrayBuffer();
  });
  const doc = await PDFDocument.load(tpl);
  const page = doc.getPage(0);
  const H = page.getHeight();
  const bold = await doc.embedFont(StandardFonts.HelveticaBold);
  const regular = await doc.embedFont(StandardFonts.Helvetica);

  // Centered text, shrunk to fit; characters the PDF font can't draw (rare scripts) become "?".
  const centered = (text, font, spec, color) => {
    const chars = new Set(font.getCharacterSet());
    text = [...text.normalize('NFC')].map(c => chars.has(c.codePointAt(0)) ? c : '?').join('');
    let size = spec.size;
    while (size > 8 && font.widthOfTextAtSize(text, size) > spec.maxWidth) size -= 0.5;
    const w = font.widthOfTextAtSize(text, size);
    page.drawText(text, { x: (CENTER - w / 2) * PT, y: H - spec.baseline * PT, size: size * PT, font, color });
  };
  centered(name, bold, NAME, NAVY);
  if (org) centered(org, regular, ORG, SLATE);

  // Code "1234 5678" in fixed-width cells, like the monospace in the design.
  const code = id.slice(0, 4) + ' ' + id.slice(4);
  const left = CENTER - (code.length * CODE.cell) / 2;
  [...code].forEach((c, i) => {
    const w = regular.widthOfTextAtSize(c, CODE.size);
    page.drawText(c, { x: (left + i * CODE.cell + (CODE.cell - w) / 2) * PT, y: H - CODE.baseline * PT, size: CODE.size * PT, font: regular, color: NAVY });
  });

  // QR as one vector path (no hairline gaps between squares).
  const { modules } = QRCode.create(checkinBase + id, { errorCorrectionLevel: 'M' });
  let path = '';
  for (let r = 0; r < modules.size; r++) {
    for (let c = 0; c < modules.size; c++) {
      if (!modules.get(r, c)) continue;
      let run = 1;
      while (c + run < modules.size && modules.get(r, c + run)) run++;
      path += `M${c} ${r}h${run}v1h-${run}z`;
      c += run - 1;
    }
  }
  page.drawSvgPath(path, { x: QR.x * PT, y: H - QR.y * PT, scale: (QR.size / modules.size) * PT, color: NAVY });

  doc.setTitle(`SLS 2027 ticket · ${name}`);
  return doc.save();
}

async function download(b) {
  const { pdf: id, name, type, org } = b.dataset;
  const label = b.textContent;
  b.disabled = true;
  b.textContent = 'Making PDF…';
  try {
    const bytes = await ticketPdf({ id, name, type, org }, panel.dataset.checkin);
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob([bytes], { type: 'application/pdf' }));
    const slug = name.normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[^\w]+/g, '-').replace(/^-|-$/g, '');
    a.download = `SLS2027-Ticket-${slug}-${id}.pdf`;
    a.click();
    setTimeout(() => URL.revokeObjectURL(a.href), 10000);
  } catch (e) {
    alert('Could not make the PDF: ' + e.message);
  } finally {
    b.disabled = false;
    b.textContent = label;
  }
}

if (panel) {
  panel.querySelectorAll('[data-pdf]').forEach(b => b.addEventListener('click', () => download(b)));
  const fresh = panel.dataset.download && panel.querySelector(`[data-pdf="${panel.dataset.download}"]`);
  if (fresh) download(fresh);
}

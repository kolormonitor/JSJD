const fs = require('fs');
const path = require('path');
const crypto = require('crypto');
const sharp = require('sharp');

const UPLOAD_DIR = process.env.UPLOAD_DIR || path.join(__dirname, '..', 'uploads');
const MEDIA_DIR = path.join(UPLOAD_DIR, 'media');
const ORIGINALS_DIR = path.join(UPLOAD_DIR, 'originals');
const SIZES = { lg: 2400, md: 1200, sm: 480 };

fs.mkdirSync(MEDIA_DIR, { recursive: true });
fs.mkdirSync(ORIGINALS_DIR, { recursive: true });

function slugifyName(name) {
  return String(name || 'zdjecie')
    .replace(/\.[a-z0-9]+$/i, '')
    .normalize('NFD').replace(/[\u0300-\u036f]/g, '')
    .replace(/ł/g, 'l').replace(/Ł/g, 'L')
    .toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '')
    .slice(0, 60) || 'zdjecie';
}

/** Turn an uploaded image (buffer) into web sizes. Returns {file, width, height}. */
async function processImage(buffer, originalName) {
  const base = `${slugifyName(originalName)}-${crypto.randomBytes(4).toString('hex')}`;
  const img = sharp(buffer, { failOn: 'error' }).rotate();
  const meta = await img.metadata();
  if (!meta.width || !meta.height) throw new Error('To nie jest obraz.');
  const ext = path.extname(originalName || '').toLowerCase() || '.jpg';
  fs.writeFileSync(path.join(ORIGINALS_DIR, base + ext), buffer);
  let width = meta.width;
  let height = meta.height;
  if (meta.orientation && meta.orientation >= 5) [width, height] = [height, width];
  for (const [size, max] of Object.entries(SIZES)) {
    await sharp(buffer).rotate()
      .resize({ width: max, height: max, fit: 'inside', withoutEnlargement: true })
      .webp({ quality: size === 'sm' ? 75 : 82 })
      .toFile(path.join(MEDIA_DIR, `${base}-${size}.webp`));
  }
  return { file: base, width, height };
}

function removeFiles(base) {
  if (!base) return;
  for (const size of Object.keys(SIZES)) {
    fs.rmSync(path.join(MEDIA_DIR, `${base}-${size}.webp`), { force: true });
  }
  for (const f of fs.readdirSync(ORIGINALS_DIR)) {
    if (f.startsWith(`${base}.`)) fs.rmSync(path.join(ORIGINALS_DIR, f), { force: true });
  }
}

/** Public address of an image in a given size. Accepts a media row or null. */
function mediaUrl(media, size = 'lg') {
  if (!media || !media.file) return '';
  return `/uploads/media/${media.file}-${size}.webp`;
}

module.exports = { processImage, removeFiles, mediaUrl, UPLOAD_DIR, SIZES, slugifyName };

/**
 * Brand icon generator — renders every raster from the Mijan bot mark
 * (same 24x24 geometry as resources/views/components/brand-logo.blade.php).
 *
 * Outputs:
 *   public/assets/pwa-icons/brand-icon.svg
 *   public/assets/pwa-icons/icon-512x512.png
 *   public/assets/pwa-icons/icon-192x192.png
 *   public/assets/pwa-icons/icon-maskable-512x512.png
 *   public/assets/pwa-icons/apple-touch-icon.png
 *   public/assets/pwa-icons/favicon.png
 *   public/favicon.ico (16 / 32 / 48)
 *
 * Run: npm run icons
 */
import { mkdir, writeFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import sharp from 'sharp';
import pngToIco from 'png-to-ico';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const outDir = path.join(root, 'public', 'assets', 'pwa-icons');

const GLYPH = `
        <circle cx="12" cy="2.7" r="1.5"/>
        <path d="M12 4.4v1.2" fill="none" stroke="#fff" stroke-width="1.7" stroke-linecap="round"/>
        <rect x="2.3" y="10.2" width="1.9" height="4.6" rx="0.95" fill-opacity=".85"/>
        <rect x="19.8" y="10.2" width="1.9" height="4.6" rx="0.95" fill-opacity=".85"/>
        <rect x="4.3" y="5.5" width="15.4" height="13.9" rx="4.7" fill-opacity=".2" stroke="#fff" stroke-width="1.7"/>
        <circle cx="9.1" cy="11.9" r="1.45"/>
        <circle cx="14.9" cy="11.9" r="1.45"/>
        <path d="M9.5 16h5" fill="none" stroke="#fff" stroke-width="1.7" stroke-linecap="round"/>`;

const buildSvg = ({ radius, scale, size }) => `<svg xmlns="http://www.w3.org/2000/svg" width="${size}" height="${size}" viewBox="0 0 512 512">
    <defs>
        <linearGradient id="tile" x1="0" y1="0" x2="512" y2="512" gradientUnits="userSpaceOnUse">
            <stop offset="0" stop-color="#10b981"/>
            <stop offset=".5" stop-color="#14b8a6"/>
            <stop offset="1" stop-color="#0891b2"/>
        </linearGradient>
        <radialGradient id="shine" cx="0" cy="0" r="1" gradientUnits="userSpaceOnUse" gradientTransform="translate(118 86) rotate(46) scale(320 210)">
            <stop offset="0" stop-color="#fff" stop-opacity=".42"/>
            <stop offset="1" stop-color="#fff" stop-opacity="0"/>
        </radialGradient>
    </defs>
    <rect width="512" height="512" rx="${radius}" fill="url(#tile)"/>
    <rect width="512" height="512" rx="${radius}" fill="url(#shine)"/>
    <g fill="#fff" transform="translate(256 256) scale(${scale}) translate(-12 -10.6)">${GLYPH}
    </g>
</svg>
`;

// any -> rounded tile (transparent corners) | maskable -> full bleed, glyph inside 80% safe zone | bleed -> full bleed square (apple)
const VARIANTS = {
    any: { radius: 116, scale: 15.79 },
    maskable: { radius: 0, scale: 13.4 },
    bleed: { radius: 0, scale: 15.79 },
};

const raster = (variant, size) => sharp(Buffer.from(buildSvg({ ...VARIANTS[variant], size }))).png().toBuffer();

await mkdir(outDir, { recursive: true });
await writeFile(path.join(outDir, 'brand-icon.svg'), buildSvg({ ...VARIANTS.any, size: 512 }));
console.log('✓ brand-icon.svg');

const TARGETS = [
    ['icon-512x512.png', 'any', 512],
    ['icon-192x192.png', 'any', 192],
    ['icon-maskable-512x512.png', 'maskable', 512],
    ['apple-touch-icon.png', 'bleed', 180],
    ['favicon.png', 'any', 32],
];

for (const [file, variant, size] of TARGETS) {
    await writeFile(path.join(outDir, file), await raster(variant, size));
    console.log(`✓ ${file} (${size}x${size})`);
}

const icoSizes = [16, 32, 48];
const icoFrames = [];
for (const size of icoSizes) icoFrames.push(await raster('any', size));
await writeFile(path.join(root, 'public', 'favicon.ico'), await pngToIco(icoFrames));
console.log(`✓ favicon.ico (${icoSizes.join(' / ')})`);

#!/usr/bin/env node
/**
 * ساخت بسته نصبی قالب جم‌استور (jaamstore.zip) بدون وابستگی خارجی.
 *
 * بسته شامل پوشه `jaamstore/` در ریشه آرشیو است (قرارداد نصب قالب وردپرس)؛
 * پوشه `jaamstore/tests/` و هر `node_modules` از بسته حذف می‌شوند.
 *
 * اجرا از ریشه ریپو:  node tools/build-zip.mjs [مسیر خروجی]
 * پیش‌فرض خروجی:       dist/jaamstore.zip
 */
import { readdirSync, readFileSync, statSync, writeFileSync, mkdirSync } from 'node:fs';
import { dirname, join, relative, resolve, sep } from 'node:path';
import { fileURLToPath } from 'node:url';
import { deflateRawSync } from 'node:zlib';

const repoRoot = join(dirname(fileURLToPath(import.meta.url)), '..');
const themeDir = join(repoRoot, 'jaamstore');
// resolve (نه join) تا مسیر خروجی مطلق مثل $RUNNER_TEMP در CI درست کار کند؛
// join با قطعه مطلق ریست نمی‌شود و فایل را زیر ریپو می‌نوشت.
const outPath = process.argv[2] ? resolve(repoRoot, process.argv[2]) : join(repoRoot, 'dist', 'jaamstore.zip');

const EXCLUDED_DIRS = new Set(['tests', 'node_modules', '.git']);

// ---------- CRC32 ----------
const CRC_TABLE = (() => {
	const t = new Int32Array(256);
	for (let n = 0; n < 256; n++) {
		let c = n;
		for (let k = 0; k < 8; k++) c = c & 1 ? 0xedb88320 ^ (c >>> 1) : c >>> 1;
		t[n] = c;
	}
	return t;
})();
function crc32(buf) {
	let c = 0xffffffff;
	for (let i = 0; i < buf.length; i++) c = CRC_TABLE[(c ^ buf[i]) & 0xff] ^ (c >>> 8);
	return (c ^ 0xffffffff) >>> 0;
}

// ---------- گردآوری فایل‌ها ----------
const entries = []; // {name, data| null(dir), mtime}
function walk(dir, relBase) {
	const names = readdirSync(dir).sort();
	for (const name of names) {
		if (EXCLUDED_DIRS.has(name) && statSync(join(dir, name)).isDirectory()) continue;
		const full = join(dir, name);
		const rel = relBase ? `${relBase}/${name}` : name;
		const st = statSync(full);
		if (st.isDirectory()) {
			entries.push({ name: `jaamstore/${rel}/`, data: null, mtime: st.mtime });
			walk(full, rel);
		} else if (st.isFile()) {
			entries.push({ name: `jaamstore/${rel}`, data: readFileSync(full), mtime: st.mtime });
		}
	}
}
walk(themeDir, '');

function dosDateTime(d) {
	const year = Math.max(d.getFullYear(), 1980);
	const dosDate = ((year - 1980) << 9) | ((d.getMonth() + 1) << 5) | d.getDate();
	const dosTime = (d.getHours() << 11) | (d.getMinutes() << 5) | Math.floor(d.getSeconds() / 2);
	return { dosDate, dosTime };
}

// ---------- ساخت آرشیو ZIP ----------
const chunks = [];
const central = [];
let offset = 0;

for (const e of entries) {
	const nameBuf = Buffer.from(e.name, 'utf8');
	const isDir = e.data === null;
	const raw = isDir ? Buffer.alloc(0) : e.data;
	const crc = crc32(raw);
	const method = isDir ? 0 : 8;
	const stored = isDir ? raw : deflateRawSync(raw, { level: 9 });
	const { dosDate, dosTime } = dosDateTime(e.mtime);

	const local = Buffer.alloc(30);
	local.writeUInt32LE(0x04034b50, 0);
	local.writeUInt16LE(20, 4); // version needed
	local.writeUInt16LE(0x0800, 6); // UTF-8 flag
	local.writeUInt16LE(method, 8);
	local.writeUInt16LE(dosTime, 10);
	local.writeUInt16LE(dosDate, 12);
	local.writeUInt32LE(crc, 14);
	local.writeUInt32LE(stored.length, 18);
	local.writeUInt32LE(raw.length, 22);
	local.writeUInt16LE(nameBuf.length, 26);
	local.writeUInt16LE(0, 28);

	chunks.push(local, nameBuf, stored);

	const cen = Buffer.alloc(46);
	cen.writeUInt32LE(0x02014b50, 0);
	cen.writeUInt16LE((3 << 8) | 20, 4); // made by: unix, 2.0
	cen.writeUInt16LE(20, 6);
	cen.writeUInt16LE(0x0800, 8);
	cen.writeUInt16LE(method, 10);
	cen.writeUInt16LE(dosTime, 12);
	cen.writeUInt16LE(dosDate, 14);
	cen.writeUInt32LE(crc, 16);
	cen.writeUInt32LE(stored.length, 20);
	cen.writeUInt32LE(raw.length, 24);
	cen.writeUInt16LE(nameBuf.length, 28);
	cen.writeUInt32LE(Math.imul(isDir ? 0o40755 : 0o100644, 65536) >>> 0, 38);
	cen.writeUInt32LE(offset, 42);
	central.push(cen, nameBuf);

	offset += 30 + nameBuf.length + stored.length;
}

const centralBuf = Buffer.concat(central);
const eocd = Buffer.alloc(22);
eocd.writeUInt32LE(0x06054b50, 0);
eocd.writeUInt16LE(0, 4);
eocd.writeUInt16LE(0, 6);
eocd.writeUInt16LE(entries.length, 8);
eocd.writeUInt16LE(entries.length, 10);
eocd.writeUInt32LE(centralBuf.length, 12);
eocd.writeUInt32LE(offset, 16);

mkdirSync(dirname(outPath), { recursive: true });
const zip = Buffer.concat([...chunks, centralBuf, eocd]);
writeFileSync(outPath, zip);

const relOut = relative(repoRoot, outPath).split(sep).join('/');
console.log(`[build-zip] ${relOut}: ${entries.length} entries, ${(zip.length / 1024).toFixed(1)} KiB (jaamstore/tests/ excluded)`);

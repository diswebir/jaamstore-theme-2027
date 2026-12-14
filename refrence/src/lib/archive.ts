import { execFile } from 'node:child_process';
import fs, { promises as fsp } from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { promisify } from 'node:util';

export const ARCHIVE_FILENAME = 'jaamstore-project.zip';
export const PREBUILT_ARCHIVE_PATH = path.join(
  process.cwd(),
  'public',
  'downloads',
  ARCHIVE_FILENAME,
);
export const TELEGRAM_MAX_DOCUMENT_BYTES = 50 * 1024 * 1024;

const execFileAsync = promisify(execFile);
const FALLBACK_ARCHIVE_PATH = path.join(os.tmpdir(), ARCHIVE_FILENAME);
const BUILD_SCRIPT_PATH = path.join(process.cwd(), 'scripts', 'build-zip.py');

let inFlightBuild: Promise<string> | null = null;

export type ArchiveInfo = {
  filename: string;
  sizeBytes: number;
  sizeLabel: string;
  fileCount: number | null;
  updatedAt: string;
};

export function formatPersianMegabytes(bytes: number): string {
  const mb = bytes / (1024 * 1024);
  const formatted = new Intl.NumberFormat('fa-IR', {
    minimumFractionDigits: 1,
    maximumFractionDigits: 1,
  }).format(mb);
  return `${formatted} مگابایت`;
}

function readZipEntryCountSync(filePath: string, size: number): number | null {
  if (size < 22) return null;
  const readLen = Math.min(size, 65557);
  const buf = Buffer.allocUnsafe(readLen);
  let fd: number | null = null;
  try {
    fd = fs.openSync(filePath, 'r');
    fs.readSync(fd, buf, 0, readLen, size - readLen);
    for (let i = readLen - 22; i >= 0; i -= 1) {
      if (buf.readUInt32LE(i) === 0x06054b50) {
        const count = buf.readUInt16LE(i + 10);
        return count === 0xffff ? null : count;
      }
    }
  } catch {
    return null;
  } finally {
    if (fd !== null) fs.closeSync(fd);
  }
  return null;
}

export function getPrebuiltArchiveInfo(): ArchiveInfo | null {
  try {
    const stat = fs.statSync(PREBUILT_ARCHIVE_PATH);
    if (stat.isFile() && stat.size > 0) {
      return {
        filename: ARCHIVE_FILENAME,
        sizeBytes: stat.size,
        sizeLabel: formatPersianMegabytes(stat.size),
        fileCount: readZipEntryCountSync(PREBUILT_ARCHIVE_PATH, stat.size),
        updatedAt: stat.mtime.toISOString(),
      };
    }
  } catch {
    // Archive may be generated on demand if not prebuilt yet.
  }
  return null;
}

export function getPrebuiltArchiveSizeLabel(): string {
  return getPrebuiltArchiveInfo()?.sizeLabel ?? '';
}

async function statIfFile(filePath: string) {
  try {
    const stat = await fsp.stat(filePath);
    return stat.isFile() && stat.size > 0 ? stat : null;
  } catch {
    return null;
  }
}

export async function resolveArchive(): Promise<{
  filePath: string;
  size: number;
  mtime: Date;
  fileCount: number | null;
}> {
  const prebuilt = await statIfFile(PREBUILT_ARCHIVE_PATH);
  if (prebuilt) {
    return {
      filePath: PREBUILT_ARCHIVE_PATH,
      size: prebuilt.size,
      mtime: prebuilt.mtime,
      fileCount: readZipEntryCountSync(PREBUILT_ARCHIVE_PATH, prebuilt.size),
    };
  }

  const cached = await statIfFile(FALLBACK_ARCHIVE_PATH);
  if (cached) {
    return {
      filePath: FALLBACK_ARCHIVE_PATH,
      size: cached.size,
      mtime: cached.mtime,
      fileCount: readZipEntryCountSync(FALLBACK_ARCHIVE_PATH, cached.size),
    };
  }

  if (!inFlightBuild) {
    inFlightBuild = execFileAsync('python3', [BUILD_SCRIPT_PATH, FALLBACK_ARCHIVE_PATH], {
      cwd: process.cwd(),
      timeout: 120_000,
    })
      .then(() => FALLBACK_ARCHIVE_PATH)
      .finally(() => {
        inFlightBuild = null;
      });
  }

  const builtPath = await inFlightBuild;
  const built = await statIfFile(builtPath);
  if (!built) {
    throw new Error('Archive generation produced no file');
  }
  return {
    filePath: builtPath,
    size: built.size,
    mtime: built.mtime,
    fileCount: readZipEntryCountSync(builtPath, built.size),
  };
}

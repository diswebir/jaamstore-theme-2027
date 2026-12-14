import { promises as fs } from 'node:fs';
import { NextRequest, NextResponse } from 'next/server';
import { ARCHIVE_FILENAME, formatPersianMegabytes, resolveArchive } from '@/lib/archive';

export const runtime = 'nodejs';
export const dynamic = 'force-dynamic';

function downloadHeaders(size: number): HeadersInit {
  return {
    'Content-Type': 'application/zip',
    'Content-Disposition': `attachment; filename="${ARCHIVE_FILENAME}"`,
    'Content-Length': String(size),
    'Accept-Ranges': 'bytes',
    'Cache-Control': 'no-store',
    'X-Content-Type-Options': 'nosniff',
  };
}

export async function HEAD() {
  try {
    const { size } = await resolveArchive();
    return new Response(null, { status: 200, headers: downloadHeaders(size) });
  } catch {
    return new Response(null, { status: 500 });
  }
}

export async function GET(request: NextRequest) {
  try {
    const { filePath, size, mtime, fileCount } = await resolveArchive();

    if (request.nextUrl.searchParams.get('meta') === '1') {
      return NextResponse.json({
        filename: ARCHIVE_FILENAME,
        sizeBytes: size,
        sizeLabel: formatPersianMegabytes(size),
        fileCount,
        updatedAt: mtime.toISOString(),
      });
    }

    const fileBuffer = await fs.readFile(filePath);
    const bytes = new Uint8Array(fileBuffer);
    return new Response(bytes, { status: 200, headers: downloadHeaders(bytes.byteLength) });
  } catch (error) {
    console.error('Failed to serve project archive:', error);
    return NextResponse.json(
      { error: 'آماده‌سازی فایل زیپ پروژه با خطا روبه‌رو شد. لطفاً دوباره تلاش کنید.' },
      { status: 500 },
    );
  }
}

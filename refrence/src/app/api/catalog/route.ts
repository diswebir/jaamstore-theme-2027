import { NextRequest, NextResponse } from 'next/server';
import { queryCollection } from '@/lib/source-catalog';

export const dynamic = 'force-dynamic';
export async function GET(request: NextRequest) {
  const params = request.nextUrl.searchParams;
  const size = Math.max(1, Math.min(24, Number.parseInt(params.get('limit') || '24', 10) || 24));
  const collection = queryCollection(params, size);
  return NextResponse.json({ ...collection, live: false, snapshot: true });
}

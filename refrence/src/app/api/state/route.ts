import { randomUUID } from 'node:crypto';
import { NextRequest, NextResponse } from 'next/server';
import { eq } from 'drizzle-orm';
import { db } from '@/db';
import { storeSessions } from '@/db/schema';
import { findProduct } from '@/lib/source-catalog';
import { canOrder, type Product } from '@/lib/catalog';
export const dynamic = 'force-dynamic';
const cookieName = 'jaam_session';
function sessionId(request: NextRequest) {
  const id = request.cookies.get(cookieName)?.value;
  return id && /^[a-f0-9-]{36}$/.test(id) ? id : randomUUID();
}
function respond(id: string, data: object) {
  const response = NextResponse.json(data, { headers: { 'Cache-Control': 'private, no-store' } });
  response.cookies.set(cookieName, id, {
    httpOnly: true,
    sameSite: 'lax',
    secure: process.env.NODE_ENV === 'production',
    path: '/',
    maxAge: 60 * 60 * 24 * 90,
  });
  return response;
}
type Ref = string | { slug?: string; product?: { slug: string }; quantity?: number };
function slug(v: Ref) {
  return typeof v === 'string' ? v : v?.slug || v?.product?.slug || '';
}
function normalize(data: unknown) {
  const source = data as { compare?: Ref[]; favorites?: Ref[]; cart?: Ref[] };
  const ids = (a: Ref[] | undefined, limit: number) =>
    Array.from(new Set((Array.isArray(a) ? a : []).slice(0, limit).map(slug))).filter((v) =>
      findProduct(v),
    );
  const cart = (Array.isArray(source.cart) ? source.cart : [])
    .slice(0, 50)
    .map((item) => ({
      slug: slug(item),
      quantity: Math.max(
        1,
        Math.min(20, parseInt(String(typeof item === 'object' ? item?.quantity : 1), 10) || 1),
      ),
    }))
    .filter((i) => {
      const p = findProduct(i.slug);
      return p && canOrder(p);
    });
  return { favorites: ids(source.favorites, 100), compare: ids(source.compare, 4), cart };
}
export async function GET(request: NextRequest) {
  const id = sessionId(request);
  try {
    const [row] = await db.select().from(storeSessions).where(eq(storeSessions.id, id)).limit(1);
    if (!row) return respond(id, { data: null });
    const state = normalize(row.data);
    const products = (slugs: string[]) => slugs.map(findProduct).filter((p): p is Product => !!p);
    return respond(id, {
      data: {
        favorites: products(state.favorites),
        compare: products(state.compare),
        cart: state.cart.map((i) => ({ product: findProduct(i.slug), quantity: i.quantity })),
      },
    });
  } catch {
    return respond(id, { data: null });
  }
}
export async function POST(request: NextRequest) {
  const id = sessionId(request);
  try {
    const data = normalize(await request.json());
    await db
      .insert(storeSessions)
      .values({ id, data })
      .onConflictDoUpdate({ target: storeSessions.id, set: { data, updatedAt: new Date() } });
    return respond(id, { ok: true });
  } catch {
    return NextResponse.json({ error: 'ذخیره اطلاعات ممکن نشد.' }, { status: 500 });
  }
}

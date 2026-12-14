import { randomBytes } from 'node:crypto';
import { NextRequest, NextResponse } from 'next/server';
import { and, eq } from 'drizzle-orm';
import { db } from '@/db';
import { orders } from '@/db/schema';
import { canOrder, latin as normalize } from '@/lib/catalog';
import { findProduct } from '@/lib/source-catalog';

export const dynamic = 'force-dynamic';
export async function POST(request: NextRequest) {
  try {
    const body = await request.json();
    const name = String(body.name || '')
      .trim()
      .slice(0, 100);
    const phone = normalize(String(body.phone || '')).replace(/\s/g, '');
    const address = String(body.address || '')
      .trim()
      .slice(0, 500);
    const items = [];
    if (Array.isArray(body.items) && body.items.length <= 50) {
      for (const entry of body.items) {
        const product = findProduct(String(entry?.product?.slug || ''));
        if (
          !product ||
          !canOrder(product) ||
          !Number.isInteger(entry.quantity) ||
          entry.quantity < 1 ||
          entry.quantity > 20
        )
          return NextResponse.json(
            { error: 'سبد خرید را بازبینی کنید. یکی از کالاها قابل سفارش نیست.' },
            { status: 400 },
          );
        items.push({
          slug: product.slug,
          name: product.name,
          price: product.price,
          quantity: entry.quantity,
        });
      }
    }
    if (
      name.length < 3 ||
      !/^09\d{9}$/.test(phone) ||
      address.length < 10 ||
      !items.length ||
      items.some((item: { slug: string }) => !item.slug)
    )
      return NextResponse.json(
        { error: 'لطفاً نام، شماره موبایل، نشانی و سبد خرید را بررسی کنید.' },
        { status: 400 },
      );
    const total = items.reduce(
      (sum: number, item: { price: number; quantity: number }) => sum + item.price * item.quantity,
      0,
    );
    const code = `JM${Date.now().toString().slice(-7)}${randomBytes(2).toString('hex').toUpperCase()}`;
    await db.insert(orders).values({ code, name, phone, address, items, total });
    return NextResponse.json({ code });
  } catch {
    return NextResponse.json({ error: 'ثبت درخواست ممکن نشد. دوباره تلاش کنید.' }, { status: 500 });
  }
}
export async function GET(request: NextRequest) {
  const code = (request.nextUrl.searchParams.get('code') || '').trim().toUpperCase();
  const phone = normalize(request.nextUrl.searchParams.get('phone') || '').replace(/\s/g, '');
  if (!code || !/^09\d{9}$/.test(phone))
    return NextResponse.json({ error: 'کد پیگیری و شماره موبایل را وارد کنید.' }, { status: 400 });
  const [order] = await db
    .select({ code: orders.code, status: orders.status, createdAt: orders.createdAt, total: orders.total })
    .from(orders)
    .where(and(eq(orders.code, code), eq(orders.phone, phone)))
    .limit(1);
  if (!order) return NextResponse.json({ error: 'درخواستی با این مشخصات پیدا نشد.' }, { status: 404 });
  return NextResponse.json({ order });
}

import { NextRequest, NextResponse } from "next/server";
import articles from "@/data/source-articles.json";
import pages from "@/data/source-pages.json";

export const dynamic = "force-dynamic";
export async function GET(request: NextRequest) {
  const slug = request.nextUrl.searchParams.get("slug") || "";
  if (!slug || slug.length > 200) return NextResponse.json({ article: null });
  const item = [...articles, ...pages].find((entry) => entry.slug === slug);
  return NextResponse.json({ article: item ? { title: item.title, content: item.content, original: item.link } : null });
}

-- ساختار جداول پایگاه داده PostgreSQL برای پروژه جم استور
-- مطابق با فایل src/db/schema.ts (Drizzle ORM)

CREATE TABLE IF NOT EXISTS "store_sessions" (
  "id" text PRIMARY KEY NOT NULL,
  "data" jsonb NOT NULL,
  "updated_at" timestamp with time zone DEFAULT now() NOT NULL
);

CREATE TABLE IF NOT EXISTS "orders" (
  "id" serial PRIMARY KEY NOT NULL,
  "code" text NOT NULL UNIQUE,
  "name" text NOT NULL,
  "phone" text NOT NULL,
  "address" text NOT NULL,
  "items" jsonb NOT NULL,
  "total" bigint NOT NULL,
  "status" text DEFAULT 'در انتظار تماس و تأیید' NOT NULL,
  "created_at" timestamp with time zone DEFAULT now() NOT NULL
);

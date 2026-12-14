import { bigint, jsonb, pgTable, serial, text, timestamp } from "drizzle-orm/pg-core";

export const storeSessions = pgTable("store_sessions", {
  id: text("id").primaryKey(),
  data: jsonb("data").notNull(),
  updatedAt: timestamp("updated_at", { withTimezone: true }).notNull().defaultNow(),
});

export const orders = pgTable("orders", {
  id: serial("id").primaryKey(),
  code: text("code").notNull().unique(),
  name: text("name").notNull(),
  phone: text("phone").notNull(),
  address: text("address").notNull(),
  items: jsonb("items").notNull(),
  total: bigint("total", { mode: "number" }).notNull(),
  status: text("status").notNull().default("در انتظار تماس و تأیید"),
  createdAt: timestamp("created_at", { withTimezone: true }).notNull().defaultNow(),
});

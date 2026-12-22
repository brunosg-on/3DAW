import {
  date,
  index,
  int,
  mysqlEnum,
  mysqlTable,
  text,
  timestamp,
  uniqueIndex,
  varchar,
} from "drizzle-orm/mysql-core";

/** Usuários do fluxo OAuth fornecido pelo starter. */
export const users = mysqlTable("users", {
  id: int("id").autoincrement().primaryKey(),
  openId: varchar("openId", { length: 64 }).notNull().unique(),
  name: text("name"),
  email: varchar("email", { length: 320 }),
  loginMethod: varchar("loginMethod", { length: 64 }),
  role: mysqlEnum("role", ["user", "admin"]).default("user").notNull(),
  createdAt: timestamp("createdAt").defaultNow().notNull(),
  updatedAt: timestamp("updatedAt").defaultNow().onUpdateNow().notNull(),
  lastSignedIn: timestamp("lastSignedIn").defaultNow().notNull(),
});

export type User = typeof users.$inferSelect;
export type InsertUser = typeof users.$inferInsert;

/** Reserva temporária mantida enquanto o responsável habilita o checkout real. */
export const reservations = mysqlTable(
  "reservations",
  {
    confirmationCode: varchar("confirmationCode", { length: 16 }).primaryKey(),
    guestName: varchar("guestName", { length: 120 }).notNull(),
    guestEmail: varchar("guestEmail", { length: 320 }).notNull(),
    roomId: varchar("roomId", { length: 48 }).notNull(),
    bedId: varchar("bedId", { length: 64 }),
    bookingType: mysqlEnum("bookingType", ["bed", "room"]).notNull(),
    checkIn: date("checkIn", { mode: "string" }).notNull(),
    checkOut: date("checkOut", { mode: "string" }).notNull(),
    days: int("days").notNull(),
    guestCount: int("guestCount").notNull(),
    totalCents: int("totalCents").notNull(),
    status: mysqlEnum("status", ["pending_payment", "cancelled", "expired"]).notNull().default("pending_payment"),
    holdExpiresAt: timestamp("holdExpiresAt").notNull(),
    createdAt: timestamp("createdAt").defaultNow().notNull(),
  },
  (table) => [index("reservation_email_created_idx").on(table.guestEmail, table.createdAt)],
);

/** Uma linha por cama e noite; a chave única impede reservas simultâneas conflitantes. */
export const reservationSlots = mysqlTable(
  "reservation_slots",
  {
    id: int("id").autoincrement().primaryKey(),
    confirmationCode: varchar("confirmationCode", { length: 16 }).notNull(),
    bedId: varchar("bedId", { length: 64 }).notNull(),
    stayDate: date("stayDate", { mode: "string" }).notNull(),
  },
  (table) => [
    uniqueIndex("reservation_bed_date_unique").on(table.bedId, table.stayDate),
    index("reservation_slot_code_idx").on(table.confirmationCode),
  ],
);

export type Reservation = typeof reservations.$inferSelect;

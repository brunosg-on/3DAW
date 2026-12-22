import { and, eq, gte, inArray, lt } from "drizzle-orm";
import { TRPCError } from "@trpc/server";
import { nanoid } from "nanoid";
import { getRoom, rooms } from "../shared/catalog";
import { getDb } from "./db";
import { reservationSlots, reservations } from "../drizzle/schema";

const HOLD_MINUTES = 15;
const PROPERTY_TIME_ZONE = "America/Sao_Paulo";

function getDatabase() {
  return getDb().then((db) => {
    if (!db) throw new TRPCError({ code: "INTERNAL_SERVER_ERROR", message: "O banco de dados não está disponível." });
    return db;
  });
}

export function addDays(date: string, days: number) {
  const value = new Date(`${date}T12:00:00.000Z`);
  value.setUTCDate(value.getUTCDate() + days);
  return value.toISOString().slice(0, 10);
}

export function propertyLocalNoon(date: string) {
  const [year, month, day] = date.split("-").map(Number);
  const targetWallTime = Date.UTC(year, month - 1, day, 12, 0, 0);
  const formatter = new Intl.DateTimeFormat("en-CA", {
    timeZone: PROPERTY_TIME_ZONE,
    year: "numeric",
    month: "2-digit",
    day: "2-digit",
    hour: "2-digit",
    minute: "2-digit",
    second: "2-digit",
    hourCycle: "h23",
  });
  let instant = targetWallTime;

  for (let attempt = 0; attempt < 4; attempt += 1) {
    const parts = Object.fromEntries(formatter.formatToParts(new Date(instant)).map((part) => [part.type, part.value]));
    const observedWallTime = Date.UTC(
      Number(parts.year),
      Number(parts.month) - 1,
      Number(parts.day),
      Number(parts.hour),
      Number(parts.minute),
      Number(parts.second),
    );
    const nextInstant = targetWallTime - (observedWallTime - instant);
    if (nextInstant === instant) break;
    instant = nextInstant;
  }

  return new Date(instant);
}

function assertStay(checkIn: string, days: number) {
  const parsed = new Date(`${checkIn}T12:00:00.000Z`);
  if (Number.isNaN(parsed.getTime()) || parsed.toISOString().slice(0, 10) !== checkIn) {
    throw new TRPCError({ code: "BAD_REQUEST", message: "Informe uma data de entrada válida." });
  }
  if (days < 1 || days > 30) {
    throw new TRPCError({ code: "BAD_REQUEST", message: "A estadia deve ter entre 1 e 30 diárias." });
  }
  if (propertyLocalNoon(checkIn).getTime() < Date.now()) {
    throw new TRPCError({ code: "BAD_REQUEST", message: "A data de entrada precisa ser hoje ou uma data futura." });
  }
}

async function expirePaymentHolds(db: NonNullable<Awaited<ReturnType<typeof getDb>>>) {
  const now = new Date();
  const expired = await db
    .select({ confirmationCode: reservations.confirmationCode })
    .from(reservations)
    .where(and(eq(reservations.status, "pending_payment"), lt(reservations.holdExpiresAt, now)));
  const codes = expired.map((item) => item.confirmationCode);
  if (!codes.length) return;

  await db.transaction(async (tx) => {
    await tx.update(reservations).set({ status: "expired" }).where(inArray(reservations.confirmationCode, codes));
    await tx.delete(reservationSlots).where(inArray(reservationSlots.confirmationCode, codes));
  });
}

export async function findAvailability(checkIn: string, days: number) {
  assertStay(checkIn, days);
  const db = await getDatabase();
  const checkOut = addDays(checkIn, days);
  await expirePaymentHolds(db);

  const occupied = await db
    .select({ bedId: reservationSlots.bedId })
    .from(reservationSlots)
    .where(and(gte(reservationSlots.stayDate, checkIn), lt(reservationSlots.stayDate, checkOut)));
  const occupiedBeds = new Set(occupied.map((slot) => slot.bedId));

  return {
    checkIn,
    checkOut,
    days,
    rooms: rooms.map((room) => {
      const beds = room.beds.map((bed) => ({ ...bed, available: !occupiedBeds.has(bed.id) }));
      const availableBedsCount = beds.filter((bed) => bed.available).length;
      return {
        ...room,
        beds,
        availableBedsCount,
        roomAvailable: availableBedsCount === room.capacity,
      };
    }),
  };
}

function getSlotDates(checkIn: string, days: number) {
  return Array.from({ length: days }, (_, index) => addDays(checkIn, index));
}

export async function createReservation(input: {
  guestName: string;
  guestEmail: string;
  roomId: string;
  bedId?: string;
  bookingType: "bed" | "room";
  checkIn: string;
  days: number;
}) {
  assertStay(input.checkIn, input.days);
  const room = getRoom(input.roomId);
  if (!room) throw new TRPCError({ code: "NOT_FOUND", message: "Quarto não encontrado." });

  const bed = input.bookingType === "bed" ? room.beds.find((item) => item.id === input.bedId) : undefined;
  if (input.bookingType === "bed" && !bed) {
    throw new TRPCError({ code: "BAD_REQUEST", message: "Selecione uma cama disponível deste quarto." });
  }
  const selectedBeds = input.bookingType === "room" ? room.beds : [bed!];
  const bedIds = selectedBeds.map((item) => item.id);
  const checkOut = addDays(input.checkIn, input.days);
  const db = await getDatabase();
  await expirePaymentHolds(db);

  const confirmationCode = nanoid(12).toUpperCase();
  const holdExpiresAt = new Date(Date.now() + HOLD_MINUTES * 60 * 1000);
  const totalCents = room.rateCents * input.days * selectedBeds.length;
  const slotRows = getSlotDates(input.checkIn, input.days).flatMap((stayDate) =>
    bedIds.map((bedId) => ({ confirmationCode, bedId, stayDate })),
  );

  try {
    await db.transaction(async (tx) => {
      const conflicts = await tx
        .select({ bedId: reservationSlots.bedId })
        .from(reservationSlots)
        .where(
          and(
            inArray(reservationSlots.bedId, bedIds),
            gte(reservationSlots.stayDate, input.checkIn),
            lt(reservationSlots.stayDate, checkOut),
          ),
        );
      if (conflicts.length) throw new TRPCError({ code: "CONFLICT", message: "Uma ou mais camas acabaram de ser reservadas. Atualize a disponibilidade." });

      await tx.insert(reservations).values({
        confirmationCode,
        guestName: input.guestName.trim(),
        guestEmail: input.guestEmail.trim().toLowerCase(),
        roomId: room.id,
        bedId: input.bookingType === "bed" ? bed!.id : null,
        bookingType: input.bookingType,
        checkIn: input.checkIn,
        checkOut,
        days: input.days,
        guestCount: selectedBeds.length,
        totalCents,
        status: "pending_payment",
        holdExpiresAt,
      });
      await tx.insert(reservationSlots).values(slotRows);
    });
  } catch (error) {
    if (error instanceof TRPCError) throw error;
    const code = (error as { code?: string }).code;
    if (code === "ER_DUP_ENTRY" || code === "1062") {
      throw new TRPCError({ code: "CONFLICT", message: "A disponibilidade mudou enquanto você reservava. Atualize a busca e tente novamente." });
    }
    throw error;
  }

  return {
    confirmationCode,
    guestName: input.guestName.trim(),
    guestEmail: input.guestEmail.trim().toLowerCase(),
    roomId: room.id,
    roomName: room.name,
    bookingType: input.bookingType,
    bedLabel: bed?.label ?? null,
    checkIn: input.checkIn,
    checkOut,
    days: input.days,
    guestCount: selectedBeds.length,
    totalCents,
    status: "pending_payment" as const,
    holdExpiresAt,
    paymentMessage: `Pré-reserva demonstrativa. O checkout com cartão ainda não está ativo; a vaga fica retida por ${HOLD_MINUTES} minutos e não houve cobrança.`,
  };
}

export async function findReservation(guestEmail: string, confirmationCode: string) {
  const db = await getDatabase();
  await expirePaymentHolds(db);
  const normalizedEmail = guestEmail.trim().toLowerCase();
  const normalizedCode = confirmationCode.trim().toUpperCase();
  const [reservation] = await db
    .select()
    .from(reservations)
    .where(and(eq(reservations.guestEmail, normalizedEmail), eq(reservations.confirmationCode, normalizedCode)))
    .limit(1);
  if (!reservation) throw new TRPCError({ code: "NOT_FOUND", message: "Não encontramos uma reserva com esse e-mail e código." });

  return {
    ...reservation,
    roomName: getRoom(reservation.roomId)?.name ?? "Quarto",
    cancellationDeadline: addDays(reservation.checkIn, -3),
    canCancel: reservation.status === "pending_payment" && Date.now() <= propertyLocalNoon(addDays(reservation.checkIn, -3)).getTime(),
  };
}

export async function cancelReservation(guestEmail: string, confirmationCode: string) {
  const db = await getDatabase();
  await expirePaymentHolds(db);
  const normalizedEmail = guestEmail.trim().toLowerCase();
  const normalizedCode = confirmationCode.trim().toUpperCase();
  const [reservation] = await db
    .select()
    .from(reservations)
    .where(and(eq(reservations.guestEmail, normalizedEmail), eq(reservations.confirmationCode, normalizedCode)))
    .limit(1);
  if (!reservation) throw new TRPCError({ code: "NOT_FOUND", message: "Não encontramos uma reserva com esse e-mail e código." });
  if (reservation.status !== "pending_payment") {
    throw new TRPCError({ code: "BAD_REQUEST", message: "Esta reserva não está mais ativa." });
  }

  const cutoff = propertyLocalNoon(addDays(reservation.checkIn, -3)).getTime();
  if (Date.now() > cutoff) {
    throw new TRPCError({ code: "FORBIDDEN", message: "O cancelamento só pode ser feito até três dias antes do início da estadia." });
  }

  await db.transaction(async (tx) => {
    await tx.update(reservations).set({ status: "cancelled" }).where(eq(reservations.confirmationCode, normalizedCode));
    await tx.delete(reservationSlots).where(eq(reservationSlots.confirmationCode, normalizedCode));
  });
  return { success: true as const, confirmationCode: normalizedCode };
}

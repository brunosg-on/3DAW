import { COOKIE_NAME } from "@shared/const";
import { getSessionCookieOptions } from "./_core/cookies";
import { systemRouter } from "./_core/systemRouter";
import { publicProcedure, router } from "./_core/trpc";
import { cancelReservation, createReservation, findAvailability, findReservation } from "./reservationService";
import { z } from "zod";

const dateString = z.string().regex(/^\d{4}-\d{2}-\d{2}$/, "Use uma data válida.");
const emailString = z.string().trim().email("Informe um e-mail válido.").max(320);
const codeString = z.string().trim().min(8).max(16);

export const appRouter = router({
  system: systemRouter,
  auth: router({
    me: publicProcedure.query((opts) => opts.ctx.user),
    logout: publicProcedure.mutation(({ ctx }) => {
      const cookieOptions = getSessionCookieOptions(ctx.req);
      ctx.res.clearCookie(COOKIE_NAME, { ...cookieOptions, maxAge: -1 });
      return { success: true } as const;
    }),
  }),
  stays: router({
    availability: publicProcedure
      .input(z.object({ checkIn: dateString, days: z.number().int().min(1).max(30) }))
      .query(({ input }) => findAvailability(input.checkIn, input.days)),
    reserve: publicProcedure
      .input(
        z.object({
          guestName: z.string().trim().min(2).max(120),
          guestEmail: emailString,
          roomId: z.string().min(1).max(48),
          bedId: z.string().max(64).optional(),
          bookingType: z.enum(["bed", "room"]),
          checkIn: dateString,
          days: z.number().int().min(1).max(30),
        }),
      )
      .mutation(({ input }) => createReservation(input)),
    lookup: publicProcedure
      .input(z.object({ guestEmail: emailString, confirmationCode: codeString }))
      .query(({ input }) => findReservation(input.guestEmail, input.confirmationCode)),
    cancel: publicProcedure
      .input(z.object({ guestEmail: emailString, confirmationCode: codeString }))
      .mutation(({ input }) => cancelReservation(input.guestEmail, input.confirmationCode)),
  }),
});

export type AppRouter = typeof appRouter;

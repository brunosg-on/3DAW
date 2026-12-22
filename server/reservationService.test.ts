import { describe, expect, it } from "vitest";
import { addDays, propertyLocalNoon } from "./reservationService";

describe("horário local da hospedaria", () => {
  it("converte meio-dia de São Paulo para o instante UTC correspondente", () => {
    expect(propertyLocalNoon("2026-12-10").toISOString()).toBe("2026-12-10T15:00:00.000Z");
  });

  it("define o prazo às 12h da data local três dias antes da chegada", () => {
    const cancellationDate = addDays("2026-12-10", -3);
    expect(cancellationDate).toBe("2026-12-07");
    expect(propertyLocalNoon(cancellationDate).toISOString()).toBe("2026-12-07T15:00:00.000Z");
  });

  it("respeita a mudança histórica de horário de verão no fuso", () => {
    expect(propertyLocalNoon("2018-11-04").toISOString()).toBe("2018-11-04T14:00:00.000Z");
  });
});

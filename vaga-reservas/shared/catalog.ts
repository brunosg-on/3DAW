export type BedPosition = "inferior" | "superior";

export type Bed = {
  id: string;
  label: string;
  position: BedPosition;
  near: "porta" | "janela";
  morningSun: boolean;
  roomNoSun: boolean;
};

export type Room = {
  id: string;
  name: string;
  capacity: 4 | 8 | 12;
  bathroom: boolean;
  description: string;
  rateCents: number;
  beds: Bed[];
};

function makeBeds(roomId: string, count: number): Bed[] {
  return Array.from({ length: count }, (_, index) => {
    const number = index + 1;
    const position: BedPosition = number % 2 === 0 ? "superior" : "inferior";
    const near = number % 3 === 0 ? "porta" : "janela";
    const morningSun = roomId !== "quarto-brisa" && near === "janela" && number % 2 === 1;
    const roomNoSun = roomId === "quarto-brisa" || (roomId === "quarto-atelie" && number % 4 === 0);

    return {
      id: `${roomId}-cama-${String(number).padStart(2, "0")}`,
      label: `Cama ${String(number).padStart(2, "0")}`,
      position,
      near,
      morningSun,
      roomNoSun,
    };
  });
}

/** Catálogo ilustrativo para demonstrar a busca; substitua pelos quartos reais da hospedaria. */
export const rooms: Room[] = [
  {
    id: "quarto-atelie",
    name: "Ateliê",
    capacity: 4,
    bathroom: true,
    description: "Quarto tranquilo com luz suave pela manhã e banheiro privativo.",
    rateCents: 8900,
    beds: makeBeds("quarto-atelie", 4),
  },
  {
    id: "quarto-brisa",
    name: "Brisa",
    capacity: 8,
    bathroom: false,
    description: "Um espaço arejado, sem banheiro no quarto, com acesso ao banheiro compartilhado do corredor.",
    rateCents: 6900,
    beds: makeBeds("quarto-brisa", 8),
  },
  {
    id: "quarto-nascente",
    name: "Nascente",
    capacity: 12,
    bathroom: true,
    description: "Quarto amplo com banheiro e algumas camas voltadas para o sol da manhã.",
    rateCents: 5900,
    beds: makeBeds("quarto-nascente", 12),
  },
];

export function getRoom(roomId: string) {
  return rooms.find((room) => room.id === roomId);
}

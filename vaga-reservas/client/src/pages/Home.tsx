import {
  AlertCircle,
  ArrowRight,
  Bath,
  BedDouble,
  CalendarDays,
  Check,
  CheckCircle2,
  ChevronDown,
  Clock3,
  Copy,
  DoorOpen,
  Filter,
  Leaf,
  Mail,
  Minus,
  Plus,
  ShieldCheck,
  Sun,
  Ticket,
  Users,
  X,
} from "lucide-react";
import { useMemo, useState, type FormEvent } from "react";
import { toast } from "sonner";
import { trpc } from "@/lib/trpc";

type BookingChoice = { roomId: string; bedId?: string; bookingType: "bed" | "room" };
type LookupInput = { guestEmail: string; confirmationCode: string };

function localDateString(date: Date) {
  const local = new Date(date.getFullYear(), date.getMonth(), date.getDate(), 12);
  return `${local.getFullYear()}-${String(local.getMonth() + 1).padStart(2, "0")}-${String(local.getDate()).padStart(2, "0")}`;
}

function dateFromISO(value: string) {
  const [year, month, day] = value.split("-").map(Number);
  return new Date(year, month - 1, day, 12);
}

function formatDate(value: string, options?: Intl.DateTimeFormatOptions) {
  return new Intl.DateTimeFormat("pt-BR", options ?? { day: "2-digit", month: "short" }).format(dateFromISO(value));
}

function money(cents: number) {
  return new Intl.NumberFormat("pt-BR", { style: "currency", currency: "BRL" }).format(cents / 100);
}

function tomorrow() {
  const date = new Date();
  date.setDate(date.getDate() + 1);
  return localDateString(date);
}

function durationLabel(days: number) {
  return `${days} ${days === 1 ? "diária" : "diárias"}`;
}

function AppMark() {
  return (
    <a className="brand" href="#top" aria-label="VAGA, início">
      <span className="brand-mark" aria-hidden="true"><BedDouble size={20} strokeWidth={1.8} /></span>
      <span className="brand-word">VAGA<span className="brand-dot">.</span><small>camas & quartos</small></span>
    </a>
  );
}

function BedTags({ bed }: { bed: { position: string; near: string; morningSun: boolean; roomNoSun: boolean } }) {
  return (
    <div className="bed-tags">
      <span>{bed.position === "superior" ? "Beliche de cima" : "Beliche de baixo"}</span>
      <span>perto da {bed.near}</span>
      {bed.morningSun && <span><Sun size={13} /> sol da manhã</span>}
      {bed.roomNoSun && <span>quarto sem sol direto</span>}
    </div>
  );
}

export default function Home() {
  const [searchFields, setSearchFields] = useState({ checkIn: tomorrow(), days: 2 });
  const [search, setSearch] = useState({ checkIn: tomorrow(), days: 2 });
  const [capacityFilter, setCapacityFilter] = useState<"all" | 4 | 8 | 12>("all");
  const [bathroomFilter, setBathroomFilter] = useState<"all" | "yes" | "no">("all");
  const [bookingChoice, setBookingChoice] = useState<BookingChoice | null>(null);
  const [guestName, setGuestName] = useState("");
  const [guestEmail, setGuestEmail] = useState("");
  const [bookedInfo, setBookedInfo] = useState<{
    confirmationCode: string;
    holdExpiresAt: Date;
    paymentMessage: string;
    totalCents: number;
    checkOut: string;
  } | null>(null);
  const [lookupOpen, setLookupOpen] = useState(false);
  const [lookupForm, setLookupForm] = useState<LookupInput>({ guestEmail: "", confirmationCode: "" });
  const [lookupQuery, setLookupQuery] = useState<LookupInput | null>(null);
  const [expandedRooms, setExpandedRooms] = useState<string[]>([]);

  const availability = trpc.stays.availability.useQuery(search, { retry: false, refetchOnWindowFocus: false });
  const utils = trpc.useUtils();
  const reserve = trpc.stays.reserve.useMutation({
    onSuccess: (result) => {
      setBookedInfo({
        confirmationCode: result.confirmationCode,
        holdExpiresAt: new Date(result.holdExpiresAt),
        paymentMessage: result.paymentMessage,
        totalCents: result.totalCents,
        checkOut: result.checkOut,
      });
      setBookingChoice(null);
      setGuestName("");
      setGuestEmail("");
      void utils.stays.availability.invalidate();
    },
    onError: (error) => toast.error(error.message),
  });
  const cancel = trpc.stays.cancel.useMutation({
    onSuccess: () => {
      toast.success("Pré-reserva cancelada e camas liberadas.");
      if (lookupQuery) setLookupQuery({ ...lookupQuery });
      void utils.stays.lookup.invalidate();
      void utils.stays.availability.invalidate();
    },
    onError: (error) => toast.error(error.message),
  });
  const lookup = trpc.stays.lookup.useQuery(lookupQuery ?? { guestEmail: "", confirmationCode: "" }, {
    enabled: Boolean(lookupQuery),
    retry: false,
  });

  const visibleRooms = useMemo(() => (availability.data?.rooms ?? []).filter((room) => {
    const matchesCapacity = capacityFilter === "all" || room.capacity === capacityFilter;
    const matchesBathroom = bathroomFilter === "all" || room.bathroom === (bathroomFilter === "yes");
    return matchesCapacity && matchesBathroom && room.availableBedsCount > 0;
  }), [availability.data?.rooms, capacityFilter, bathroomFilter]);

  const selectedRoom = availability.data?.rooms.find((room) => room.id === bookingChoice?.roomId);
  const selectedBed = selectedRoom?.beds.find((bed) => bed.id === bookingChoice?.bedId);
  const selectedTotal = selectedRoom
    ? selectedRoom.rateCents * search.days * (bookingChoice?.bookingType === "room" ? selectedRoom.capacity : 1)
    : 0;

  function submitSearch(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setSearch({ ...searchFields });
    setBookedInfo(null);
  }

  function submitBooking(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!bookingChoice) return;
    reserve.mutate({
      ...bookingChoice,
      guestName,
      guestEmail,
      checkIn: search.checkIn,
      days: search.days,
    });
  }

  function submitLookup(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setLookupQuery({
      guestEmail: lookupForm.guestEmail.trim(),
      confirmationCode: lookupForm.confirmationCode.trim().toUpperCase(),
    });
  }

  function toggleRoom(roomId: string) {
    setExpandedRooms((current) => current.includes(roomId) ? current.filter((id) => id !== roomId) : [...current, roomId]);
  }

  async function copyCode(code: string) {
    try {
      await navigator.clipboard.writeText(code);
      toast.success("Código copiado.");
    } catch {
      toast.info(`Anote seu código: ${code}`);
    }
  }

  return (
    <div className="site-shell" id="top">
      <header className="topbar">
        <div className="topbar-inner">
          <AppMark />
          <nav className="main-nav" aria-label="Navegação principal">
            <a href="#como-funciona">Como funciona</a>
            <button className="nav-bookings" type="button" onClick={() => { setLookupOpen(true); setLookupQuery(null); }}>
              <Ticket size={16} /> Minhas reservas
            </button>
          </nav>
        </div>
      </header>

      <main>
        <section className="hero">
          <div className="hero-inner">
            <div className="hero-copy">
              <div className="eyebrow"><span className="eyebrow-line" /> HOSPEDAGEM DO SEU JEITO</div>
              <h1>Encontre<br />seu <em>canto.</em></h1>
              <p className="hero-lede">Uma cama boa muda a viagem inteira. Escolha o lugar, veja os detalhes e reserve só pelo tempo que precisar.</p>
              <div className="hero-promise"><span className="promise-icon"><Clock3 size={15} /></span> Diárias sempre das 12h às 12h</div>
            </div>
            <div className="hero-art" aria-label="Ilustração abstrata de uma hospedaria acolhedora">
              <div className="art-sun" />
              <div className="art-window"><span /></div>
              <div className="art-plant plant-left"><i /><i /><i /></div>
              <div className="art-bed"><div className="art-pillow" /><div className="art-blanket" /><div className="art-bed-foot" /></div>
              <div className="art-plant plant-right"><i /><i /><i /></div>
              <div className="art-caption"><span>01 / 03</span><b>Um lugar com a sua cara</b></div>
              <div className="art-stamp"><Leaf size={17} /><span>viaje<br />leve</span></div>
            </div>
          </div>
          <div className="hero-bottom"><span>FEITO PARA QUEM GOSTA DE IR</span><span className="hero-bottom-rule" /><span>COM CALMA, COM LIBERDADE</span></div>
        </section>

        <section className="search-section" aria-label="Buscar disponibilidade">
          <form className="search-panel" onSubmit={submitSearch}>
            <label className="search-field">
              <span className="field-label"><CalendarDays size={14} /> CHEGADA</span>
              <input
                type="date"
                min={tomorrow()}
                value={searchFields.checkIn}
                onChange={(event) => setSearchFields((current) => ({ ...current, checkIn: event.target.value }))}
                required
                aria-label="Data de chegada"
              />
            </label>
            <span className="search-divider" />
            <div className="search-field days-field">
              <span className="field-label"><Clock3 size={14} /> TEMPO DE ESTADIA</span>
              <div className="day-stepper">
                <button type="button" aria-label="Diminuir diárias" onClick={() => setSearchFields((current) => ({ ...current, days: Math.max(1, current.days - 1) }))}><Minus size={14} /></button>
                <span><b>{searchFields.days}</b> {searchFields.days === 1 ? "diária" : "diárias"}</span>
                <button type="button" aria-label="Aumentar diárias" onClick={() => setSearchFields((current) => ({ ...current, days: Math.min(30, current.days + 1) }))}><Plus size={14} /></button>
              </div>
            </div>
            <button className="search-submit" type="submit">Ver disponibilidade <ArrowRight size={17} /></button>
          </form>
          <div className="search-footnote"><span>Entrada {formatDate(search.checkIn, { day: "2-digit", month: "long" })}, às 12h</span><span className="footnote-dot">·</span><span>Saída {availability.data ? formatDate(availability.data.checkOut, { day: "2-digit", month: "long" }) : "calculada ao buscar"}, às 12h</span></div>
        </section>

        <section className="results-section" id="vagas">
          <div className="results-heading">
            <div>
              <div className="eyebrow"><span className="eyebrow-line" /> SUA PRÓXIMA ESTADIA</div>
              <h2>Espaços que <em>combinam</em></h2>
              <p className="results-subtitle">Disponíveis por {durationLabel(search.days)} · {formatDate(search.checkIn, { day: "2-digit", month: "long" })} a {availability.data ? formatDate(availability.data.checkOut, { day: "2-digit", month: "long" }) : "—"}</p>
            </div>
            <div className="results-count"><b>{visibleRooms.reduce((sum, room) => sum + room.availableBedsCount, 0)}</b><span>camas disponíveis</span></div>
          </div>

          <div className="catalog-layout">
            <aside className="filter-panel" aria-label="Filtros de quartos">
              <div className="filter-title"><Filter size={15} /> Refinar busca</div>
              <div className="filter-group">
                <span className="filter-label">Tamanho do quarto</span>
                <div className="filter-options">
                  {(["all", 4, 8, 12] as const).map((capacity) => (
                    <button key={capacity} type="button" className={`filter-chip ${capacityFilter === capacity ? "active" : ""}`} onClick={() => setCapacityFilter(capacity)}>
                      {capacity === "all" ? "Todos" : `${capacity} vagas`}
                    </button>
                  ))}
                </div>
              </div>
              <div className="filter-group">
                <span className="filter-label">Banheiro no quarto</span>
                <div className="filter-options vertical-options">
                  {([ ["all", "Tanto faz"], ["yes", "Com banheiro"], ["no", "Sem banheiro"] ] as const).map(([value, label]) => (
                    <button key={value} type="button" className={`radio-filter ${bathroomFilter === value ? "selected" : ""}`} onClick={() => setBathroomFilter(value)}>
                      <span className="radio-dot">{bathroomFilter === value && <i />}</span>{label}
                    </button>
                  ))}
                </div>
              </div>
              <div className="filter-note"><Bath size={16} /><span>4 e 12 vagas incluem banheiro. O quarto de 8 vagas usa o banheiro compartilhado.</span></div>
              <div className="filter-demo"><AlertCircle size={14} /><span>Quartos e tarifas ilustrativos nesta demonstração.</span></div>
            </aside>

            <div className="room-list">
              {availability.isLoading && <div className="state-card"><span className="loading-orbit" /><div><b>Buscando seu próximo canto…</b><p>Conferindo as vagas para todo o período.</p></div></div>}
              {availability.error && <div className="state-card error-state"><AlertCircle size={22} /><div><b>Não conseguimos carregar a disponibilidade.</b><p>{availability.error.message}</p><button className="text-button" type="button" onClick={() => void availability.refetch()}>Tentar de novo <ArrowRight size={14} /></button></div></div>}
              {!availability.isLoading && !availability.error && visibleRooms.length === 0 && <div className="state-card empty-state"><BedDouble size={26} /><div><b>Não há camas com esses filtros para este período.</b><p>Experimente outras datas, tamanho de quarto ou disponibilidade de banheiro.</p><button className="text-button" type="button" onClick={() => { setCapacityFilter("all"); setBathroomFilter("all"); }}>Limpar filtros <ArrowRight size={14} /></button></div></div>}

              {!availability.isLoading && !availability.error && visibleRooms.map((room, index) => {
                const expanded = expandedRooms.includes(room.id);
                const freeBeds = room.beds.filter((bed) => bed.available);
                return (
                  <article className="room-card" key={room.id}>
                    <div className={`room-visual room-visual-${index + 1}`}>
                      <div className="room-visual-shape"><BedDouble size={32} strokeWidth={1.3} /></div>
                      <span className="room-number">QUARTO 0{index + 1}</span>
                      <span className="room-capacity"><Users size={13} /> {room.capacity} vagas</span>
                      <div className="room-visual-sun"><Sun size={16} /></div>
                    </div>
                    <div className="room-main">
                      <div className="room-heading-row">
                        <div>
                          <div className="room-kicker">QUARTO COMPARTILHADO</div>
                          <h3>{room.name}</h3>
                        </div>
                        <span className="availability-pill"><i /> {room.availableBedsCount} {room.availableBedsCount === 1 ? "cama livre" : "camas livres"}</span>
                      </div>
                      <p className="room-description">{room.description}</p>
                      <div className="room-amenities">
                        <span><Users size={14} /> Até {room.capacity} pessoas</span>
                        <span className={room.bathroom ? "amenity-highlight" : ""}><Bath size={14} /> {room.bathroom ? "Banheiro no quarto" : "Banheiro compartilhado"}</span>
                        <span><Sun size={14} /> {room.beds.some((bed) => bed.morningSun) ? "Sol da manhã" : "Sem sol direto"}</span>
                      </div>
                      <div className="room-price-row">
                        <div><b>{money(room.rateCents)}</b><span> / cama · noite <i>tarifa de exemplo</i></span></div>
                        <span className="room-total-example">{durationLabel(search.days)} a partir de <b>{money(room.rateCents * search.days)}</b></span>
                      </div>
                      <div className="room-actions">
                        <button className="outline-action" type="button" onClick={() => toggleRoom(room.id)}>
                          Ver camas e detalhes <ChevronDown className={expanded ? "rotate-icon" : ""} size={16} />
                        </button>
                        {room.roomAvailable ? (
                          <button className="room-action" type="button" onClick={() => { setBookingChoice({ roomId: room.id, bookingType: "room" }); setBookedInfo(null); }}>
                            Reservar quarto inteiro <ArrowRight size={16} />
                          </button>
                        ) : <span className="full-room-note">Quarto inteiro indisponível</span>}
                      </div>
                      {expanded && (
                        <div className="beds-grid">
                          {room.beds.map((bed) => (
                            <div className={`bed-option ${bed.available ? "" : "bed-unavailable"}`} key={bed.id}>
                              <div className="bed-option-head"><BedDouble size={17} /><b>{bed.label}</b><span>{bed.available ? "Livre" : "Ocupada"}</span></div>
                              <BedTags bed={bed} />
                              <button type="button" disabled={!bed.available} onClick={() => { setBookingChoice({ roomId: room.id, bedId: bed.id, bookingType: "bed" }); setBookedInfo(null); }}>
                                {bed.available ? "Escolher esta cama" : "Indisponível"}<ArrowRight size={14} />
                              </button>
                            </div>
                          ))}
                        </div>
                      )}
                    </div>
                  </article>
                );
              })}
            </div>
          </div>
        </section>

        <section className="midday-band" id="como-funciona">
          <div className="midday-icon"><Clock3 size={20} /></div>
          <div><span>SEM SURPRESAS COM O HORÁRIO</span><h3>Chega ao meio-dia.<br /><em>Vai embora ao meio-dia.</em></h3></div>
          <div className="midday-rule" />
          <p>Cada diária começa às 12h no horário local da hospedaria (America/São_Paulo) e termina às 12h. A saída é calculada pelo número de diárias.</p>
        </section>

        <section className="trust-strip">
          <div><ShieldCheck size={21} /><span><b>Escolha transparente</b><small>Detalhes de cada cama à vista</small></span></div>
          <div><Clock3 size={21} /><span><b>Seu tempo, seu ritmo</b><small>De uma diária a um mês</small></span></div>
          <div><Leaf size={21} /><span><b>Viaje mais leve</b><small>Um espaço que acolhe</small></span></div>
        </section>
      </main>

      <footer className="footer"><AppMark /><span>Um bom lugar faz parte da viagem.</span><small>VAGA · protótipo de reservas</small></footer>

      {bookingChoice && selectedRoom && (
        <div className="overlay" role="presentation" onMouseDown={(event) => { if (event.target === event.currentTarget) setBookingChoice(null); }}>
          <section className="dialog booking-dialog" role="dialog" aria-modal="true" aria-labelledby="booking-title">
            <button className="dialog-close" type="button" aria-label="Fechar" onClick={() => setBookingChoice(null)}><X size={19} /></button>
            <div className="dialog-eyebrow">SUA ESCOLHA</div>
            <h2 id="booking-title">Quase <em>lá.</em></h2>
            <div className="booking-summary">
              <span className="booking-summary-icon"><BedDouble size={22} /></span>
              <div><b>{bookingChoice.bookingType === "room" ? `Quarto ${selectedRoom.name} inteiro` : `${selectedBed?.label} · quarto ${selectedRoom.name}`}</b><small>{selectedRoom.capacity} vagas · {selectedRoom.bathroom ? "com banheiro" : "banheiro compartilhado"}</small></div>
            </div>
            <div className="stay-summary">
              <span><small>CHEGADA</small><b>{formatDate(search.checkIn, { day: "2-digit", month: "short", year: "numeric" })} · 12h</b></span>
              <ArrowRight size={15} />
              <span><small>SAÍDA</small><b>{availability.data ? formatDate(availability.data.checkOut, { day: "2-digit", month: "short", year: "numeric" }) : "—"} · 12h</b></span>
            </div>
            <div className="booking-total"><span>{durationLabel(search.days)} · {bookingChoice.bookingType === "room" ? `${selectedRoom.capacity} camas` : "1 cama"}</span><b>{money(selectedTotal)}</b><small>Valor ilustrativo · sujeito à confirmação pelo estabelecimento</small></div>
            <form onSubmit={submitBooking} className="booking-form">
              <label>Seu nome<input value={guestName} onChange={(event) => setGuestName(event.target.value)} placeholder="Como podemos te chamar?" autoComplete="name" required minLength={2} maxLength={120} /></label>
              <label>Seu e-mail<input type="email" value={guestEmail} onChange={(event) => setGuestEmail(event.target.value)} placeholder="voce@exemplo.com" autoComplete="email" required /></label>
              <div className="payment-notice"><AlertCircle size={17} /><span><b>Pagamento com cartão ainda não ativo.</b> Esta ação cria uma pré-reserva demonstrativa por 15 minutos. Nenhuma cobrança será feita.</span></div>
              <button className="primary-action wide-action" type="submit" disabled={reserve.isPending}>
                {reserve.isPending ? "Guardando sua escolha…" : "Criar pré-reserva demonstrativa"}<ArrowRight size={17} />
              </button>
              <p className="privacy-note"><ShieldCheck size={13} /> Não pedimos nem armazenamos dados do seu cartão.</p>
            </form>
          </section>
        </div>
      )}

      {bookedInfo && (
        <div className="overlay" role="presentation" onMouseDown={(event) => { if (event.target === event.currentTarget) setBookedInfo(null); }}>
          <section className="dialog success-dialog" role="dialog" aria-modal="true" aria-labelledby="success-title">
            <button className="dialog-close" type="button" aria-label="Fechar" onClick={() => setBookedInfo(null)}><X size={19} /></button>
            <div className="success-mark"><CheckCircle2 size={34} /></div>
            <div className="dialog-eyebrow">PRÉ-RESERVA CRIADA</div>
            <h2 id="success-title">Seu canto está<br /><em>guardado por 15 min.</em></h2>
            <p className="success-copy">A cobrança não foi realizada. Quando o pagamento com cartão estiver configurado, esta etapa poderá ser concluída com segurança.</p>
            <div className="confirmation-code"><span><small>CÓDIGO DA PRÉ-RESERVA</small><b>{bookedInfo.confirmationCode}</b></span><button type="button" aria-label="Copiar código" onClick={() => void copyCode(bookedInfo.confirmationCode)}><Copy size={16} /></button></div>
            <div className="success-total"><span>Total ilustrativo</span><b>{money(bookedInfo.totalCents)}</b></div>
            <div className="hold-alert"><Clock3 size={16} /><span>{bookedInfo.paymentMessage}</span></div>
            <button className="primary-action wide-action" type="button" onClick={() => { setBookedInfo(null); setLookupOpen(true); setLookupForm((current) => ({ ...current, confirmationCode: bookedInfo.confirmationCode })); setLookupQuery(null); }}>Consultar esta pré-reserva <ArrowRight size={16} /></button>
          </section>
        </div>
      )}

      {lookupOpen && (
        <div className="overlay" role="presentation" onMouseDown={(event) => { if (event.target === event.currentTarget) setLookupOpen(false); }}>
          <section className="dialog lookup-dialog" role="dialog" aria-modal="true" aria-labelledby="lookup-title">
            <button className="dialog-close" type="button" aria-label="Fechar" onClick={() => { setLookupOpen(false); setLookupQuery(null); }}><X size={19} /></button>
            <div className="dialog-eyebrow">ÁREA DO VIAJANTE</div>
            <h2 id="lookup-title">Suas <em>reservas.</em></h2>
            <p className="dialog-intro">Informe o e-mail usado e o código recebido ao criar a pré-reserva.</p>
            <form className="lookup-form" onSubmit={submitLookup}>
              <label><span><Mail size={14} /> E-MAIL</span><input type="email" value={lookupForm.guestEmail} onChange={(event) => setLookupForm((current) => ({ ...current, guestEmail: event.target.value }))} required placeholder="voce@exemplo.com" /></label>
              <label><span><Ticket size={14} /> CÓDIGO DA RESERVA</span><input value={lookupForm.confirmationCode} onChange={(event) => setLookupForm((current) => ({ ...current, confirmationCode: event.target.value.toUpperCase() }))} required minLength={8} maxLength={16} placeholder="Ex.: ABC123XYZ" /></label>
              <button className="primary-action wide-action" type="submit">Buscar reserva <ArrowRight size={16} /></button>
            </form>
            {lookup.isFetching && <div className="lookup-state"><span className="loading-orbit" /> Procurando sua reserva…</div>}
            {lookup.error && lookupQuery && <div className="inline-error"><AlertCircle size={16} />{lookup.error.message}</div>}
            {lookup.data && (
              <div className="lookup-result">
                <div className="lookup-result-top"><div><span className="dialog-eyebrow">CÓDIGO {lookup.data.confirmationCode}</span><b>Quarto {lookup.data.roomName}</b></div><span className={`status-tag status-${lookup.data.status}`}>{lookup.data.status === "pending_payment" ? "Pagamento pendente" : lookup.data.status === "cancelled" ? "Cancelada" : "Expirada"}</span></div>
                <div className="lookup-details"><span><small>ESTADIA</small><b>{formatDate(lookup.data.checkIn)} às 12h — {formatDate(lookup.data.checkOut)} às 12h</b></span><span><small>DURAÇÃO</small><b>{durationLabel(lookup.data.days)}</b></span><span><small>TOTAL ILUSTRATIVO</small><b>{money(lookup.data.totalCents)}</b></span></div>
                {lookup.data.status === "pending_payment" && <div className="hold-alert"><Clock3 size={16} /><span>Pré-reserva sem pagamento confirmado. A retenção termina às {new Intl.DateTimeFormat("pt-BR", { hour: "2-digit", minute: "2-digit" }).format(new Date(lookup.data.holdExpiresAt))}.</span></div>}
                {lookup.data.canCancel && <button className="cancel-action" type="button" disabled={cancel.isPending} onClick={() => cancel.mutate({ guestEmail: lookupForm.guestEmail, confirmationCode: lookupForm.confirmationCode })}>{cancel.isPending ? "Cancelando…" : "Cancelar pré-reserva"}</button>}
                {lookup.data.status === "pending_payment" && <p className="cancel-deadline"><Clock3 size={14} /> {lookup.data.canCancel ? "Você pode cancelar até" : "O prazo de cancelamento terminou em"} {formatDate(lookup.data.cancellationDeadline, { day: "2-digit", month: "long" })}, às 12h no horário da hospedaria.</p>}
              </div>
            )}
            <p className="privacy-note"><ShieldCheck size={13} /> Seus dados são usados somente para localizar esta reserva.</p>
          </section>
        </div>
      )}
    </div>
  );
}

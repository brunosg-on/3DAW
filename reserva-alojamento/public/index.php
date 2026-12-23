<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';

$pdo = db();
$error = '';
$notice = '';
$confirmation = $_SESSION['confirmation'] ?? null;
$today = new DateTimeImmutable('today');
$defaultDate = $today->modify('+1 day')->format('Y-m-d');
$startInput = (string)($_GET['start'] ?? $_POST['start'] ?? $defaultDate);
$daysInput = (string)($_GET['days'] ?? $_POST['days'] ?? '1');
$bath = (string)($_GET['bath'] ?? $_POST['bath'] ?? 'any');
if (!in_array($bath, ['any', 'yes', 'no'], true)) $bath = 'any';
$searched = isset($_GET['search']) || (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && (($_POST['action'] ?? '') === 'reserve'));
$startTs = 0;
$endTs = 0;
$nights = 0;
$availableBeds = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verifyCsrf();
        $action = (string)($_POST['action'] ?? '');
        if ($action === 'reserve') {
            [$startTs, $endTs, $nights] = parseStay($startInput, $daysInput);
            $selectedBeds = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['beds'] ?? [])), fn($id) => $id > 0)));
            $selectedRooms = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['rooms'] ?? [])), fn($id) => $id > 0)));
            $guestName = trim((string)($_POST['guest_name'] ?? ''));
            $guestEmail = trim((string)($_POST['guest_email'] ?? ''));
            if (textLength($guestName) < 2 || textLength($guestName) > 120) throw new InvalidArgumentException('Informe seu nome (2 a 120 caracteres).');
            if (textLength($guestEmail) > 190 || !filter_var($guestEmail, FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('Informe um e-mail válido.');
            if (!$selectedBeds && !$selectedRooms) throw new InvalidArgumentException('Selecione ao menos uma vaga ou um quarto inteiro.');

            $pdo->exec('BEGIN IMMEDIATE TRANSACTION');
            $availableNow = availability($pdo, $startTs, $endTs);
            $availableById = [];
            foreach ($availableNow as $bed) $availableById[(int)$bed['id']] = $bed;
            $finalBedIds = $selectedBeds;
            foreach ($selectedRooms as $roomId) {
                $roomStmt = $pdo->prepare('SELECT id, capacity FROM rooms WHERE id = ?');
                $roomStmt->execute([$roomId]);
                $room = $roomStmt->fetch();
                if (!$room) throw new InvalidArgumentException('Um dos quartos selecionados não existe mais.');
                $bedsStmt = $pdo->prepare('SELECT id FROM beds WHERE room_id = ? ORDER BY id');
                $bedsStmt->execute([$roomId]);
                $roomBedIds = array_map('intval', array_column($bedsStmt->fetchAll(), 'id'));
                if (count($roomBedIds) !== (int)$room['capacity']) throw new RuntimeException('O inventário do quarto precisa ser revisado.');
                foreach ($roomBedIds as $bedId) {
                    if (!isset($availableById[$bedId])) throw new RuntimeException('O quarto inteiro deixou de estar disponível para esse período. Atualize a busca.');
                }
                $finalBedIds = array_merge($finalBedIds, $roomBedIds);
            }
            $finalBedIds = array_values(array_unique($finalBedIds));
            foreach ($finalBedIds as $bedId) {
                if (!isset($availableById[$bedId])) throw new RuntimeException('Uma vaga selecionada não está mais disponível. Atualize a busca.');
            }
            if (count($finalBedIds) > 60) throw new InvalidArgumentException('A reserva pode conter no máximo 60 vagas.');

            $code = strtoupper(bin2hex(random_bytes(5)));
            $cancelKey = bin2hex(random_bytes(24));
            $createdAt = time();
            $expiresAt = $createdAt + 15 * 60;
            $insert = $pdo->prepare("INSERT INTO reservations(public_code, access_key_hash, guest_name, guest_email, starts_at, ends_at, status, payment_status, expires_at, created_at) VALUES (?, ?, ?, ?, ?, ?, 'AWAITING_PAYMENT', 'NOT_CONFIGURED', ?, ?)");
            $insert->execute([$code, hash('sha256', $cancelKey), $guestName, $guestEmail, $startTs, $endTs, $expiresAt, $createdAt]);
            $reservationId = (int)$pdo->lastInsertId();
            $itemInsert = $pdo->prepare('INSERT INTO reservation_items(reservation_id, bed_id, nightly_price_cents) VALUES (?, ?, ?)');
            $totalCents = 0;
            foreach ($finalBedIds as $bedId) {
                $unit = $availableById[$bedId];
                $itemInsert->execute([$reservationId, $bedId, (int)$unit['price_cents']]);
                $totalCents += (int)$unit['price_cents'] * $nights;
            }
            $pdo->exec('COMMIT');
            $_SESSION['confirmation'] = [
                'code' => $code,
                'key' => $cancelKey,
                'name' => $guestName,
                'email' => $guestEmail,
                'start' => $startTs,
                'end' => $endTs,
                'nights' => $nights,
                'beds' => count($finalBedIds),
                'total' => $totalCents,
                'expires' => $expiresAt,
            ];
            header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?') . '?start=' . urlencode($startInput) . '&days=' . urlencode($daysInput) . '&bath=' . urlencode($bath) . '&search=1');
            exit;
        }
        if ($action === 'cancel') {
            $code = strtoupper(trim((string)($_POST['booking_code'] ?? '')));
            $key = trim((string)($_POST['cancel_key'] ?? ''));
            $stmt = $pdo->prepare('SELECT * FROM reservations WHERE public_code = ?');
            $stmt->execute([$code]);
            $reservation = $stmt->fetch();
            if (!$reservation || strlen($key) < 32 || !hash_equals($reservation['access_key_hash'], hash('sha256', $key))) {
                throw new RuntimeException('Código de reserva ou chave de cancelamento inválidos.');
            }
            if (in_array($reservation['status'], ['CANCELLED', 'EXPIRED'], true)) throw new RuntimeException('Esta reserva já está cancelada ou expirada.');
            $deadline = (int)$reservation['starts_at'] - 3 * 86400;
            if (time() > $deadline) throw new RuntimeException('O prazo de cancelamento terminou. O cancelamento só pode ser feito até 72 horas antes do início.');
            $update = $pdo->prepare("UPDATE reservations SET status = 'CANCELLED' WHERE id = ? AND status IN ('AWAITING_PAYMENT', 'CONFIRMED')");
            $update->execute([(int)$reservation['id']]);
            $notice = 'Reserva ' . $code . ' cancelada. Se houver pagamento processado pelo provedor, o estorno deverá ser tratado conforme a política do estabelecimento e do provedor.';
            if (($confirmation['code'] ?? '') === $code) {
                unset($_SESSION['confirmation']);
                $confirmation = null;
            }
        }
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $error = $exception->getMessage();
    }
}

if ($searched && !$error) {
    try {
        [$startTs, $endTs, $nights] = parseStay($startInput, $daysInput);
        $availableBeds = availability($pdo, $startTs, $endTs, $bath);
    } catch (Throwable $exception) {
        $error = $exception->getMessage();
        $searched = false;
    }
}

$grouped = [];
foreach ($availableBeds as $bed) $grouped[(int)$bed['room_id']][] = $bed;

?><!doctype html>
<html lang="pt-BR">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="description" content="Consulte disponibilidade e solicite a reserva de vagas e quartos por período.">
  <title>Reserva de vagas e quartos</title>
  <link rel="stylesheet" href="assets/app.css">
</head>
<body>
<header class="topbar">
  <div class="brand"><span class="brand-mark">R</span><span>Reserva<span class="brand-light">Fácil</span></span></div>
  <a class="top-link" href="#consultar">Consultar disponibilidade <span aria-hidden="true">↗</span></a>
</header>
<main>
  <section class="hero">
    <div class="hero-copy">
      <p class="eyebrow">HOSPEDAGEM · RESERVAS POR PERÍODO</p>
      <h1>Seu espaço,<br><span>no seu tempo.</span></h1>
      <p class="hero-text">Encontre uma vaga ou reserve um quarto inteiro. Compare as características de cada cama antes de escolher.</p>
      <div class="hero-points"><span>✓ Entrada e saída ao meio-dia</span><span>✓ Disponibilidade atualizada</span></div>
    </div>
    <div class="hero-graphic" aria-hidden="true"><div class="sun"></div><div class="window"><i></i><i></i><i></i><i></i></div><div class="bed-art"><b></b><span></span><i></i></div><div class="plant">✳</div></div>
  </section>

  <section class="booking-panel" id="consultar">
    <div class="panel-heading"><div><p class="eyebrow">PLANEJE SUA ESTADIA</p><h2>Quando você vem?</h2></div><span class="panel-icon">⌕</span></div>
    <form method="get" class="search-grid">
      <input type="hidden" name="search" value="1">
      <label>Data de entrada<input type="date" name="start" required min="<?= e(date('Y-m-d')) ?>" value="<?= e($startInput) ?>"></label>
      <label>Quantidade de diárias<input type="number" name="days" min="1" max="180" value="<?= e($daysInput) ?>" required></label>
      <label>Banheiro no quarto<select name="bath"><option value="any" <?= $bath === 'any' ? 'selected' : '' ?>>Com ou sem banheiro</option><option value="yes" <?= $bath === 'yes' ? 'selected' : '' ?>>Somente com banheiro</option><option value="no" <?= $bath === 'no' ? 'selected' : '' ?>>Somente sem banheiro</option></select></label>
      <button class="button button-primary search-button" type="submit">Buscar vagas <span aria-hidden="true">→</span></button>
    </form>
    <p class="hint">A entrada é às 12h do dia escolhido e a saída às 12h após a última diária.</p>
  </section>

  <?php if ($error): ?><div class="alert alert-error" role="alert"><strong>Não foi possível concluir.</strong> <?= e($error) ?></div><?php endif; ?>
  <?php if ($notice): ?><div class="alert alert-success" role="status"><strong>Pronto.</strong> <?= e($notice) ?></div><?php endif; ?>

  <?php if ($confirmation): ?>
    <section class="confirmation card" aria-live="polite">
      <div class="confirm-icon">✓</div>
      <div class="confirm-main">
        <p class="eyebrow">SOLICITAÇÃO REGISTRADA · AINDA NÃO CONFIRMADA</p>
        <h2>Guardamos sua seleção por 15 minutos.</h2>
        <p>O pagamento por cartão ainda não está conectado. Esta solicitação não é uma reserva confirmada; a vaga será liberada quando o prazo de retenção terminar.</p>
        <div class="confirm-grid"><div><span>Código</span><strong><?= e($confirmation['code']) ?></strong></div><div><span>Período</span><strong><?= e(dateLabel((int)$confirmation['start'])) ?> — <?= e(dateLabel((int)$confirmation['end'])) ?></strong></div><div><span>Vagas</span><strong><?= (int)$confirmation['beds'] ?></strong></div><div><span>Total estimado</span><strong><?= e(money((int)$confirmation['total'])) ?></strong></div></div>
        <div class="key-notice"><strong>Guarde sua chave de cancelamento:</strong> <code><?= e($confirmation['key']) ?></code><small>Ela é exibida somente nesta sessão. Salve-a junto ao código para poder cancelar a solicitação.</small></div>
      </div>
    </section>
  <?php endif; ?>

  <?php if ($searched && !$error): ?>
    <section class="results-section">
      <div class="results-title"><div><p class="eyebrow">DISPONIBILIDADE ENCONTRADA</p><h2>Escolha onde ficar</h2></div><span class="result-count"><?= count($availableBeds) ?> <?= count($availableBeds) === 1 ? 'vaga disponível' : 'vagas disponíveis' ?></span></div>
      <div class="stay-summary"><span>◷ <?= e(dateLabel($startTs)) ?> às 12h → <?= e(dateLabel($endTs)) ?> às 12h</span><span><?= (int)$nights ?> <?= $nights === 1 ? 'diária' : 'diárias' ?></span></div>
      <?php if (!$availableBeds): ?>
        <div class="empty-state"><span>⌂</span><h3>Sem vagas neste período</h3><p>Tente alterar as datas ou o filtro de banheiro para ver outras opções.</p></div>
      <?php else: ?>
        <form method="post" class="reservation-form">
          <input type="hidden" name="_csrf" value="<?= e(csrfToken()) ?>">
          <input type="hidden" name="action" value="reserve">
          <input type="hidden" name="start" value="<?= e($startInput) ?>">
          <input type="hidden" name="days" value="<?= e($daysInput) ?>">
          <input type="hidden" name="bath" value="<?= e($bath) ?>">
          <div class="room-grid">
            <?php foreach ($grouped as $roomId => $beds):
              $room = $beds[0]; $roomFree = count($beds) === (int)$room['room_capacity']; ?>
              <article class="room-card">
                <div class="room-top"><div><p class="room-kicker">ACOMODAÇÃO · <?= e($room['room_name']) ?></p><h3><?= e($room['room_name']) ?></h3></div><span class="availability-dot"><i></i> <?= count($beds) ?> livres</span></div>
                <p class="room-description"><?= e($room['room_description']) ?></p>
                <div class="room-facts"><span><?= (int)$room['room_capacity'] ?> vagas</span><span><?= (int)$room['has_bathroom'] ? 'Banheiro privativo' : 'Sem banheiro privativo' ?></span></div>
                <div class="bed-list">
                  <?php foreach ($beds as $bed): ?>
                    <label class="bed-row"><input type="checkbox" name="beds[]" value="<?= (int)$bed['id'] ?>"><span class="check-custom"></span><span class="bed-name"><strong><?= e($bed['label']) ?></strong><small><?= e($bed['bed_type']) ?> · <?= e($bed['position']) ?></small></span><span class="bed-price"><?= e(money((int)$bed['price_cents'])) ?><small>/ diária</small></span><span class="bed-features">
                      <?php if ($bed['near_door']): ?><i>perto da porta</i><?php endif; ?>
                      <?php if ($bed['near_window']): ?><i>perto da janela</i><?php endif; ?>
                      <?php if ($bed['morning_sun']): ?><i>sol da manhã</i><?php endif; ?>
                      <?php if ($bed['no_direct_sun']): ?><i>sem sol direto</i><?php endif; ?>
                      <?php if (trim((string)$bed['notes']) !== ''): ?><i><?= e($bed['notes']) ?></i><?php endif; ?>
                    </span></label>
                  <?php endforeach; ?>
                </div>
                <?php if ($roomFree): ?><label class="whole-room"><input type="checkbox" name="rooms[]" value="<?= (int)$roomId ?>"><span class="check-custom"></span><span><strong>Reservar este quarto inteiro</strong><small><?= (int)$room['room_capacity'] ?> vagas · <?= e(money(array_sum(array_map(fn($b) => (int)$b['price_cents'], $beds)) * $nights)) ?> pelo período</small></span></label><?php endif; ?>
              </article>
            <?php endforeach; ?>
          </div>
          <section class="guest-panel"><div><p class="eyebrow">QUASE LÁ</p><h3>Quem vai se hospedar?</h3><p>Informe seus dados para registrar a solicitação.</p></div><div class="guest-fields"><label>Nome completo<input name="guest_name" type="text" minlength="2" maxlength="120" autocomplete="name" required placeholder="Seu nome"></label><label>E-mail<input name="guest_email" type="email" maxlength="190" autocomplete="email" required placeholder="voce@exemplo.com"></label></div><div class="guest-submit"><p>O pagamento por cartão ainda precisa ser configurado. Nenhum dado de cartão é solicitado ou armazenado nesta versão.</p><button class="button button-primary" type="submit">Continuar com a solicitação <span aria-hidden="true">→</span></button></div></section>
        </form>
      <?php endif; ?>
    </section>
  <?php endif; ?>

  <section class="cancel-section">
    <div class="cancel-copy"><p class="eyebrow">JÁ TEM UMA SOLICITAÇÃO?</p><h2>Gerencie sua reserva</h2><p>Para cancelar, use o código e a chave secreta apresentados ao registrar a solicitação. Reservas confirmadas só podem ser canceladas até 72 horas antes da entrada.</p></div>
    <form method="post" class="cancel-form"><input type="hidden" name="_csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="action" value="cancel"><label>Código da reserva<input name="booking_code" type="text" minlength="10" maxlength="10" required placeholder="Ex.: A1B2C3D4E5"></label><label>Chave de cancelamento<input name="cancel_key" type="password" minlength="32" maxlength="64" required autocomplete="off" placeholder="Chave secreta"></label><button class="button button-outline" type="submit">Cancelar solicitação</button></form>
  </section>
</main>
<footer><span>ReservaFácil</span><span>Entradas e saídas às 12h · Não armazenamos dados de cartão</span></footer>
</body>
</html>

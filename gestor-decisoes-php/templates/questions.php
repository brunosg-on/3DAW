<div class="page-heading compact-heading"><div><div class="eyebrow">BIBLIOTECA DE CONTEÚDO</div><h1>Perguntas</h1><p>Organize situações, alternativas e próximos passos dos desafios.</p></div><a class="button button-primary" href="?page=pergunta-form">＋ Nova pergunta</a></div>
<div class="panel list-panel">
  <div class="list-toolbar"><form class="search-form" method="get"><input type="hidden" name="page" value="perguntas"><span>⌕</span><input type="search" name="q" value="<?= e($_GET['q'] ?? '') ?>" placeholder="Buscar por pergunta, desafio ou objetivo"><button type="submit">Buscar</button></form><div class="list-summary"><strong><?= count($questions) ?></strong> <?= count($questions) === 1 ? 'pergunta' : 'perguntas' ?></div></div>
  <?php
  $term = mb_strtolower(trim((string)($_GET['q'] ?? '')));
  $filteredQuestions = array_values(array_filter($questions, function ($row) use ($term) {
      return $term === '' || str_contains(mb_strtolower(implode(' ', [(string)($row['prompt'] ?? ''), (string)($row['title'] ?? ''), (string)($row['objective'] ?? ''), (string)($row['challenge'] ?? '')])), $term);
  }));
  usort($filteredQuestions, fn($a, $b) => strcmp((string)($b['updated_at'] ?? ''), (string)($a['updated_at'] ?? '')));
  ?>
  <?php if (!$filteredQuestions): ?>
    <div class="empty-state"><div class="empty-icon">⌕</div><h3><?= $questions ? 'Nenhum resultado encontrado' : 'Ainda não há perguntas' ?></h3><p><?= $questions ? 'Tente outro termo de busca.' : 'Crie a primeira pergunta para iniciar sua biblioteca de desafios.' ?></p><?php if (!$questions): ?><a class="button button-primary" href="?page=pergunta-form">Criar pergunta</a><?php endif; ?></div>
  <?php else: ?>
  <div class="table-scroll"><table class="data-table"><thead><tr><th>PERGUNTA / DESAFIO</th><th>FORMATO</th><th>RESPOSTAS</th><th>ENCAMINHAMENTO</th><th></th></tr></thead><tbody>
  <?php foreach ($filteredQuestions as $row):
      $responseCount = ($row['type'] ?? '') === 'choice' ? count($row['options'] ?? []) : 1;
      $hasNext = !empty($row['next_question_id']);
      foreach (($row['options'] ?? []) as $option) $hasNext = $hasNext || !empty($option['next_question_id']);
  ?>
    <tr><td><a class="question-cell" href="<?= e(question_url((string)$row['id'])) ?>"><span class="type-mark <?= e($row['type'] ?? 'choice') ?>"><?= ($row['type'] ?? '') === 'text' ? '✎' : '◉' ?></span><span><strong><?= e($row['prompt'] ?? '') ?></strong><small><?= e($row['title'] ?? '') ?><?= !empty($row['challenge']) ? ' · ' . e($row['challenge']) : '' ?></small></span></a></td><td><span class="pill <?= ($row['type'] ?? '') === 'text' ? 'pill-amber' : 'pill-mint' ?>"><?= ($row['type'] ?? '') === 'text' ? 'Texto livre' : 'Múltipla escolha' ?></span></td><td><?= $responseCount ?> <?= $responseCount === 1 ? 'resposta' : 'respostas' ?></td><td><span class="flow-state <?= $hasNext ? 'flow-connected' : '' ?>"><i></i><?= $hasNext ? 'Conectada' : 'Sem próxima etapa' ?></span></td><td><div class="row-actions"><a class="icon-button" href="<?= e(question_url((string)$row['id'])) ?>" aria-label="Ver pergunta">↗</a><a class="icon-button" href="?page=pergunta-form&id=<?= e($row['id']) ?>" aria-label="Editar pergunta">✎</a></div></td></tr>
  <?php endforeach; ?>
  </tbody></table></div>
  <?php endif; ?>
</div>
<div class="list-help"><span>↗</span><p>Use os links de próxima etapa nas alternativas para conectar as decisões e criar ramificações para cada caminho.</p></div>

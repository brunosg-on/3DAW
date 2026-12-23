<?php
$choiceCount = count(array_filter($questions, fn($row) => ($row['type'] ?? '') === 'choice'));
$textCount = count(array_filter($questions, fn($row) => ($row['type'] ?? '') === 'text'));
$linkedCount = count(array_filter($questions, function ($row) {
    if (!empty($row['next_question_id'])) return true;
    foreach (($row['options'] ?? []) as $option) if (!empty($option['next_question_id'])) return true;
    return false;
}));
?>
<div class="page-heading hero-heading">
  <div><div class="eyebrow">CENTRO DE CONTROLE <span class="eyebrow-line"></span></div><h1>Decisões melhores<br><em>começam com preparo.</em></h1><p>Monte desafios corporativos e organize quem participa das simulações.</p></div>
  <a class="button button-light" href="?page=pergunta-form">＋ Criar pergunta</a>
</div>
<section class="metric-grid" aria-label="Indicadores">
  <article class="metric-card metric-dark"><div class="metric-top"><span>PERGUNTAS CADASTRADAS</span><span class="metric-icon">▤</span></div><strong><?= count($questions) ?></strong><div class="metric-foot">Conteúdo disponível nos desafios</div></article>
  <article class="metric-card"><div class="metric-top"><span>MÚLTIPLA ESCOLHA</span><span class="metric-icon mint">◉</span></div><strong><?= $choiceCount ?></strong><div class="metric-foot">Decisões com alternativas</div></article>
  <article class="metric-card"><div class="metric-top"><span>RESPOSTA EM TEXTO</span><span class="metric-icon amber">✎</span></div><strong><?= $textCount ?></strong><div class="metric-foot">Reflexões abertas</div></article>
  <article class="metric-card"><div class="metric-top"><span>USUÁRIOS</span><span class="metric-icon lavender">♙</span></div><strong><?= count($users) ?></strong><div class="metric-foot">Participantes e gestores</div></article>
</section>
<div class="home-columns">
  <section class="panel panel-main">
    <div class="section-heading"><div><div class="eyebrow">CONTEÚDO RECENTE</div><h2>Banco de perguntas</h2></div><a class="text-link" href="?page=perguntas">Ver todas <span>→</span></a></div>
    <?php if (!$questions): ?>
      <div class="empty-state compact"><div class="empty-icon">▤</div><h3>Seu primeiro desafio começa aqui</h3><p>Cadastre uma situação real para ajudar gestores a praticar suas decisões.</p><a class="button button-primary" href="?page=pergunta-form">Criar primeira pergunta</a></div>
    <?php else: ?>
      <div class="recent-list">
        <?php foreach (array_slice(array_reverse($questions), 0, 5) as $row): ?>
          <a class="recent-row" href="<?= e(question_url((string)$row['id'])) ?>"><span class="type-mark <?= e($row['type'] ?? 'choice') ?>"><?= ($row['type'] ?? '') === 'text' ? '✎' : '◉' ?></span><span class="recent-info"><strong><?= e($row['prompt'] ?? '') ?></strong><small><?= e($row['title'] ?? '') ?></small></span><span class="pill <?= ($row['type'] ?? '') === 'text' ? 'pill-amber' : 'pill-mint' ?>"><?= ($row['type'] ?? '') === 'text' ? 'Texto' : 'Múltipla escolha' ?></span><span class="row-arrow">→</span></a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>
  <aside class="panel side-panel">
    <div class="eyebrow">PRÓXIMO PASSO</div><h2>Construa uma jornada.</h2><p>Conecte alternativas a outras perguntas para criar caminhos de decisão diferentes dentro do mesmo desafio.</p>
    <div class="chain-visual"><span class="chain-node start">Decisão</span><span class="chain-stem"></span><span class="chain-branches"><i></i><i></i></span><span class="chain-nodes"><span>Pergunta 02</span><span>Pergunta 03</span></span></div>
    <a class="button button-outline full-width" href="?page=perguntas">Organizar perguntas <span>→</span></a>
  </aside>
</div>
<div class="bottom-note"><span class="note-icon">i</span><p>Os dados são salvos em arquivos de texto dentro da pasta <code>data/</code> do projeto. Nenhum banco de dados é necessário.</p></div>

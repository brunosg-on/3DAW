<?php
$isEdit = is_array($question);
$current = $question ?? [];
$type = (string)($current['type'] ?? ($_GET['tipo'] ?? 'choice'));
$options = $current['options'] ?? [['label' => '', 'next_question_id' => null], ['label' => '', 'next_question_id' => null]];
$eligibleQuestions = array_values(array_filter($questions, fn($row) => ($row['id'] ?? '') !== ($current['id'] ?? '')));
?>
<div class="page-heading compact-heading"><div><div class="eyebrow"><?= $isEdit ? 'EDITAR CONTEÚDO' : 'CONSTRUTOR DE DESAFIO' ?></div><h1><?= $isEdit ? 'Editar pergunta' : 'Nova pergunta' ?></h1><p>Descreva a situação e escolha como o participante vai responder.</p></div><a class="button button-quiet" href="?page=perguntas">← Voltar</a></div>
<form method="post" class="form-layout" id="question-form">
  <?= csrf_field() ?><input type="hidden" name="action" value="salvar_pergunta"><input type="hidden" name="id" value="<?= e($current['id'] ?? '') ?>">
  <div class="form-main">
    <section class="panel form-panel">
      <div class="form-section-title"><span class="step-number">01</span><div><h2>Contexto do desafio</h2><p>Ajude o gestor a entender a situação.</p></div></div>
      <label class="field"><span>Título do desafio <b>*</b></span><input name="title" required maxlength="100" value="<?= e($current['title'] ?? '') ?>" placeholder="Ex.: Projeto Aurora — atraso na entrega"><small>Nome curto para identificar o cenário de decisão.</small></label>
      <label class="field"><span>Nome do desafio ou trilha</span><input name="challenge" maxlength="100" value="<?= e($current['challenge'] ?? '') ?>" placeholder="Ex.: Gestão de projetos"><small>Opcional: agrupe perguntas que pertencem à mesma jornada.</small></label>
      <label class="field"><span>Objetivo de aprendizagem</span><textarea name="objective" rows="3" maxlength="600" placeholder="O que esta situação deve ajudar o gestor a praticar?"><?= e($current['objective'] ?? '') ?></textarea></label>
    </section>
    <section class="panel form-panel">
      <div class="form-section-title"><span class="step-number">02</span><div><h2>A situação</h2><p>Escreva o que será apresentado ao participante.</p></div></div>
      <label class="field"><span>Enunciado da pergunta <b>*</b></span><textarea name="prompt" rows="5" required minlength="5" maxlength="2000" placeholder="Ex.: O fornecedor informa que a entrega atrasará duas semanas e a equipe depende desse material. Qual é sua primeira ação?"><?= e($current['prompt'] ?? '') ?></textarea><small>Seja específico: inclua contexto, restrições e informações relevantes à decisão.</small></label>
      <fieldset class="field"><legend>Formato de resposta</legend><div class="type-choice-group">
        <label class="type-choice <?= $type === 'choice' ? 'selected' : '' ?>"><input type="radio" name="type" value="choice" <?= $type === 'choice' ? 'checked' : '' ?>><span class="type-choice-icon">◉</span><span><strong>Múltipla escolha</strong><small>O participante escolhe uma alternativa.</small></span></label>
        <label class="type-choice <?= $type === 'text' ? 'selected' : '' ?>"><input type="radio" name="type" value="text" <?= $type === 'text' ? 'checked' : '' ?>><span class="type-choice-icon">✎</span><span><strong>Resposta em texto</strong><small>O participante formula a própria resposta.</small></span></label>
      </div></fieldset>
    </section>
    <section class="panel form-panel response-panel" id="choice-panel" <?= $type !== 'choice' ? 'hidden' : '' ?>>
      <div class="form-section-title"><span class="step-number">03</span><div><h2>Alternativas de decisão</h2><p>Cadastre pelo menos duas opções e, se quiser, escolha o próximo passo de cada uma.</p></div></div>
      <div id="option-list">
        <?php foreach (array_values($options) as $index => $option): ?>
        <div class="option-editor"><div class="option-number"><?= $index + 1 ?></div><div class="option-fields"><label class="field"><span>Texto da alternativa</span><input name="options[]" maxlength="300" value="<?= e($option['label'] ?? '') ?>" placeholder="Ex.: Reunir a equipe para replanejar as entregas"></label><label class="field"><span>Próxima pergunta <small>(opcional)</small></span><select name="option_next[]"><option value="">Encerrar esta trilha</option><?php foreach ($eligibleQuestions as $target): ?><option value="<?= e($target['id']) ?>" <?= ($option['next_question_id'] ?? '') === $target['id'] ? 'selected' : '' ?>><?= e($target['title'] ?? 'Sem título') ?> — <?= e(mb_strimwidth((string)($target['prompt'] ?? ''), 0, 70, '…')) ?></option><?php endforeach; ?></select></label></div><button class="remove-option" type="button" aria-label="Remover alternativa" title="Remover alternativa">×</button></div>
        <?php endforeach; ?>
      </div>
      <button class="button button-outline add-option" type="button" id="add-option">＋ Adicionar alternativa</button>
    </section>
    <section class="panel form-panel response-panel" id="text-panel" <?= $type !== 'text' ? 'hidden' : '' ?>>
      <div class="form-section-title"><span class="step-number">03</span><div><h2>Resposta em texto</h2><p>Defina orientações opcionais para a resposta aberta.</p></div></div>
      <label class="field"><span>Orientação ou referência para avaliação</span><textarea name="response_guidance" rows="4" maxlength="1000" placeholder="Opcional: pontos importantes que uma resposta consistente pode considerar."><?= e($current['response_guidance'] ?? '') ?></textarea><small>Essa referência é de apoio para o facilitador. O participante poderá escrever livremente.</small></label>
      <label class="field"><span>Próxima pergunta após a resposta <small>(opcional)</small></span><select name="next_question_id"><option value="">Encerrar esta trilha</option><?php foreach ($eligibleQuestions as $target): ?><option value="<?= e($target['id']) ?>" <?= ($current['next_question_id'] ?? '') === $target['id'] ? 'selected' : '' ?>><?= e($target['title'] ?? 'Sem título') ?> — <?= e(mb_strimwidth((string)($target['prompt'] ?? ''), 0, 70, '…')) ?></option><?php endforeach; ?></select><small>Para encadear uma pergunta aberta, primeiro salve-a; depois selecione-a como próxima etapa em outra pergunta.</small></label>
    </section>
    <div class="form-actions"><a class="button button-quiet" href="?page=perguntas">Cancelar</a><button class="button button-primary" type="submit"><?= $isEdit ? 'Salvar alterações' : 'Criar pergunta' ?> <span>→</span></button></div>
  </div>
  <aside class="form-aside"><div class="aside-card"><span class="aside-illustration">⌘</span><div class="eyebrow">DICA DE DESIGN</div><h3>Decisões com consequência.</h3><p>Uma boa simulação coloca o gestor diante de uma escolha real. Conecte cada alternativa a uma nova situação para revelar as consequências ao longo da jornada.</p><div class="aside-line"></div><div class="aside-mini"><span>01</span> Situação <i>→</i> <span>02</span> Escolha <i>→</i> <span>03</span> Consequência</div></div><div class="aside-note"><strong>Os dados ficam sob seu controle.</strong><p>Registros armazenados em arquivos de texto na pasta privada <code>data/</code>.</p></div></aside>
</form>
<script>
(() => {
  const choicePanel = document.getElementById('choice-panel');
  const textPanel = document.getElementById('text-panel');
  const radios = document.querySelectorAll('input[name="type"]');
  function updateType() {
    const type = document.querySelector('input[name="type"]:checked')?.value || 'choice';
    choicePanel.hidden = type !== 'choice'; textPanel.hidden = type !== 'text';
    document.querySelectorAll('.type-choice').forEach(el => el.classList.toggle('selected', el.querySelector('input').checked));
  }
  radios.forEach(radio => radio.addEventListener('change', updateType));
  const list = document.getElementById('option-list');
  document.getElementById('add-option').addEventListener('click', () => {
    const first = list.querySelector('.option-editor'); const copy = first.cloneNode(true);
    copy.querySelector('input').value = ''; copy.querySelector('select').selectedIndex = 0;
    list.appendChild(copy); renumber();
  });
  list.addEventListener('click', event => {
    if (event.target.closest('.remove-option')) {
      if (list.querySelectorAll('.option-editor').length > 2) { event.target.closest('.option-editor').remove(); renumber(); }
    }
  });
  function renumber() { list.querySelectorAll('.option-number').forEach((el, i) => el.textContent = String(i + 1)); }
})();
</script>

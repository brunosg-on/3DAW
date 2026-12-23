<!doctype html>
<html lang="pt-BR">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#102a36">
  <title>Gestor Decisões · Simulações corporativas</title>
  <link rel="stylesheet" href="/assets/app.css">
</head>
<body>
<div class="app-shell">
  <aside class="sidebar">
    <a class="brand" href="?page=inicio" aria-label="Gestor Decisões, início">
      <span class="brand-mark">GD</span>
      <span class="brand-copy"><strong>gestor<span>decisões</span></strong><small>SIMULAÇÕES CORPORATIVAS</small></span>
    </a>
    <div class="nav-label">ESPAÇO DE TRABALHO</div>
    <nav class="main-nav" aria-label="Navegação principal">
      <a class="nav-item <?= $page === 'inicio' ? 'active' : '' ?>" href="?page=inicio"><span class="nav-icon">⌂</span> Visão geral</a>
      <a class="nav-item <?= in_array($page, ['perguntas', 'pergunta', 'pergunta-form'], true) ? 'active' : '' ?>" href="?page=perguntas"><span class="nav-icon">▤</span> Perguntas <span class="nav-count"><?= count($questions) ?></span></a>
      <a class="nav-item <?= in_array($page, ['usuarios', 'usuario-form'], true) ? 'active' : '' ?>" href="?page=usuarios"><span class="nav-icon">♙</span> Usuários <span class="nav-count"><?= count($users) ?></span></a>
    </nav>
    <div class="sidebar-bottom"><span class="status-dot"></span><div><strong>Ambiente de treinamento</strong><small>Etapa de cadastro</small></div></div>
  </aside>
  <main class="main-area">
    <header class="topbar">
      <div class="breadcrumb"><span>Gestor Decisões</span><b>/</b><strong><?= e(match ($page) { 'perguntas', 'pergunta', 'pergunta-form' => 'Perguntas', 'usuarios', 'usuario-form' => 'Usuários', default => 'Visão geral' }) ?></strong></div>
      <div class="topbar-right"><span class="secure-label"><span>●</span> Dados em arquivos locais</span><span class="avatar">GD</span></div>
    </header>
    <section class="page-content">
      <?php if ($flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?>" role="status"><span><?= $flash['type'] === 'success' ? '✓' : '!' ?></span><?= e($flash['message']) ?></div>
      <?php endif; ?>

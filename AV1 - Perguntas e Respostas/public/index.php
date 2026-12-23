<?php
declare(strict_types=1);
session_start();

const APP_TITLE = 'Núcleo de Decisões';
const STORAGE_DIR = __DIR__ . '/../storage';
const USERS_FILE = STORAGE_DIR . '/users.txt';
const QUESTIONS_FILE = STORAGE_DIR . '/questions.json';

if (!is_dir(STORAGE_DIR)) {
    mkdir(STORAGE_DIR, 0770, true);
}
if (!file_exists(USERS_FILE)) {
    file_put_contents(USERS_FILE, '', LOCK_EX);
}
if (!file_exists(QUESTIONS_FILE)) {
    file_put_contents(QUESTIONS_FILE, "[]\n", LOCK_EX);
}

function e(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $url): never
{
    header('Location: ' . $url, true, 303);
    exit;
}

function csrfToken(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function verifyCsrf(): void
{
    $sent = (string)($_POST['_csrf'] ?? '');
    if (!hash_equals(csrfToken(), $sent)) {
        http_response_code(419);
        exit('Sessão expirada ou token de segurança inválido. Volte e tente novamente.');
    }
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function takeFlash(): ?array
{
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return is_array($flash) ? $flash : null;
}

function readUsers(): array
{
    $fp = fopen(USERS_FILE, 'c+');
    if (!$fp) return [];
    flock($fp, LOCK_SH);
    rewind($fp);
    $rows = [];
    while (($line = fgets($fp)) !== false) {
        $row = json_decode(trim($line), true);
        if (is_array($row) && isset($row['id'])) $rows[] = $row;
    }
    flock($fp, LOCK_UN);
    fclose($fp);
    return $rows;
}

function saveUsers(array $users): void
{
    $fp = fopen(USERS_FILE, 'c+');
    if (!$fp) throw new RuntimeException('Não foi possível abrir o arquivo de usuários.');
    flock($fp, LOCK_EX);
    ftruncate($fp, 0);
    rewind($fp);
    foreach ($users as $user) {
        fwrite($fp, json_encode($user, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
    }
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
}

function readQuestions(): array
{
    $fp = fopen(QUESTIONS_FILE, 'c+');
    if (!$fp) return [];
    flock($fp, LOCK_SH);
    rewind($fp);
    $contents = stream_get_contents($fp) ?: '[]';
    flock($fp, LOCK_UN);
    fclose($fp);
    $questions = json_decode($contents, true);
    return is_array($questions) ? $questions : [];
}

function saveQuestions(array $questions): void
{
    $fp = fopen(QUESTIONS_FILE, 'c+');
    if (!$fp) throw new RuntimeException('Não foi possível abrir o arquivo de perguntas.');
    flock($fp, LOCK_EX);
    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, json_encode(array_values($questions), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
}

function findById(array $items, string $id): ?array
{
    foreach ($items as $item) if (($item['id'] ?? '') === $id) return $item;
    return null;
}

function cleanText(string $key, int $max = 5000): string
{
    return mb_substr(trim((string)($_POST[$key] ?? '')), 0, $max);
}

function questionFromPost(?array $existing = null): array
{
    $type = (string)($_POST['type'] ?? ($existing['type'] ?? 'choice'));
    if (!in_array($type, ['choice', 'text'], true)) $type = 'choice';
    $questionText = cleanText('question', 2000);
    if ($questionText === '') throw new InvalidArgumentException('Informe o enunciado da pergunta.');
    $question = [
        'id' => $existing['id'] ?? bin2hex(random_bytes(8)),
        'type' => $type,
        'question' => $questionText,
        'objective' => cleanText('objective', 500),
        'category' => cleanText('category', 100),
        'updated_at' => date(DATE_ATOM),
        'created_at' => $existing['created_at'] ?? date(DATE_ATOM),
    ];
    if ($type === 'choice') {
        $raw = $_POST['options'] ?? [];
        $options = is_array($raw) ? array_values(array_filter(array_map(static fn($v) => trim((string)$v), $raw), static fn($v) => $v !== '')) : [];
        if (count($options) < 2) throw new InvalidArgumentException('Adicione pelo menos duas alternativas.');
        $correct = filter_var($_POST['correct_option'] ?? null, FILTER_VALIDATE_INT);
        if ($correct === false || $correct === null || !isset($options[$correct])) {
            throw new InvalidArgumentException('Selecione a alternativa correta.');
        }
        $question['options'] = [];
        foreach ($options as $index => $label) {
            $question['options'][] = ['text' => mb_substr($label, 0, 500), 'correct' => $index === $correct];
        }
        $question['reference_answer'] = '';
    } else {
        $answer = cleanText('reference_answer', 5000);
        if ($answer === '') throw new InvalidArgumentException('Informe uma resposta de referência para a pergunta de texto.');
        $question['options'] = [];
        $question['reference_answer'] = $answer;
    }
    return $question;
}

function input(string $name, string $label, string $value = '', string $type = 'text', bool $required = false, string $hint = ''): string
{
    $req = $required ? ' required' : '';
    $hintHtml = $hint !== '' ? '<small class="field-hint">' . e($hint) . '</small>' : '';
    if ($type === 'textarea') {
        return '<label class="field"><span>' . e($label) . ($required ? ' <b>*</b>' : '') . '</span><textarea name="' . e($name) . '"' . $req . '>' . e($value) . '</textarea>' . $hintHtml . '</label>';
    }
    return '<label class="field"><span>' . e($label) . ($required ? ' <b>*</b>' : '') . '</span><input type="' . e($type) . '" name="' . e($name) . '" value="' . e($value) . '"' . $req . '>' . $hintHtml . '</label>';
}

function optionFields(array $options): string
{
    if (!$options) $options = [['text' => '', 'correct' => true], ['text' => '', 'correct' => false]];
    $html = '<div class="option-builder" id="option-builder">';
    foreach ($options as $i => $option) {
        $checked = !empty($option['correct']) ? ' checked' : '';
        $html .= '<div class="option-row"><label class="radio-pick" title="Marcar como correta"><input type="radio" name="correct_option" value="' . (int)$i . '"' . $checked . '><span></span></label><input class="option-input" type="text" name="options[]" value="' . e($option['text'] ?? '') . '" placeholder="Alternativa ' . ($i + 1) . '" required><button type="button" class="remove-option" aria-label="Remover alternativa" onclick="removeOption(this)">×</button></div>';
    }
    return $html . '</div><button type="button" class="add-option" onclick="addOption()">＋ Adicionar alternativa</button><small class="field-hint">Marque o círculo ao lado da alternativa correta.</small>';
}

function questionForm(?array $question = null): string
{
    $isEdit = $question !== null;
    $type = $question['type'] ?? ($_GET['type'] ?? 'choice');
    if (!in_array($type, ['choice', 'text'], true)) $type = 'choice';
    $action = $isEdit ? 'update_question' : 'create_question';
    $title = $isEdit ? 'Editar pergunta' : ($type === 'choice' ? 'Nova pergunta de múltipla escolha' : 'Nova pergunta de texto');
    $html = '<div class="page-heading"><div><a class="back-link" href="?page=questions">← Voltar às perguntas</a><h1>' . e($title) . '</h1><p class="muted">Descreva um cenário de gestão e registre a resposta esperada.</p></div></div>';
    $html .= '<form class="panel form-panel" method="post"><input type="hidden" name="_csrf" value="' . e(csrfToken()) . '"><input type="hidden" name="action" value="' . $action . '"><input type="hidden" name="type" value="' . e($type) . '">';
    if ($isEdit) $html .= '<input type="hidden" name="id" value="' . e($question['id']) . '">';
    $html .= '<div class="form-grid">' . input('question', 'Enunciado da pergunta', $question['question'] ?? '', 'textarea', true, 'Apresente o contexto e o dilema de forma objetiva.') . input('objective', 'Objetivo do desafio', $question['objective'] ?? '', 'text', false, 'Opcional: qual competência ou resultado será avaliado?') . input('category', 'Categoria', $question['category'] ?? '', 'text', false, 'Ex.: Gestão de projetos, pessoas, finanças.') . '</div>';
    if ($type === 'choice') {
        $html .= '<div class="choice-section"><h2>Alternativas</h2><p class="muted">Cadastre as respostas possíveis e marque a correta.</p>' . optionFields($question['options'] ?? []) . '</div>';
    } else {
        $html .= '<div class="choice-section">' . input('reference_answer', 'Resposta de referência', $question['reference_answer'] ?? '', 'textarea', true, 'A resposta esperada poderá ser comparada com a justificativa do gestor.') . '</div>';
    }
    return $html . '<div class="form-actions"><a class="button secondary" href="?page=questions">Cancelar</a><button class="button primary" type="submit">' . ($isEdit ? 'Salvar alterações' : 'Salvar pergunta') . '</button></div></form>';
}

function userForm(?array $user = null): string
{
    $isEdit = $user !== null;
    $html = '<div class="page-heading"><div><a class="back-link" href="?page=users">← Voltar aos usuários</a><h1>' . ($isEdit ? 'Editar usuário' : 'Novo usuário') . '</h1><p class="muted">Gerencie as pessoas que poderão participar do treinamento.</p></div></div>';
    $html .= '<form class="panel form-panel" method="post"><input type="hidden" name="_csrf" value="' . e(csrfToken()) . '"><input type="hidden" name="action" value="' . ($isEdit ? 'update_user' : 'create_user') . '">';
    if ($isEdit) $html .= '<input type="hidden" name="id" value="' . e($user['id']) . '">';
    $html .= '<div class="form-grid">' . input('name', 'Nome completo', $user['name'] ?? '', 'text', true) . input('email', 'E-mail corporativo', $user['email'] ?? '', 'email', true) . input('role', 'Cargo / função', $user['role'] ?? '', 'text') . input('password', $isEdit ? 'Nova senha (opcional)' : 'Senha inicial', '', 'password', !$isEdit, $isEdit ? 'Deixe em branco para manter a senha atual.' : 'Mínimo de 8 caracteres.') . '</div>';
    $html .= '<div class="form-actions"><a class="button secondary" href="?page=users">Cancelar</a><button class="button primary" type="submit">' . ($isEdit ? 'Salvar usuário' : 'Criar usuário') . '</button></div></form>';
    return $html;
}

function pageBody(string $page, array $questions, array $users): string
{
    if ($page === 'new-question') return questionForm();
    if ($page === 'edit-question') {
        $q = findById($questions, (string)($_GET['id'] ?? ''));
        return $q ? questionForm($q) : '<div class="notice error">Pergunta não encontrada.</div>';
    }
    if ($page === 'new-user') return userForm();
    if ($page === 'edit-user') {
        $u = findById($users, (string)($_GET['id'] ?? ''));
        return $u ? userForm($u) : '<div class="notice error">Usuário não encontrado.</div>';
    }
    if ($page === 'question') {
        $q = findById($questions, (string)($_GET['id'] ?? ''));
        if (!$q) return '<div class="notice error">Pergunta não encontrada.</div>';
        $html = '<div class="page-heading"><div><a class="back-link" href="?page=questions">← Voltar às perguntas</a><div class="title-with-badge"><h1>Detalhes da pergunta</h1><span class="badge">' . ($q['type'] === 'choice' ? 'Múltipla escolha' : 'Resposta de texto') . '</span></div><p class="muted">Criada em ' . e(date('d/m/Y', strtotime($q['created_at'] ?? 'now'))) . '</p></div><a class="button primary" href="?page=edit-question&id=' . e($q['id']) . '">Editar pergunta</a></div>';
        $html .= '<article class="panel detail-card"><div class="detail-label">Enunciado</div><p class="question-copy">' . nl2br(e($q['question'])) . '</p>';
        if (!empty($q['objective'])) $html .= '<div class="detail-label">Objetivo</div><p>' . e($q['objective']) . '</p>';
        if (!empty($q['category'])) $html .= '<div class="detail-label">Categoria</div><p>' . e($q['category']) . '</p>';
        if ($q['type'] === 'choice') {
            $html .= '<div class="detail-label">Alternativas</div><ol class="answer-list">';
            foreach (($q['options'] ?? []) as $opt) $html .= '<li class="' . (!empty($opt['correct']) ? 'correct' : '') . '"><span>' . e($opt['text']) . '</span>' . (!empty($opt['correct']) ? '<em>Resposta esperada</em>' : '') . '</li>';
            $html .= '</ol>';
        } else {
            $html .= '<div class="detail-label">Resposta de referência</div><div class="answer-box">' . nl2br(e($q['reference_answer'] ?? '')) . '</div>';
        }
        $html .= '<form method="post" class="delete-inline" onsubmit="return confirm(\'Excluir esta pergunta e suas respostas? Esta ação não pode ser desfeita.\')"><input type="hidden" name="_csrf" value="' . e(csrfToken()) . '"><input type="hidden" name="action" value="delete_question"><input type="hidden" name="id" value="' . e($q['id']) . '"><button class="text-danger" type="submit">Excluir pergunta e respostas</button></form></article>';
        return $html;
    }
    if ($page === 'questions') {
        $search = trim((string)($_GET['q'] ?? ''));
        $typeFilter = (string)($_GET['type'] ?? '');
        $filtered = array_values(array_filter($questions, static function ($q) use ($search, $typeFilter) {
            $matchText = $search === '' || mb_stripos(($q['question'] ?? '') . ' ' . ($q['category'] ?? ''), $search) !== false;
            return $matchText && ($typeFilter === '' || ($q['type'] ?? '') === $typeFilter);
        }));
        $html = '<div class="page-heading"><div><h1>Perguntas</h1><p class="muted">Crie cenários e respostas para os desafios corporativos.</p></div><div class="heading-actions"><a class="button secondary" href="?page=new-question&type=choice">＋ Múltipla escolha</a><a class="button primary" href="?page=new-question&type=text">＋ Resposta de texto</a></div></div>';
        $html .= '<form class="filter-bar" method="get"><input type="hidden" name="page" value="questions"><input type="search" name="q" placeholder="Buscar pergunta ou categoria..." value="' . e($search) . '"><select name="type"><option value="">Todos os tipos</option><option value="choice"' . ($typeFilter === 'choice' ? ' selected' : '') . '>Múltipla escolha</option><option value="text"' . ($typeFilter === 'text' ? ' selected' : '') . '>Resposta de texto</option></select><button class="button secondary" type="submit">Filtrar</button></form>';
        $html .= '<div class="panel table-panel"><div class="table-scroll"><table><thead><tr><th>Pergunta</th><th>Tipo</th><th>Categoria</th><th>Atualizada</th><th></th></tr></thead><tbody>';
        if (!$filtered) $html .= '<tr><td colspan="5"><div class="empty-state"><div class="empty-icon">?</div><strong>Nenhuma pergunta encontrada</strong><span>Cadastre uma pergunta ou ajuste os filtros.</span></div></td></tr>';
        foreach ($filtered as $q) $html .= '<tr><td><a class="row-title" href="?page=question&id=' . e($q['id']) . '">' . e(mb_strimwidth($q['question'], 0, 105, '…')) . '</a></td><td><span class="badge">' . ($q['type'] === 'choice' ? 'Múltipla escolha' : 'Texto') . '</span></td><td>' . e($q['category'] ?: '—') . '</td><td>' . e(date('d/m/Y', strtotime($q['updated_at'] ?? 'now'))) . '</td><td><a class="icon-link" href="?page=question&id=' . e($q['id']) . '" title="Ver detalhes">↗</a><a class="icon-link" href="?page=edit-question&id=' . e($q['id']) . '" title="Editar">✎</a></td></tr>';
        return $html . '</tbody></table></div><div class="table-footer">' . count($filtered) . ' pergunta(s)</div></div>';
    }
    if ($page === 'users') {
        $html = '<div class="page-heading"><div><h1>Usuários</h1><p class="muted">Cadastre e mantenha os participantes do programa.</p></div><a class="button primary" href="?page=new-user">＋ Novo usuário</a></div><div class="panel table-panel"><div class="table-scroll"><table><thead><tr><th>Nome</th><th>E-mail</th><th>Cargo / função</th><th>Cadastro</th><th></th></tr></thead><tbody>';
        if (!$users) $html .= '<tr><td colspan="5"><div class="empty-state"><div class="empty-icon">＋</div><strong>Nenhum usuário cadastrado</strong><span>Adicione gestores para começar.</span></div></td></tr>';
        foreach ($users as $u) {
            $html .= '<tr><td><div class="user-cell"><span class="avatar">' . e(mb_strtoupper(mb_substr($u['name'] ?? '?', 0, 1))) . '</span><strong>' . e($u['name']) . '</strong></div></td><td>' . e($u['email']) . '</td><td>' . e($u['role'] ?: '—') . '</td><td>' . e(date('d/m/Y', strtotime($u['created_at'] ?? 'now'))) . '</td><td><a class="icon-link" href="?page=edit-user&id=' . e($u['id']) . '" title="Editar usuário">✎</a><form class="inline-form" method="post" onsubmit="return confirm(\'Excluir este usuário?\')"><input type="hidden" name="_csrf" value="' . e(csrfToken()) . '"><input type="hidden" name="action" value="delete_user"><input type="hidden" name="id" value="' . e($u['id']) . '"><button class="icon-link text-danger" type="submit" title="Excluir usuário">×</button></form></td></tr>';
        }
        return $html . '</tbody></table></div><div class="table-footer">' . count($users) . ' usuário(s)</div></div>';
    }

    $choiceCount = count(array_filter($questions, static fn($q) => ($q['type'] ?? '') === 'choice'));
    $textCount = count(array_filter($questions, static fn($q) => ($q['type'] ?? '') === 'text'));
    $html = '<div class="welcome-banner"><div><span class="eyebrow">FORMAÇÃO DE LIDERANÇA</span><h1>Decisões melhores<br>começam com prática.</h1><p>Desenvolva gestores em cenários reais, uma decisão de cada vez.</p><div class="banner-actions"><a class="button light" href="?page=new-question&type=choice">Criar desafio</a><a class="banner-link" href="?page=questions">Explorar perguntas →</a></div></div><div class="banner-art" aria-hidden="true"><div class="orbit orbit-one"></div><div class="orbit orbit-two"></div><div class="art-center"><span>ND</span><small>DECISÃO</small></div><div class="art-dot dot-one">✓</div><div class="art-dot dot-two">?</div><div class="art-dot dot-three">↗</div></div></div>';
    $html .= '<div class="stats-grid"><a href="?page=questions" class="stat-card"><span class="stat-icon violet">▤</span><span class="stat-label">Perguntas cadastradas</span><strong>' . count($questions) . '</strong><small>Biblioteca de desafios</small></a><a href="?page=questions&type=choice" class="stat-card"><span class="stat-icon blue">◉</span><span class="stat-label">Múltipla escolha</span><strong>' . $choiceCount . '</strong><small>Decisões com alternativas</small></a><a href="?page=questions&type=text" class="stat-card"><span class="stat-icon amber">Aa</span><span class="stat-label">Resposta de texto</span><strong>' . $textCount . '</strong><small>Reflexão aberta</small></a><a href="?page=users" class="stat-card"><span class="stat-icon green">♙</span><span class="stat-label">Usuários</span><strong>' . count($users) . '</strong><small>Gestores participantes</small></a></div>';
    $recent = array_slice(array_reverse($questions), 0, 5);
    $html .= '<div class="section-heading"><div><h2>Perguntas recentes</h2><p class="muted">Continue estruturando os seus desafios.</p></div><a class="subtle-link" href="?page=questions">Ver todas →</a></div><div class="panel recent-list">';
    if (!$recent) $html .= '<div class="empty-state"><div class="empty-icon">?</div><strong>Sua biblioteca começa aqui</strong><span>Cadastre perguntas para transformar situações difíceis em oportunidades de aprendizado.</span><a class="button primary" href="?page=new-question&type=choice">Criar primeira pergunta</a></div>';
    foreach ($recent as $q) $html .= '<a class="recent-row" href="?page=question&id=' . e($q['id']) . '"><span class="recent-type">' . ($q['type'] === 'choice' ? '◉' : 'Aa') . '</span><span class="recent-question"><strong>' . e(mb_strimwidth($q['question'], 0, 115, '…')) . '</strong><small>' . e($q['category'] ?: 'Sem categoria') . '</small></span><span class="badge">' . ($q['type'] === 'choice' ? 'Múltipla escolha' : 'Texto') . '</span><span class="arrow">→</span></a>';
    return $html . '</div><div class="info-note"><span>i</span><p>Esta primeira versão organiza cadastros. O encadeamento dos desafios e o fluxo de jogo poderão ser adicionados nas próximas etapas.</p></div>';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = (string)($_POST['action'] ?? '');
    try {
        if ($action === 'create_question' || $action === 'update_question') {
            $questions = readQuestions();
            $existing = $action === 'update_question' ? findById($questions, (string)($_POST['id'] ?? '')) : null;
            if ($action === 'update_question' && !$existing) throw new InvalidArgumentException('A pergunta não foi encontrada.');
            $question = questionFromPost($existing);
            if ($existing) {
                foreach ($questions as $i => $q) if ($q['id'] === $existing['id']) $questions[$i] = $question;
            } else $questions[] = $question;
            saveQuestions($questions);
            flash('success', $existing ? 'Pergunta atualizada com sucesso.' : 'Pergunta criada com sucesso.');
            redirect('?page=question&id=' . rawurlencode($question['id']));
        }
        if ($action === 'delete_question') {
            $id = (string)($_POST['id'] ?? '');
            $questions = array_values(array_filter(readQuestions(), static fn($q) => ($q['id'] ?? '') !== $id));
            saveQuestions($questions);
            flash('success', 'Pergunta e respostas excluídas.');
            redirect('?page=questions');
        }
        if ($action === 'create_user' || $action === 'update_user') {
            $users = readUsers();
            $id = (string)($_POST['id'] ?? '');
            $existing = $action === 'update_user' ? findById($users, $id) : null;
            if ($action === 'update_user' && !$existing) throw new InvalidArgumentException('O usuário não foi encontrado.');
            $name = cleanText('name', 160);
            $email = mb_strtolower(cleanText('email', 254));
            $role = cleanText('role', 120);
            $password = (string)($_POST['password'] ?? '');
            if ($name === '') throw new InvalidArgumentException('Informe o nome completo.');
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('Informe um e-mail válido.');
            foreach ($users as $other) if (($other['email'] ?? '') === $email && ($other['id'] ?? '') !== ($existing['id'] ?? '')) throw new InvalidArgumentException('Já existe um usuário com este e-mail.');
            if (!$existing && mb_strlen($password) < 8) throw new InvalidArgumentException('A senha inicial deve ter pelo menos 8 caracteres.');
            if ($password !== '' && mb_strlen($password) < 8) throw new InvalidArgumentException('A senha deve ter pelo menos 8 caracteres.');
            $user = ['id' => $existing['id'] ?? bin2hex(random_bytes(8)), 'name' => $name, 'email' => $email, 'role' => $role, 'password_hash' => $password !== '' ? password_hash($password, PASSWORD_DEFAULT) : ($existing['password_hash'] ?? ''), 'created_at' => $existing['created_at'] ?? date(DATE_ATOM), 'updated_at' => date(DATE_ATOM)];
            if ($existing) {
                foreach ($users as $i => $row) {
                    if ($row['id'] === $existing['id']) {
                        $users[$i] = $user;
                        break;
                    }
                }
            } else {
                $users[] = $user;
            }
            saveUsers($users);
            flash('success', $existing ? 'Usuário atualizado com sucesso.' : 'Usuário criado com sucesso.');
            redirect('?page=users');
        }
        if ($action === 'delete_user') {
            $id = (string)($_POST['id'] ?? '');
            saveUsers(array_values(array_filter(readUsers(), static fn($u) => ($u['id'] ?? '') !== $id)));
            flash('success', 'Usuário excluído.');
            redirect('?page=users');
        }
        throw new InvalidArgumentException('Ação não reconhecida.');
    } catch (InvalidArgumentException $ex) {
        flash('error', $ex->getMessage());
        $fallback = str_contains($action, 'user') ? '?page=users' : '?page=questions';
        redirect($fallback);
    } catch (Throwable $ex) {
        error_log($ex->__toString());
        flash('error', 'Não foi possível concluir a operação. Verifique os dados e tente novamente.');
        redirect('?page=dashboard');
    }
}

$page = (string)($_GET['page'] ?? 'dashboard');
$allowedPages = ['dashboard', 'questions', 'question', 'new-question', 'edit-question', 'users', 'new-user', 'edit-user'];
if (!in_array($page, $allowedPages, true)) $page = 'dashboard';
$questions = readQuestions();
$users = readUsers();
$activeNav = in_array($page, ['questions', 'question', 'new-question', 'edit-question'], true) ? 'questions' : (str_contains($page, 'user') ? 'users' : 'dashboard');
$flash = takeFlash();
?><!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="#f5f6fa"><title><?= e(APP_TITLE) ?> · <?= e(ucfirst(str_replace('-', ' ', $page))) ?></title>
<style>
:root{--ink:#1c2031;--muted:#72778a;--line:#e9eaf0;--paper:#fff;--canvas:#f5f6fa;--violet:#5148d9;--violet-dark:#4038bd;--nav:#17182d;--green:#168367;--shadow:0 8px 30px rgba(30,35,65,.045)}*{box-sizing:border-box}body{margin:0;background:var(--canvas);color:var(--ink);font:14px/1.55 Inter,-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif}a{color:inherit;text-decoration:none}button,input,textarea,select{font:inherit}.shell{min-height:100vh}.sidebar{position:fixed;inset:0 auto 0 0;width:248px;background:var(--nav);padding:27px 17px;color:#c5c7d4;display:flex;flex-direction:column;z-index:5}.brand{display:flex;align-items:center;gap:11px;padding:2px 10px 34px;color:#fff}.brand-mark{display:grid;place-items:center;width:37px;height:37px;background:linear-gradient(145deg,#8278ff,#5348db);border-radius:12px;color:white;font-weight:800;font-size:14px;box-shadow:0 5px 18px #5148d955}.brand-name{font-size:15px;font-weight:720;letter-spacing:-.3px}.brand-name small{display:block;color:#8c90aa;font-size:10px;font-weight:500;letter-spacing:.12em;text-transform:uppercase;margin-top:1px}.nav-label{padding:0 11px;margin:9px 0 9px;color:#777b97;font-size:10px;font-weight:700;letter-spacing:.14em;text-transform:uppercase}.nav-link{display:flex;align-items:center;gap:12px;padding:11px 12px;border-radius:9px;color:#a6a9bd;margin:2px 0;font-size:13px;font-weight:550;transition:.15s}.nav-link:hover{background:#ffffff0d;color:white}.nav-link.active{background:#5148d933;color:white;box-shadow:inset 2px 0 #8179ff}.nav-icon{width:18px;text-align:center;font-size:16px;color:#8c8fa9}.nav-link.active .nav-icon{color:#a9a3ff}.side-bottom{margin-top:auto}.side-card{margin:0 5px 16px;padding:15px 14px;border:1px solid #ffffff18;border-radius:12px;background:#ffffff08}.side-card strong{display:block;font-size:12px;color:#eff0f8;margin-bottom:5px}.side-card span{font-size:11px;color:#9699af;line-height:1.5}.profile{border-top:1px solid #ffffff17;padding:16px 7px 0;display:flex;align-items:center;gap:10px}.profile-avatar{display:grid;place-items:center;width:34px;height:34px;border-radius:50%;background:#373957;color:#dbd9ff;font-weight:700}.profile-info strong{font-size:12px;color:#f3f3f8;display:block}.profile-info small{font-size:10px;color:#898da4}.main{margin-left:248px;min-height:100vh}.topbar{height:67px;background:#ffffffd9;border-bottom:1px solid var(--line);display:flex;align-items:center;justify-content:space-between;padding:0 42px;position:sticky;top:0;z-index:4;backdrop-filter:blur(12px)}.crumb{color:var(--muted);font-size:12px}.crumb strong{color:#34384c;font-weight:620}.top-right{display:flex;align-items:center;gap:16px;color:var(--muted);font-size:12px}.live-dot{display:inline-block;width:7px;height:7px;border-radius:50%;background:#30b58d;margin-right:6px;box-shadow:0 0 0 3px #30b58d20}.content{max-width:1300px;margin:0 auto;padding:34px 42px 56px}.page-heading{display:flex;align-items:flex-end;justify-content:space-between;gap:20px;margin:0 0 25px}.page-heading h1{margin:7px 0 5px;font-size:27px;line-height:1.25;letter-spacing:-.8px;font-weight:720}.page-heading p{margin:0}.muted{color:var(--muted)}.button{display:inline-flex;align-items:center;justify-content:center;gap:7px;padding:10px 15px;border:1px solid transparent;border-radius:8px;cursor:pointer;font-weight:620;font-size:12px;white-space:nowrap;transition:.16s}.button.primary{background:var(--violet);color:#fff;box-shadow:0 3px 8px #5148d929}.button.primary:hover{background:var(--violet-dark);transform:translateY(-1px)}.button.secondary{background:#fff;color:#42465a;border-color:#e3e5ed}.button.secondary:hover{border-color:#bcbfce;background:#fafaff}.button.light{background:#fff;color:#4540b9;font-weight:700}.button.light:hover{background:#efefff}.heading-actions{display:flex;gap:8px}.welcome-banner{position:relative;overflow:hidden;display:flex;align-items:center;justify-content:space-between;min-height:254px;padding:32px 42px;border-radius:17px;background:linear-gradient(112deg,#342e92 0%,#5047c8 53%,#6a61df 100%);color:white;box-shadow:0 13px 30px #5148d925}.welcome-banner:after{content:"";position:absolute;width:400px;height:400px;border-radius:50%;right:-130px;top:-250px;border:1px solid #ffffff12;box-shadow:0 0 0 38px #ffffff08,0 0 0 78px #ffffff06}.eyebrow{font-size:10px;letter-spacing:.18em;font-weight:750;color:#c5c0ff}.welcome-banner h1{font-size:32px;line-height:1.2;letter-spacing:-1px;margin:13px 0 10px}.welcome-banner p{color:#d0cdf6;margin:0;font-size:13px}.banner-actions{display:flex;align-items:center;gap:18px;margin-top:22px}.banner-link{color:#e2e0ff;font-size:12px;font-weight:600}.banner-art{position:relative;width:245px;height:205px;flex:0 0 245px;margin-right:20px}.orbit{position:absolute;border:1px solid #d2ceff50;border-radius:50%;transform:rotate(-24deg)}.orbit-one{width:220px;height:105px;left:10px;top:48px}.orbit-two{width:174px;height:148px;left:34px;top:27px;transform:rotate(30deg)}.art-center{position:absolute;left:94px;top:74px;width:58px;height:58px;border-radius:18px;display:flex;flex-direction:column;align-items:center;justify-content:center;background:#ffffff22;border:1px solid #ffffff40;box-shadow:0 10px 25px #261f8050;transform:rotate(-8deg)}.art-center span{font-size:19px;font-weight:800}.art-center small{font-size:7px;letter-spacing:.14em}.art-dot{position:absolute;width:30px;height:30px;border-radius:10px;background:#fff;color:#5249c4;display:grid;place-items:center;font-weight:800;box-shadow:0 6px 15px #221b6750}.dot-one{left:27px;top:68px}.dot-two{right:16px;top:107px;background:#ffc873;color:#51398d}.dot-three{left:86px;bottom:8px;background:#91e4cb;color:#226b60}.stats-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:15px;margin:22px 0 34px}.stat-card{background:#fff;border:1px solid #ececf2;border-radius:12px;padding:17px 18px;box-shadow:var(--shadow);transition:.16s}.stat-card:hover{transform:translateY(-2px);border-color:#d5d2fa}.stat-icon{width:32px;height:32px;border-radius:9px;display:grid;place-items:center;font-size:16px;margin-bottom:12px}.stat-icon.violet{background:#f0efff;color:#5a50db}.stat-icon.blue{background:#eaf3ff;color:#3577d1}.stat-icon.amber{background:#fff4df;color:#be831e;font-weight:700;font-size:12px}.stat-icon.green{background:#e6f7f1;color:#148467}.stat-label{display:block;color:#777b8d;font-size:11px}.stat-card strong{display:block;font-size:26px;line-height:1.2;letter-spacing:-.8px;margin:4px 0}.stat-card small{color:#9a9dac;font-size:10px}.section-heading{display:flex;justify-content:space-between;align-items:flex-end;margin-bottom:13px}.section-heading h2{font-size:16px;margin:0 0 4px;letter-spacing:-.2px}.section-heading p{font-size:11px;margin:0}.subtle-link{font-size:11px;color:var(--violet);font-weight:650}.panel{background:#fff;border:1px solid #e9eaf0;border-radius:12px;box-shadow:var(--shadow)}.recent-list{overflow:hidden}.recent-row{display:flex;align-items:center;gap:13px;padding:14px 18px;border-bottom:1px solid #f0f0f4;transition:.12s}.recent-row:last-child{border-bottom:0}.recent-row:hover{background:#fafaff}.recent-type{width:30px;height:30px;flex:0 0 30px;display:grid;place-items:center;border-radius:9px;background:#f1f0ff;color:#5a50db;font-weight:700}.recent-question{flex:1;min-width:0}.recent-question strong{display:block;font-size:12px;font-weight:620;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.recent-question small{display:block;color:#9a9dac;font-size:10px;margin-top:3px}.badge{display:inline-flex;align-items:center;padding:4px 8px;border:1px solid #e7e6fa;border-radius:20px;color:#6258bd;background:#f7f6ff;font-size:10px;font-weight:600;white-space:nowrap}.arrow{color:#adb0bf}.info-note{display:flex;align-items:center;gap:10px;margin-top:18px;padding:12px 15px;background:#f0efff;border-radius:9px;color:#625ba9}.info-note>span{display:grid;place-items:center;width:18px;height:18px;border-radius:50%;background:#dedcff;color:#5148c8;font-size:11px;font-weight:750}.info-note p{margin:0;font-size:11px}.filter-bar{display:flex;gap:9px;margin-bottom:15px}.filter-bar input,.filter-bar select{min-width:150px;padding:10px 12px;border:1px solid #e2e4eb;border-radius:8px;background:#fff;color:#35394c;outline:none;font-size:12px}.filter-bar input{flex:1}.filter-bar input:focus,.filter-bar select:focus,.field input:focus,.field textarea:focus{border-color:#928af0;box-shadow:0 0 0 3px #6358d51a}.table-panel{overflow:hidden}.table-scroll{overflow-x:auto}table{width:100%;border-collapse:collapse;text-align:left;min-width:680px}th{padding:12px 17px;background:#fafafd;border-bottom:1px solid #e9eaf0;color:#85899a;font-weight:650;text-transform:uppercase;letter-spacing:.08em;font-size:9px}td{padding:14px 17px;border-bottom:1px solid #f0f0f4;color:#5d6173;font-size:11px}tr:last-child td{border-bottom:0}.row-title{font-size:12px;color:#282c40;font-weight:630}.row-title:hover{color:var(--violet)}.icon-link{display:inline-grid;place-items:center;width:27px;height:27px;border:0;border-radius:6px;background:transparent;color:#787c91;cursor:pointer;font-size:15px;margin-left:3px}.icon-link:hover{background:#f1f0ff;color:var(--violet)}.table-footer{border-top:1px solid #eeeeF3;padding:11px 17px;color:#9296a5;font-size:10px}.empty-state{min-height:185px;display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;gap:7px;padding:22px;color:#888c9d}.empty-state strong{font-size:13px;color:#41455a}.empty-state span{font-size:11px;max-width:380px}.empty-icon{display:grid;place-items:center;width:37px;height:37px;border-radius:12px;background:#f0efff;color:#5b51cf;font-weight:750;font-size:18px;margin-bottom:3px}.empty-state .button{margin-top:8px}.user-cell{display:flex;align-items:center;gap:9px;color:#34384b}.avatar{display:grid;place-items:center;width:29px;height:29px;border-radius:50%;background:#ebeaff;color:#544bc5;font-size:12px;font-weight:700}.inline-form{display:inline}.text-danger{color:#c34d56!important}.back-link{display:inline-block;color:#74788a;font-size:11px;margin-bottom:4px}.back-link:hover{color:var(--violet)}.form-panel{padding:24px 26px}.form-grid{display:grid;grid-template-columns:1fr 1fr;gap:19px 22px}.field{display:flex;flex-direction:column;gap:7px}.field>span{font-size:11px;color:#45495c;font-weight:650}.field>span b{color:#d65d69}.field input,.field textarea{width:100%;padding:11px 12px;border:1px solid #e1e3eb;border-radius:8px;color:#282c40;outline:none;background:#fff;font-size:12px;transition:.15s}.field textarea{min-height:110px;resize:vertical;line-height:1.55}.field-hint{font-size:10px;color:#999dad;line-height:1.4}.form-grid>.field:first-child{grid-column:1/-1}.choice-section{margin-top:25px;padding-top:22px;border-top:1px solid #ececf1}.choice-section h2{font-size:14px;margin:0 0 3px}.choice-section>p{font-size:11px;margin:0 0 14px}.option-builder{display:flex;flex-direction:column;gap:9px;max-width:700px}.option-row{display:flex;align-items:center;gap:10px}.option-row .option-input{flex:1;min-width:0;padding:10px 12px;border:1px solid #e1e3eb;border-radius:8px;outline:none;font-size:12px}.option-row .option-input:focus{border-color:#928af0;box-shadow:0 0 0 3px #6358d51a}.radio-pick{position:relative;display:grid;place-items:center;width:20px;height:20px;cursor:pointer}.radio-pick input{position:absolute;opacity:0}.radio-pick span{width:16px;height:16px;border:1.5px solid #c7c9d5;border-radius:50%}.radio-pick input:checked+span{border:5px solid var(--violet)}.remove-option{border:0;background:none;color:#9296a5;font-size:20px;cursor:pointer}.remove-option:hover{color:#c34d56}.add-option{margin:12px 0 5px 30px;border:0;background:none;color:var(--violet);font-size:11px;font-weight:650;cursor:pointer;padding:4px}.form-actions{display:flex;justify-content:flex-end;gap:9px;margin-top:28px;padding-top:18px;border-top:1px solid #ececf1}.page-heading .title-with-badge{display:flex;align-items:center;gap:11px}.detail-card{padding:25px 28px}.detail-label{font-size:10px;text-transform:uppercase;letter-spacing:.11em;color:#8a8e9f;font-weight:700;margin:18px 0 7px}.detail-label:first-child{margin-top:0}.question-copy{font-size:16px;font-weight:570;line-height:1.6;color:#292d41;margin:0}.detail-card>p:not(.question-copy){margin:0;color:#505467;font-size:12px}.answer-list{padding:0;list-style:none;display:grid;gap:8px;max-width:720px}.answer-list li{display:flex;justify-content:space-between;align-items:center;gap:15px;border:1px solid #e8e9ef;border-radius:8px;padding:11px 13px;font-size:12px;color:#55596b}.answer-list li.correct{border-color:#bde5d9;background:#f2fbf7;color:#246c59}.answer-list em{font-size:10px;font-style:normal;font-weight:650;color:#168367;white-space:nowrap}.answer-box{border-left:3px solid #5a50d4;background:#f7f6ff;padding:13px 15px;border-radius:0 8px 8px 0;font-size:12px;color:#4a4e61;line-height:1.65}.delete-inline{margin-top:27px;padding-top:17px;border-top:1px solid #efeff3}.delete-inline button{border:0;background:none;padding:0;font-size:11px;font-weight:650;cursor:pointer}.notice{margin-bottom:16px;padding:11px 14px;border-radius:8px;font-size:12px}.notice.success{color:#176e58;background:#eaf8f2;border:1px solid #ccebdd}.notice.error{color:#a6424a;background:#fff0f1;border:1px solid #f3d4d7}.mobile-menu{display:none}
@media(max-width:1100px){.content{padding-left:27px;padding-right:27px}.topbar{padding:0 27px}.stats-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.banner-art{margin-right:0;transform:scale(.88);transform-origin:right center}}@media(max-width:760px){.sidebar{width:64px;padding:21px 8px}.brand{padding:0 5px 30px}.brand-name,.nav-label,.nav-link .nav-text,.side-card,.profile-info{display:none}.brand-mark{width:39px;height:39px}.nav-link{justify-content:center;padding:12px 5px}.nav-icon{font-size:18px}.profile{justify-content:center;padding:14px 0 0}.main{margin-left:64px}.content{padding:24px 17px 38px}.topbar{height:57px;padding:0 17px}.top-right .date{display:none}.welcome-banner{padding:27px 25px;min-height:232px}.welcome-banner h1{font-size:26px}.banner-art{opacity:.35;position:absolute;right:-20px;transform:scale(.8)}.stats-grid{gap:10px;margin:15px 0 28px}.stat-card{padding:14px}.page-heading{align-items:flex-start;flex-direction:column;margin-bottom:20px}.page-heading h1{font-size:23px}.heading-actions{width:100%;flex-wrap:wrap}.heading-actions .button{flex:1}.form-grid{grid-template-columns:1fr}.form-grid>.field:first-child{grid-column:auto}.form-panel{padding:19px 16px}.filter-bar{flex-wrap:wrap}.filter-bar input{flex-basis:100%}.filter-bar select{flex:1}.form-actions{margin-top:22px}.detail-card{padding:20px 17px}.page-heading>.button{align-self:flex-start}.recent-row{gap:9px;padding:12px}.recent-row .badge{display:none}}@media(max-width:400px){.stats-grid{grid-template-columns:1fr 1fr}.stat-label{font-size:10px}.stat-card strong{font-size:23px}.banner-actions{gap:12px}.button{padding:9px 11px}}
</style>
</head><body>
<div class="shell"><aside class="sidebar"><a class="brand" href="?page=dashboard"><span class="brand-mark">ND</span><span class="brand-name">Núcleo de Decisões<small>Corporate learning</small></span></a><div class="nav-label">Workspace</div><a class="nav-link <?= $activeNav === 'dashboard' ? 'active' : '' ?>" href="?page=dashboard"><span class="nav-icon">⌂</span><span class="nav-text">Visão geral</span></a><a class="nav-link <?= $activeNav === 'questions' ? 'active' : '' ?>" href="?page=questions"><span class="nav-icon">▤</span><span class="nav-text">Perguntas</span></a><a class="nav-link <?= $activeNav === 'users' ? 'active' : '' ?>" href="?page=users"><span class="nav-icon">♙</span><span class="nav-text">Usuários</span></a><div class="side-bottom"><div class="side-card"><strong>Primeira versão</strong><span>Cadastros estruturados. O fluxo do jogo poderá ser ativado em uma próxima etapa.</span></div><div class="profile"><span class="profile-avatar">ND</span><span class="profile-info"><strong>Administrador</strong><small>Painel de gestão</small></span></div></div></aside>
<main class="main"><header class="topbar"><div class="crumb">Workspace <span> / </span> <strong><?= e(match($page){'dashboard'=>'Visão geral','questions'=>'Perguntas','question'=>'Detalhes da pergunta','new-question'=>'Nova pergunta','edit-question'=>'Editar pergunta','users'=>'Usuários','new-user'=>'Novo usuário','edit-user'=>'Editar usuário',default=>'Visão geral'}) ?></strong></div><div class="top-right"><span><i class="live-dot"></i>Ambiente ativo</span><span class="date"><?= e(date('d/m/Y')) ?></span></div></header><section class="content">
<?php if ($flash): ?><div class="notice <?= e($flash['type']) ?>" role="status"><?= e($flash['message']) ?></div><?php endif; ?>
<?= pageBody($page, $questions, $users) ?>
</section></main></div>
<script>
function addOption(){const box=document.getElementById('option-builder');if(!box)return;const i=box.querySelectorAll('.option-row').length;const row=document.createElement('div');row.className='option-row';row.innerHTML='<label class="radio-pick" title="Marcar como correta"><input type="radio" name="correct_option" value="'+i+'"><span></span></label><input class="option-input" type="text" name="options[]" placeholder="Alternativa '+(i+1)+'" required><button type="button" class="remove-option" aria-label="Remover alternativa" onclick="removeOption(this)">×</button>';box.appendChild(row)}
function removeOption(button){const box=document.getElementById('option-builder');if(!box||box.querySelectorAll('.option-row').length<=2){alert('Mantenha pelo menos duas alternativas.');return}button.closest('.option-row').remove();box.querySelectorAll('.option-row').forEach((row,i)=>{row.querySelector('input[type=radio]').value=i;row.querySelector('.option-input').placeholder='Alternativa '+(i+1)})}
</script></body></html>

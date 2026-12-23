<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

function redirect_to(string $url): never
{
    header('Location: ' . $url, true, 303);
    exit;
}

function question_url(string $id): string
{
    return '?page=pergunta&id=' . rawurlencode($id);
}

$questions = $questionsStore->all();
$users = $usersStore->all();
$page = (string)($_GET['page'] ?? 'inicio');
$id = (string)($_GET['id'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    try {
        verify_csrf();
        if ($action === 'salvar_pergunta') {
            $questionId = trim((string)($_POST['id'] ?? ''));
            $type = (string)($_POST['type'] ?? 'choice');
            if (!in_array($type, ['choice', 'text'], true)) {
                throw new InvalidArgumentException('Selecione um tipo de pergunta válido.');
            }
            $prompt = trim((string)($_POST['prompt'] ?? ''));
            $title = trim((string)($_POST['title'] ?? ''));
            if (mb_strlen($prompt) < 5) {
                throw new InvalidArgumentException('Escreva uma pergunta com pelo menos 5 caracteres.');
            }
            if ($title === '') {
                throw new InvalidArgumentException('Informe o título ou cenário do desafio.');
            }
            $allIds = array_column($questions, 'id');
            $isEdit = $questionId !== '';
            if ($isEdit && !in_array($questionId, $allIds, true)) {
                throw new InvalidArgumentException('A pergunta que você tentou editar não existe mais.');
            }
            $validNextIds = array_fill_keys($allIds, true);
            if ($isEdit) {
                unset($validNextIds[$questionId]);
            }
            $nextQuestion = trim((string)($_POST['next_question_id'] ?? ''));
            if ($nextQuestion !== '' && !isset($validNextIds[$nextQuestion])) {
                throw new InvalidArgumentException('A próxima pergunta selecionada não é válida.');
            }

            $record = [
                'id' => $isEdit ? $questionId : make_id(),
                'title' => $title,
                'challenge' => trim((string)($_POST['challenge'] ?? '')),
                'prompt' => $prompt,
                'objective' => trim((string)($_POST['objective'] ?? '')),
                'type' => $type,
                'options' => [],
                'response_guidance' => '',
                'next_question_id' => null,
                'created_at' => date(DATE_ATOM),
                'updated_at' => date(DATE_ATOM),
            ];
            if ($isEdit) {
                $old = current(array_filter($questions, fn($row) => ($row['id'] ?? '') === $questionId));
                $record['created_at'] = $old['created_at'] ?? date(DATE_ATOM);
            }
            if ($type === 'choice') {
                $labels = $_POST['options'] ?? [];
                $nextIds = $_POST['option_next'] ?? [];
                if (!is_array($labels)) {
                    $labels = [];
                }
                $cleanOptions = [];
                foreach ($labels as $index => $label) {
                    $label = trim((string)$label);
                    if ($label === '') {
                        continue;
                    }
                    $optionNext = trim((string)($nextIds[$index] ?? ''));
                    if ($optionNext !== '' && !isset($validNextIds[$optionNext])) {
                        throw new InvalidArgumentException('Uma das alternativas aponta para uma pergunta inválida.');
                    }
                    $cleanOptions[] = [
                        'id' => make_id(),
                        'label' => $label,
                        'next_question_id' => $optionNext !== '' ? $optionNext : null,
                    ];
                }
                if (count($cleanOptions) < 2) {
                    throw new InvalidArgumentException('Uma pergunta de múltipla escolha precisa de pelo menos duas alternativas.');
                }
                $record['options'] = $cleanOptions;
            } else {
                $record['response_guidance'] = trim((string)($_POST['response_guidance'] ?? ''));
                $record['next_question_id'] = $nextQuestion !== '' ? $nextQuestion : null;
            }
            $record['updated_at'] = date(DATE_ATOM);
            if ($isEdit) {
                foreach ($questions as $index => $existing) {
                    if (($existing['id'] ?? '') === $questionId) {
                        $questions[$index] = $record;
                        break;
                    }
                }
            } else {
                $questions[] = $record;
            }
            $questionsStore->replaceAll($questions);
            set_flash('success', $isEdit ? 'Pergunta atualizada.' : 'Pergunta criada.');
            redirect_to(question_url($record['id']));
        }

        if ($action === 'excluir_pergunta') {
            $deleteId = (string)($_POST['id'] ?? '');
            $before = count($questions);
            $questions = array_values(array_filter($questions, fn($row) => ($row['id'] ?? '') !== $deleteId));
            if (count($questions) === $before) {
                throw new InvalidArgumentException('A pergunta já foi removida ou não existe.');
            }
            foreach ($questions as &$question) {
                if (($question['next_question_id'] ?? null) === $deleteId) {
                    $question['next_question_id'] = null;
                }
                if (isset($question['options']) && is_array($question['options'])) {
                    foreach ($question['options'] as &$option) {
                        if (($option['next_question_id'] ?? null) === $deleteId) {
                            $option['next_question_id'] = null;
                        }
                    }
                    unset($option);
                }
            }
            unset($question);
            $questionsStore->replaceAll($questions);
            set_flash('success', 'Pergunta e respostas associadas excluídas. Ligações para ela também foram removidas.');
            redirect_to('?page=perguntas');
        }

        if ($action === 'salvar_usuario') {
            $userId = trim((string)($_POST['id'] ?? ''));
            $name = trim((string)($_POST['name'] ?? ''));
            $email = trim((string)($_POST['email'] ?? ''));
            if (mb_strlen($name) < 2) {
                throw new InvalidArgumentException('Informe um nome com pelo menos 2 caracteres.');
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new InvalidArgumentException('Informe um e-mail válido.');
            }
            $exists = array_column($users, 'id');
            $isEdit = $userId !== '';
            if ($isEdit && !in_array($userId, $exists, true)) {
                throw new InvalidArgumentException('O usuário que você tentou editar não existe mais.');
            }
            foreach ($users as $existing) {
                if (strcasecmp((string)($existing['email'] ?? ''), $email) === 0 && ($existing['id'] ?? '') !== $userId) {
                    throw new InvalidArgumentException('Já existe um usuário com esse e-mail.');
                }
            }
            $record = [
                'id' => $isEdit ? $userId : make_id(),
                'name' => $name,
                'email' => $email,
                'role' => trim((string)($_POST['role'] ?? '')),
                'department' => trim((string)($_POST['department'] ?? '')),
                'created_at' => date(DATE_ATOM),
                'updated_at' => date(DATE_ATOM),
            ];
            if ($isEdit) {
                foreach ($users as $index => $existing) {
                    if (($existing['id'] ?? '') === $userId) {
                        $record['created_at'] = $existing['created_at'] ?? date(DATE_ATOM);
                        $users[$index] = $record;
                        break;
                    }
                }
            } else {
                $users[] = $record;
            }
            $usersStore->replaceAll($users);
            set_flash('success', $isEdit ? 'Usuário atualizado.' : 'Usuário cadastrado.');
            redirect_to('?page=usuarios');
        }

        if ($action === 'excluir_usuario') {
            $deleteId = (string)($_POST['id'] ?? '');
            $before = count($users);
            $users = array_values(array_filter($users, fn($row) => ($row['id'] ?? '') !== $deleteId));
            if (count($users) === $before) {
                throw new InvalidArgumentException('O usuário já foi removido ou não existe.');
            }
            $usersStore->replaceAll($users);
            set_flash('success', 'Usuário excluído.');
            redirect_to('?page=usuarios');
        }
        throw new InvalidArgumentException('Ação não reconhecida.');
    } catch (InvalidArgumentException $error) {
        set_flash('error', $error->getMessage());
    } catch (Throwable $error) {
        error_log((string)$error);
        set_flash('error', 'Não foi possível concluir a operação. Verifique os dados e tente novamente.');
    }
    $returnPage = match ($action) {
        'salvar_pergunta' => '?page=pergunta-form' . (!empty($_POST['id']) ? '&id=' . rawurlencode((string)$_POST['id']) : ''),
        'salvar_usuario' => '?page=usuario-form' . (!empty($_POST['id']) ? '&id=' . rawurlencode((string)$_POST['id']) : ''),
        'excluir_usuario' => '?page=usuarios',
        default => '?page=perguntas',
    };
    redirect_to($returnPage);
}

$questions = $questionsStore->all();
$users = $usersStore->all();
$questionById = [];
foreach ($questions as $questionRow) {
    $questionById[(string)($questionRow['id'] ?? '')] = $questionRow;
}
$question = $questionById[$id] ?? null;
$user = null;
foreach ($users as $userRow) {
    if (($userRow['id'] ?? '') === $id) {
        $user = $userRow;
        break;
    }
}
if ($page === 'pergunta' && $question === null) {
    http_response_code(404);
    set_flash('error', 'A pergunta solicitada não foi encontrada.');
    $page = 'perguntas';
}
if (!in_array($page, ['inicio', 'perguntas', 'pergunta', 'pergunta-form', 'usuarios', 'usuario-form'], true)) {
    http_response_code(404);
    $page = 'inicio';
}
if ($page === 'pergunta-form' && $id !== '' && $question === null) {
    http_response_code(404);
    set_flash('error', 'A pergunta solicitada não foi encontrada.');
    $page = 'perguntas';
}
if ($page === 'usuario-form' && $id !== '' && $user === null) {
    http_response_code(404);
    set_flash('error', 'O usuário solicitado não foi encontrado.');
    $page = 'usuarios';
}
$flash = consume_flash();
$template = dirname(__DIR__) . '/templates/' . match ($page) {
    'inicio' => 'home.php',
    'perguntas' => 'questions.php',
    'pergunta' => 'question-detail.php',
    'pergunta-form' => 'question-form.php',
    'usuarios' => 'users.php',
    'usuario-form' => 'user-form.php',
};
require dirname(__DIR__) . '/templates/header.php';
require $template;
require dirname(__DIR__) . '/templates/footer.php';

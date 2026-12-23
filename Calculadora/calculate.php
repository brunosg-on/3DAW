<?php
declare(strict_types=1);

function respond(int $statusCode, array $body): never
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode(
        $body,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION
    );
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    respond(405, [
        'ok' => false,
        'error' => [
            'code' => 'method_not_allowed',
            'message' => 'Use uma requisição POST para enviar os valores.',
        ],
    ]);
}

$contentType = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0]));
if ($contentType !== 'application/json') {
    respond(415, [
        'ok' => false,
        'error' => [
            'code' => 'unsupported_media_type',
            'message' => 'Envie os dados no formato application/json.',
        ],
    ]);
}

try {
    $input = json_decode(file_get_contents('php://input'), true, 512, JSON_THROW_ON_ERROR);
} catch (JsonException) {
    respond(400, [
        'ok' => false,
        'error' => [
            'code' => 'invalid_json',
            'message' => 'Não foi possível interpretar os dados enviados.',
        ],
    ]);
}

if (!is_array($input)) {
    respond(400, [
        'ok' => false,
        'error' => [
            'code' => 'invalid_payload',
            'message' => 'Envie um objeto JSON com os valores e a operação.',
        ],
    ]);
}

foreach (['left', 'right'] as $field) {
    if (!array_key_exists($field, $input) || (!is_int($input[$field]) && !is_float($input[$field]))) {
        respond(422, [
            'ok' => false,
            'error' => [
                'code' => 'invalid_number',
                'message' => 'Informe dois valores numéricos válidos.',
            ],
        ]);
    }

    if (!is_finite((float) $input[$field])) {
        respond(422, [
            'ok' => false,
            'error' => [
                'code' => 'non_finite_number',
                'message' => 'Os valores precisam ser números finitos.',
            ],
        ]);
    }
}

$operation = $input['operation'] ?? null;
$symbols = [
    'add' => '+',
    'subtract' => '−',
    'multiply' => '×',
    'divide' => '÷',
];

if (!is_string($operation) || !array_key_exists($operation, $symbols)) {
    respond(422, [
        'ok' => false,
        'error' => [
            'code' => 'invalid_operation',
            'message' => 'Selecione uma operação matemática válida.',
        ],
    ]);
}

$left = $input['left'];
$right = $input['right'];

if ($operation === 'divide' && (float) $right === 0.0) {
    respond(422, [
        'ok' => false,
        'error' => [
            'code' => 'division_by_zero',
            'message' => 'Não é possível dividir por zero.',
        ],
    ]);
}

switch ($operation) {
    case 'add':
        $result = $left + $right;
        break;
    case 'subtract':
        $result = $left - $right;
        break;
    case 'multiply':
        $result = $left * $right;
        break;
    case 'divide':
        $result = $left / $right;
        break;
}

if (!is_finite((float) $result)) {
    respond(422, [
        'ok' => false,
        'error' => [
            'code' => 'result_out_of_range',
            'message' => 'O resultado está fora do intervalo numérico suportado.',
        ],
    ]);
}

respond(200, [
    'ok' => true,
    'result' => $result,
    'operation' => $operation,
    'symbol' => $symbols[$operation],
]);

# Calculadora — Folha 01

Calculadora web em que o navegador envia os dados e o PHP executa as operações. O endpoint responde em JSON; o JavaScript apenas prepara a requisição, recebe a resposta e atualiza a interface.

## Executar localmente

Requer PHP CLI 8.1 ou superior. Na raiz do projeto, rode:

```sh
php -S 127.0.0.1:3000 -t public
```

Abra `http://127.0.0.1:3000` no navegador.

## API

`POST /api/calculate.php`, com `Content-Type: application/json`:

```json
{"left":24,"right":6,"operation":"divide"}
```

As operações aceitas são `add`, `subtract`, `multiply` e `divide`. Uma resposta de sucesso tem `ok`, `result`, `operation` e `symbol`. Erros de validação são retornados como JSON com uma mensagem e um código; dividir por zero retorna HTTP 422.

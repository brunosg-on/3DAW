# TODO — Calculadora PHP

- [x] **Interface envia dados e apresenta a resposta recebida** — O JavaScript deve somente enviar os dados, receber o resultado e colocar o resultado na tela. A interface permite informar os valores e selecionar uma operação matemática, envia os dados ao endpoint PHP e exibe na tela o resultado recebido do PHP. Verificado por requisições HTTP às quatro operações.
- [x] **Backend PHP calcula e retorna JSON** — O PHP é responsável pelo cálculo e por devolver o resultado em formato JSON. O endpoint valida os dados recebidos e retorna erros claros em JSON, inclusive para divisão por zero ou operação inválida; nenhuma operação aritmética é realizada no JavaScript. Verificado por requisições HTTP de sucesso, divisão por zero e JSON inválido.

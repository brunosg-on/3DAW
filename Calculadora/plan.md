# Plano — Calculadora PHP

## Abordagem e arquitetura

Aplicação web sem banco de dados e sem dependências JavaScript: uma página HTML/CSS apresenta os campos, escolhe a operação e contém uma região para o resultado. `public/js/app.js` envia os valores e a operação em JSON para `public/api/calculate.php`, recebe o JSON de resposta e atualiza a interface. O JavaScript não implementa operações aritméticas nem deriva o resultado; a única fonte do cálculo é o PHP. O endpoint valida o corpo e os tipos, limita as operações suportadas, trata divisão por zero, e responde com JSON e status HTTP coerentes, inclusive em erros.

A execução de desenvolvimento será o servidor embutido do PHP CLI, servindo `public/` na porta 3000 por meio do processo gerenciado pelo Webdev. PHP será instalado no ambiente de execução do sandbox; sem serviço externo ou persistência. O JSON de rotas registrará a rota pública `/`. Não há necessidade de build, banco de dados, autenticação, APIs externas nem imagens decorativas.

## Estrutura do projeto

- `public/index.html` — interface e marcação sem lógica de cálculo.
- `public/css/styles.css` — identidade visual, responsividade e estados da interface.
- `public/js/app.js` — leitura dos dados do formulário, requisição `fetch`, interpretação do JSON recebido e atualização visual/estados de carregamento ou erro; sem aritmética.
- `public/api/calculate.php` — validação, operações matemáticas e respostas JSON.
- `public/manus-routes.json` — manifesto da rota navegável `/`, disponibilizado antes de iniciar o servidor.
- `plan.md` — decisões de implementação e design.
- `TODO.md` — resultados e critérios de aceite derivados do pedido.

## Design aprovado

### Movimento
“Papel de cálculo”: uma calculadora contemporânea que toma emprestadas referências de cadernos de matemática e calculadoras de mesa.

### Princípios centrais
1. Precisão legível: valores, operação, estado e resultado são sempre fáceis de distinguir.
2. Calor sem distração: superfície em tons de papel, tinta escura e acentos terracota com contraste adequado.
3. Método visível: pequenas regras, índices e alinhamentos evocam uma folha de cálculo anotada.
4. Interface direta: formulário único, poucas decisões e resposta imediata, sem etapas supérfluas.

### Cor, layout e elementos de assinatura
A base creme `#F1E8D5` evoca papel; tinta castanho-escura mantém leitura; terracota `#8D493A` marca ação e foco. Layout editorial assimétrico com uma faixa de título e anotação lateral, enquanto o painel de cálculo funciona como uma folha presa sobre a mesa. Motivos: linha/margem de caderno, numeração monoespaçada de pequenos rótulos e painel de resultado com destaque de tinta.

### Interação e movimento
Controles com foco de teclado explícito, operação selecionada evidente, envio bloqueado durante a requisição e mensagens de erro visíveis; após resposta, destacar o resultado com uma animação curta e sutil de opacidade/deslocamento, respeitando `prefers-reduced-motion`. Não usar animações que prejudiquem a leitura.

### Tipografia
IBM Plex Sans para títulos e textos, com pilha de sistema como fallback; números e micro-rótulos com fontes monoespaçadas. Hierarquia clara entre título, orientação curta, campos e visor do resultado.

### Essência e voz
Posicionamento: uma ferramenta de aritmética cotidiana com o cálculo feito no servidor e uma interface inspirada em cadernos de matemática. Personalidade: metódica, clara, acolhedora. Microcopy direta e útil, como “Informe os valores e selecione a operação.” e “Resultado recebido do PHP”.

### Marca
Wordmark tipográfico “Cálculo / folha 01”, acompanhado de uma pequena marca geométrica de margem/linha, sem imagem ou dependência gráfica externa. Cor de marca: terracota `#8D493A`.

# Plano de implementação — Vaga

## Produto e arquitetura

Aplicação Web em português para busca e reserva de camas e quartos coletivos. A stack já inicializada é React + TypeScript + Tailwind no cliente, Express/tRPC no servidor e MySQL gerenciado com Drizzle. A API deve concentrar regras de disponibilidade, criação de reserva e cancelamento; o cliente envia datas sem horário e apresenta o intervalo como check-in às 12h e check-out às 12h, calculando a saída pelo número inteiro de diárias. Disponibilidade usa intervalos semiabertos `[entrada, saída)`, portanto uma vaga volta a ficar disponível exatamente ao meio-dia da data de saída.

A interface oferece escolha entre cama individual e quarto inteiro. A busca lista unidades livres por todo o período selecionado, com filtros de capacidade (4, 8, 12) e banheiro; cada opção mostra atributos da cama/quarto (beliche superior/inferior, proximidade da porta/janela, sol da manhã e ausência de sol). O catálogo inicial é demonstrativo e deve ser identificável como amostra, pois o usuário ainda não informou endereço, inventário real, tarifas ou política comercial adicional. Reservas armazenam hóspede, e-mail, datas, unidade e status, sem autenticação obrigatória nesta primeira versão; não armazenar qualquer número de cartão, CVV ou validade.

A hospedaria usa inicialmente o fuso `America/Sao_Paulo` (uma constante central a ajustar se o endereço real estiver em outro fuso). Entradas, saídas e o limite de cancelamento são comparados às 12h da data local; o cancelamento vence às 12h da data que corresponde a três dias de calendário antes da entrada. O fluxo de pagamento exibirá cartão de crédito como método pretendido, mas não fará cobrança nem pedirá os dados do cartão enquanto a integração Stripe não estiver configurada. A integração Stripe aparece desmarcada nas escolhas salvas; preservar essa decisão, não habilitar Stripe nem simular confirmação de pagamento real.

## Estrutura principal

- `client/src/pages/Home.tsx`: página de busca, filtros, opções de camas/quartos, modal de detalhes, formulário de hóspede e painel de reservas.
- `client/src/index.css`: identidade visual, componentes responsivos e estados de interação.
- `client/src/App.tsx`: roteamento e provedores existentes.
- `server/routers.ts`: procedimentos tRPC públicos de busca, criação e consulta/cancelamento por e-mail/código de reserva.
- `server/db.ts` e `drizzle/schema.ts`: persistência de reservas e checagem contra conflitos; manter o pool MySQL configurado no starter.
- `drizzle/0001_*.sql` e `drizzle/meta/`: migrações aditivas e determinísticas para as novas tabelas.
- `client/public/manus-routes.json`: inventário de rotas servido antes do início do dev server.

## Direção visual

Opções consideradas: (1) editorial de hospedaria boutique, verde pinho e areia — probabilidade 0,08; (2) painel tech azul, compacto e utilitário — probabilidade 0,06; (3) diário de viagem solar, terracota e amarelo — probabilidade 0,04. Selecionada: **editorial de hospedaria boutique**.

- **Movimento de design:** hospitalidade contemporânea editorial, com referência a revistas independentes de viagem e hospedarias urbanas.
- **Princípios:** acolhedor sem ornamentos excessivos; disponibilidade primeiro; detalhes da cama legíveis; linguagem simples e transparente sobre demonstrações e pagamento.
- **Filosofia de cor:** verde pinho comunica calma e confiança; fundo marfim reduz a frieza do checkout; argila/coral marca decisões e disponibilidade sem confundir sucesso com pendência.
- **Paradigma de layout:** cabeçalho editorial e faixa de busca horizontal; conteúdo em coluna de filtros lateral e listagem ampla com cartões de quarto, reorganizadas em coluna no celular.
- **Elementos de assinatura:** logotipo tipográfico com símbolo de cama/porta; cápsulas de amenidades em verde suave; marcadores de atributos da cama como pequenas etiquetas editoriais.
- **Interação:** controles explícitos, filtros atualizam resultados, seleção evidencia a cama/quarto e resumo do período permanece visível; ações críticas explicam as regras antes de confirmar.
- **Animação:** transições suaves e breves na expansão dos filtros, mudança de resultados e abertura de detalhes; respeitar `prefers-reduced-motion` e evitar animação decorativa prolongada.
- **Tipografia:** serifada editorial para títulos e sans-serif limpa para controles, preços e dados; escala responsiva com alta legibilidade.
- **Essência da marca:** “A cama certa para cada jeito de viajar” — acolhedora, clara, prática.
- **Voz:** headlines concisas e convidativas; microcopy factual. Exemplos: “Encontre seu canto.” / “Sua diária começa ao meio-dia e termina ao meio-dia.”
- **Wordmark:** “VAGA” em caixa alta, espaçamento amplo e símbolo linear de cama visto de lado integrado ao A.
- **Cor própria:** verde pinho profundo, apoiado por marfim e argila.

## Dependências e execução

Sem dependências novas. Usar helpers e scripts já existentes. Criar migração aditiva; desenvolvimento e publicação compartilham o mesmo banco gerenciado. Não habilitar Redis, Stripe ou outro serviço não aprovado. O fluxo de pagamento deve permanecer em modo demonstrativo até a configuração da integração pelo responsável pelo site.

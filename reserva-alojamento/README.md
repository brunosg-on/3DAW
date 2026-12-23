# ReservaFácil — sistema PHP de reservas

Aplicação self-hosted para pesquisar e solicitar reservas de vagas individuais ou de quartos inteiros. A interface é em português (Brasil), usa PHP 8.1+ e SQLite via PDO. O inventário inicial contém quartos de 4, 8 e 12 vagas, com as características de banheiro descritas no requisito.

> **Estado do pagamento:** esta entrega não processa cartões. Nenhum dado de cartão é solicitado ou armazenado. A solicitação fica em retenção temporária por 15 minutos e não é uma reserva confirmada até que um provedor de pagamento seja escolhido e integrado. Não apresente a aplicação como apta a receber pagamentos reais sem essa etapa.

## Funcionalidades

- Pesquisa de disponibilidade por data de entrada, número de diárias e filtro de banheiro.
- Cada diária é um intervalo de 12h a 12h; a sobreposição de reservas é calculada com os horários exatos.
- Listagem de vagas com quarto, capacidade, banheiro, tipo de cama, beliche em cima/baixo, proximidade da porta/janela, sol da manhã, exposição ao sol e observações.
- Seleção de várias vagas e opção de reservar o quarto inteiro, somente quando todas as vagas do quarto estão livres.
- Verificação transacional de disponibilidade para evitar dupla reserva concorrente.
- Cancelamento com código e chave secreta. O limite padrão é exatamente 72 horas antes do início (meio-dia da data inicial). O código/chave devem ser entregues ao hóspede por um canal seguro quando houver e-mail transacional configurado.
- Solicitações não pagas deixam de bloquear a disponibilidade automaticamente após 15 minutos.

## Instalação local

Requisitos: PHP 8.1 ou superior com as extensões `pdo_sqlite` e `sqlite3`; servidor Apache/Nginx ou PHP embutido para desenvolvimento. A pasta `data/` precisa ser gravável pelo usuário do PHP.

```bash
cd reserva-alojamento
php -S 127.0.0.1:8080 -t public
```

Abra `http://127.0.0.1:8080`. O banco `data/reservas.sqlite` e as tabelas de exemplo são criados automaticamente na primeira execução. Para usar outro local para o banco, configure `DB_PATH`. Para ajustar o fuso horário, configure `APP_TIMEZONE` (padrão: `America/Sao_Paulo`).

Em produção, configure o `DocumentRoot` para a pasta `public/`, habilite HTTPS, configure permissões restritas para `data/` e faça backup consistente do SQLite. Não exponha a raiz do projeto, `.env` ou banco na web. Use um processo de envio de e-mail para transmitir confirmações/chaves; não publique chaves em logs.

## Inventário e preço

Os quartos e vagas de exemplo são criados no primeiro acesso. Para cadastrar a operação real, substitua o inventário de demonstração nas tabelas `rooms` e `beds` no banco. `beds.price_cents` é o preço de uma diária em centavos. As características estruturadas são colunas da tabela `beds`; `notes` guarda detalhes adicionais. Faça backup antes de alterar o inventário.

## Pagamento com cartão — próximo passo obrigatório

A aplicação ainda não está conectada a um adquirente. Escolha um provedor (por exemplo, Stripe ou Mercado Pago) e integre o checkout hospedado pelo provedor, com confirmação de pagamento por webhook assinado. Não crie campos para receber número completo do cartão/CVV neste sistema. O fluxo necessário é: criar hold, abrir checkout seguro, validar webhook, marcar reserva como `CONFIRMED` somente após pagamento aprovado e tratar expiração/estorno de acordo com o provedor e a política comercial.

Antes de operar, também configure e-mail transacional, políticas de privacidade/termos, regras fiscais e de reembolso aplicáveis, monitoramento, backups e administração autenticada do inventário. Esta versão é um MVP operacional de consulta/solicitação e não substitui uma revisão de segurança para produção.

## Regras e limites do MVP

- Estadia: 1 a 180 diárias.
- Uma solicitação pode conter até 60 vagas.
- Reservas confirmadas bloqueiam a disponibilidade até cancelamento; solicitações aguardando pagamento bloqueiam por 15 minutos.
- Cancelamento de solicitações/ reservas permitido até `início - 72 horas`. Se o horário atual ultrapassou esse limite, o cancelamento é recusado.
- Não há painel administrativo, autenticação de clientes, envio de e-mail nem processador de pagamento nesta versão.

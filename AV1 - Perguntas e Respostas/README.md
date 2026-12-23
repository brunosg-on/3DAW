# Núcleo de Decisões

Aplicação web em PHP para administrar usuários e perguntas de treinamento corporativo.

## Requisitos

- PHP 8.1 ou superior
- Extensão `mbstring` habilitada

## Executar

Na pasta do projeto:

```bash
php -S 0.0.0.0:8080 -t public
```

Acesse `http://localhost:8080`.

## Funcionalidades

- Dashboard com totais e perguntas recentes.
- CRUD de usuários: criar, listar, editar e excluir; validação de e-mail, senha com hash e unicidade de e-mail.
- Criar, editar, listar, filtrar, consultar e excluir perguntas de múltipla escolha.
- Criar, editar, listar, filtrar, consultar e excluir perguntas com resposta de texto.
- Campos opcionais de objetivo do desafio e categoria.
- Exclusão da pergunta remove junto todas as respostas associadas.
- Proteção CSRF nos formulários e escape de conteúdo apresentado na interface.

## Persistência

Os usuários ficam em `storage/users.txt`, como registros JSON Lines em arquivo texto. As perguntas ficam em `storage/questions.json`. A pasta `storage/` está fora da raiz pública (`public/`) e as operações usam bloqueio de arquivo para reduzir conflitos de gravação.

## Escopo e segurança

Esta versão implementa somente cadastros e administração; ainda não há autenticação, perfis/permissões, execução de partidas ou encadeamento de desafios. Antes de expor a aplicação à internet, implemente autenticação e autorização para as telas administrativas, configure HTTPS e faça cópias de segurança dos arquivos de dados.

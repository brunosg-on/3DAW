# TODO — Gestor Decisões

- [x] Criar e editar perguntas de múltipla escolha com suas opções de resposta.
  - Critérios: permitir criar perguntas de múltipla escolha com alternativas e alterar o enunciado e as alternativas associadas.
- [x] Criar e editar perguntas com respostas de texto.
  - Critérios: permitir criar perguntas abertas para resposta em texto e alterar suas informações.
- [x] Listar e consultar perguntas e respostas.
  - Critérios: listar todas as perguntas e suas respostas; abrir os detalhes de uma pergunta específica.
- [x] Excluir perguntas e respostas associadas.
  - Critérios: excluir uma pergunta e remover junto as respostas associadas; remover também as ligações de outras perguntas que apontavam para ela.
- [x] Implementar CRUD de usuários com armazenamento em arquivos de texto.
  - Critérios: criar, consultar, editar e excluir usuários; persistir os registros em arquivos de texto, sem depender de banco de dados.
- [x] Persistir perguntas e respostas em arquivos de texto e oferecer as funcionalidades por telas.
  - Critérios: apresentar interface para o cadastro/gestão de perguntas e respostas, suportando perguntas de múltipla escolha e perguntas abertas; os desafios podem encadear decisões e incluir objetivos corporativos variados.

Validação concluída: lint de PHP sem erros; telas e manifesto com resposta HTTP 200; testes CRUD via HTTP aprovados para usuários, perguntas abertas e de múltipla escolha, consulta, busca, encadeamento e exclusão; arquivos de dados de teste limpos.

# Gestor Decisões

Aplicação em PHP para administrar perguntas e usuários em um jogo de treinamento corporativo. As telas de gestão são servidas em português e não dependem de banco de dados.

## Requisitos e execução

- PHP 8.1 ou superior com extensões padrão, incluindo `mbstring`.
- Da raiz do projeto, execute `php -S 127.0.0.1:3000 -t public public/router.php`.
- Acesse `http://127.0.0.1:3000`.

No Preview gerenciado, o servidor é executado pelo comando declarado no runtime do projeto.

## Funcionalidades

- Criar, listar, consultar, editar e excluir perguntas.
- Perguntas de múltipla escolha com duas ou mais alternativas.
- Perguntas com resposta aberta em texto e orientação opcional ao facilitador.
- Encadear alternativas ou perguntas abertas a uma próxima pergunta cadastrada.
- CRUD de usuários: nome, e-mail, cargo e área.
- Busca nas listas, proteção CSRF e escape de saída HTML.

## Arquivos de dados

Os registros são gravados em `data/perguntas.txt` e `data/usuarios.txt`, fora da raiz pública `public/`. O conteúdo de cada arquivo é JSON legível (texto UTF-8) para facilitar manutenção, cópia de segurança e migração futura. Os arquivos de registros são ignorados pelo Git; não versionar dados pessoais reais.

O build estático de contingência gera apenas uma página informativa em `dist/`; ele não executa o CRUD nem contém os arquivos PHP. Para usar as telas, execute a aplicação em um servidor com PHP conforme as instruções acima.

Este primeiro estágio não implementa autenticação, execução da jornada para participantes, pontuação ou permissões por perfil. Instale a aplicação em um servidor controlado e proteja o diretório de dados e o acesso ao painel antes de cadastrar dados reais.

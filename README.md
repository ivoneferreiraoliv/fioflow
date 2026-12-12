# Fio Flow

O Fio Flow reúne projetos de crochê, encomendas, materiais, tempo de produção e precificação. Foi desenvolvido como projeto acadêmico de extensão para apoiar artesãs que vendem suas peças e pessoas que praticam crochê por hobby.

## Por que usar

Anotações sobre prazos, consumo de fios, carreiras e tempo de trabalho podem ficar espalhadas entre cadernos e aplicativos. O Fio Flow reúne esses registros e permite aproveitar os dados de produção ao preparar uma estimativa de preço.

## O que a aplicação oferece

- **Projetos e etapas:** organize peças pessoais ou associe vários projetos a uma encomenda. Acompanhe quantidades e progresso por etapa e guarde imagens privadas de referência.
- **Clientes e encomendas:** consulte contatos e histórico, acompanhe prazos e ajuste a composição de cada pedido.
- **Materiais:** organize referências de preço por embalagem, indique pendências e registre separadamente quanto planeja usar e quanto utilizou em cada projeto.
- **Estúdio:** use contadores de pontos e carreiras, registre sessões com cronômetro e vincule o tempo a projetos e etapas quando desejar.
- **Precificação:** estime preços de forma independente, por projeto ou por encomenda. Revise materiais, mão de obra e despesas, compare acréscimo e margem e salve a simulação.
- **Painel inicial:** acompanhe prazos próximos, andamento e materiais pendentes da sua conta.

## Tecnologias e arquitetura

Laravel 13 reúne autenticação, regras de negócio e acesso ao PostgreSQL 18. O Inertia conecta o Laravel às páginas Vue 3 e TypeScript. A interface usa Tailwind CSS e é compilada pelo Vite. Pest cobre os fluxos e as regras de negócio. Consulte o [guia técnico](docs/guia-tecnico.md) para detalhes do modelo de dados, autorização e cálculos.

## Instalação local

Requisitos do ambiente validado: PHP 8.5 com `pdo_pgsql` e demais extensões exigidas pelo Composer, Composer 2, Node.js 24 com npm e Docker com Compose.

Na raiz do projeto, copie a configuração de exemplo e instale as dependências:

```sh
cp .env.example .env
composer install
npm ci
php artisan key:generate
```

Em `.env`, defina um valor local para `FIOFLOW_DB_PASSWORD`. O campo `DB_PASSWORD` já faz referência a esse valor. O Compose inicia o PostgreSQL em `127.0.0.1:5433` e usa o banco `fioflow`.

```sh
docker compose -p fioflow up -d postgres
docker compose -p fioflow ps
php artisan migrate
```

Quando o PostgreSQL estiver saudável, abra dois terminais para executar o Laravel e o Vite:

```sh
php artisan serve --host=127.0.0.1 --port=8001
```

```sh
npm run dev -- --host=127.0.0.1 --port=5174
```

Acesse [Fio Flow local](http://127.0.0.1:8001) e crie uma conta. Para experimentar com dados fictícios, defina também `FIOFLOW_DEMO_PASSWORD` no ambiente local e execute `php artisan db:seed`. O e-mail de demonstração é `fioflow.demo@example.test` e a senha é a definida no seu ambiente.

## Testes e build

Crie o banco de testes vazio uma vez. Gere os assets antes de executar a suíte em um clone novo:

```sh
docker exec fioflow-postgres createdb -U fioflow fioflow_testing
npm run build
php artisan test
vendor/bin/pint --test
```

O Pest usa `fioflow_testing` e confere o nome efetivo do banco antes dos testes de aplicação. Use um banco exclusivo para a suíte. O build verifica TypeScript e gera os artefatos em `public/build`.

## Escopo

A aplicação oferece acompanhamento de produção e estimativas de preço. O catálogo é uma referência de materiais e preços. Pagamentos, estoque empresarial, calendários externos e equipes ficam fora do escopo atual.

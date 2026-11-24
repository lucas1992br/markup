# Markup App — Project Phases

<!-- inputs: project-description.md@sha256:6b614a78fd53 user-stories.md@sha256:8b0de7f83bf1 database-schema.md@sha256:95ec993612f5 -->

## Overview

A Etapa 1 do Markup App é construída **fundação primeiro**: ambiente e pacotes (Phase 1), banco de dados completo com seeders (Phase 2), models com **todos os relacionamentos** e factories (Phase 3) e fundação de frontend TallStackUI (Phase 4). Depois vêm os fluxos, área por área: autenticação e perfis (5), cadastros (6–7), serviços de MC (8), pipeline e telas de importação (9–10), anúncios e SKUs não vinculados (11), pedidos (12), despesas e parâmetros (13), precificação (14), rentabilidade e dashboard (15), parsers reais de cada marketplace (16–18) e aceite (19). A análise avançada (Curva ABC, matriz, evolução — prioridade Medium) fica na Phase 20.

São **20 phases**. O **corte do MVP é a Phase 19**: ao concluí-la, todas as histórias High estão entregues e a cliente consegue importar os relatórios reais. As Phases 16–18 dependem de **arquivos xlsx reais** em `tests/fixtures/imports/<marketplace>/`; sem eles, o agente deve parar e reportar o bloqueio. Não existe `.spec/init/design/`: telas seguem os componentes padrão do TallStackUI descritos em `doc/projeto.md` §2.3. Cada phase é entregue a um agente pelo número.

**Conventions:**
- `[ ]` pending · `[x]` done in the codebase.
- Phases and sub-phases are numbered (`Phase 1`, `Phase 5.3`) for reference by AI agents.
- Business-logic tasks list the **feature tests** to generate; frontend-only tasks list validatable **acceptance criteria** and a **Design ref**.

---

## Phase 1: Fundação — Ambiente, pacotes e utilitários

**Goal:** deixar o projeto rodando em PostgreSQL com todos os pacotes aprovados instalados e utilitários numéricos testados. · **Depends on:** none · **Covers:** Tech Stack, Workflow 1, convenções numéricas

**Padrões para todas as phases:** seguir `AGENTS.md` (skills Laravel/Livewire/Tailwind/Pest, `search-docs` antes de APIs do ecossistema). Comandos PHP/Artisan/Composer rodam via Sail (`./vendor/bin/sail artisan …`, `./vendor/bin/sail composer …`, `./vendor/bin/sail test --compact`). Ao final de cada phase: `./vendor/bin/sail bin pint --dirty --format agent` e os testes da phase verdes. Identificadores de código em inglês; textos de tela em português (pt_BR). Cálculos em `app/Services`, nunca em componentes Livewire. Valores monetários nunca em `float`: usar `BcMath\Number` (ext bcmath, presente no runtime Sail 8.5), arredondamento half-up em 2 casas para dinheiro e 4 para percentuais.

### Phase 1.1: Ambiente

- [x] **Task:** Projeto base Laravel 13 + Livewire 4 + Tailwind 4 + Pest 5 + Sail (serviço `pgsql` PostgreSQL 18)
  - **Acceptance criteria:**
    - `composer.json` contém `laravel/framework ^13`, `livewire/livewire ^4`, `pestphp/pest ^5`; `compose.yaml` contém os serviços `laravel.test` e `pgsql`.
  - **Traces:** Tech Stack (project-description)

- [ ] **Task:** Configurar PostgreSQL, locale e fuso como padrão do projeto
  - **Acceptance criteria:**
    - `.env.example` com `DB_CONNECTION=pgsql`, `DB_HOST=pgsql`, `DB_PORT=5432`, `DB_DATABASE=markup_app`, `APP_LOCALE=pt_BR`, `APP_FALLBACK_LOCALE=pt_BR`, `APP_FAKER_LOCALE=pt_BR`, `QUEUE_CONNECTION=database`; `config/app.php` com timezone `America/Sao_Paulo`.
    - `phpunit.xml` roda os testes em `pgsql` no banco `testing` (criado pelo Sail); `database/database.sqlite` deixa de ser usado.
    - `./vendor/bin/sail artisan migrate:fresh` e `./vendor/bin/sail test --compact` passam contra o PostgreSQL.
  - **Feature tests:** `tests/Feature/EnvironmentTest.php` → a conexão padrão em testes é `pgsql`; `app()->getLocale()` é `pt_BR`.
  - **Traces:** Tech Stack (PostgreSQL 18, fila database)

- [ ] **Task:** Mensagens de validação e textos do framework em pt_BR
  - **Acceptance criteria:**
    - `lang/pt_BR/{validation,auth,pagination,passwords}.php` publicados (`lang:publish`) e traduzidos; atributos comuns (`email`, `password`, `name`, `sku`, `amount` etc.) com nomes em português.
    - Erro de validação `required` em um campo `sku` aparece como "O campo SKU é obrigatório.".
  - **Feature tests:** `tests/Feature/LocalizationTest.php` → mensagem de `required` retornada pelo validator está em português.
  - **Traces:** Workflow 1 (locale pt_BR)

### Phase 1.2: Pacotes aprovados

- [ ] **Task:** Instalar os pacotes aprovados na project-description: `tallstackui/tallstackui` (v4), `laravel/fortify`, `spatie/laravel-permission`, `spatie/laravel-activitylog`, `openspout/openspout`
  - **Acceptance criteria:**
    - Pacotes no `composer.json`/`composer.lock`; configs publicadas (`config/permission.php`, `config/activitylog.php`, `config/fortify.php`).
    - Migrations do spatie (roles, permissions, model_has_roles, model_has_permissions, role_has_permissions) e do activitylog (`activity_log`) publicadas em `database/migrations/`.
    - `FortifyServiceProvider` registrado; nenhum pacote fora desta lista é adicionado.
  - **Feature tests:** `tests/Feature/PackagesTest.php` → as classes `Spatie\Permission\Models\Role`, `Spatie\Activitylog\Models\Activity`, `OpenSpout\Reader\XLSX\Reader` e `Laravel\Fortify\Fortify` existem.
  - **Traces:** Tech Stack (TallStackUI, Fortify, spatie, openspout)

- [ ] **Task:** Configurar o TallStackUI com Tailwind 4 e personalização central
  - **Acceptance criteria:**
    - `resources/css/app.css` inclui as fontes/sources do TallStackUI conforme a documentação da v4; `@tallStackUiScript`/`@tallStackUiStyle` (ou equivalentes da v4) no layout base.
    - Cores primárias e estilos customizados apenas na personalização central do TallStackUI (ex.: `AppServiceProvider`), nunca tela a tela.
    - `npm run build` conclui sem erro e uma view de teste com `<x-button>` renderiza.
  - **Design ref:** nenhum — padrão TallStackUI (`doc/projeto.md` §2.3); não há `.spec/init/design/`.
  - **Traces:** Tech Stack, doc/projeto.md §2.3

### Phase 1.3: Utilitários numéricos

- [ ] **Task:** Classe `App\Support\Decimal` (ou helpers equivalentes) sobre `BcMath\Number` para soma, subtração, multiplicação, divisão e arredondamento half-up em 2 (dinheiro) e 4 (percentual) casas, com divisão por zero sinalizada
  - **Acceptance criteria:**
    - Nenhum cálculo de dinheiro do projeto usa `float`; a classe recebe/retorna `string` ou `BcMath\Number`.
    - `round('10.005', 2) === '10.01'`, `round('0.12345', 4) === '0.1235'`.
    - Divisão por zero lança exceção de domínio (`DivisionByZeroError` ou exceção própria), nunca retorna `INF`.
  - **Feature tests:** `tests/Unit/Support/DecimalTest.php` → arredondamento half-up; soma de 0.1 + 0.2 = 0.30 exato; divisão por zero lança exceção.
  - **Traces:** Key Concept "Formatos numéricos"; database-schema (decimal(14,2) / decimal(7,4))

- [ ] **Task:** Formatação pt_BR para exibição: moeda (`R$ 1.234,56`), percentual (`15,00%` a partir de `0.1500`) e competência (`11/2026`)
  - **Acceptance criteria:**
    - Helpers/Blade components `<x-money :value="…">` e `<x-percent :value="…">` usam a formatação acima; valores negativos aparecem com sinal e em vermelho.
    - `null` aparece como `—`.
  - **Feature tests:** `tests/Unit/Support/FormatTest.php` → `1234.5` → `R$ 1.234,50`; `0.1500` → `15,00%`; `-10` → `-R$ 10,00`; `null` → `—`.
  - **Traces:** Key Concept "Formatos numéricos"

---

## Phase 2: Fundação — Banco de dados e seeders

**Goal:** criar todas as tabelas do schema e os seeders de lookups, perfis e admin inicial. · **Depends on:** Phase 1 · **Covers:** database-schema (todas as tabelas), US-1.1, US-1.2

**Padrões:** ver Phase 1. Migrations via `./vendor/bin/sail artisan make:migration`. Tipos: dinheiro `decimal(14,2)`, percentual `decimal(7,4)`. FKs de domínio `restrictOnDelete()`; filhos (`product_costs`, `product_components`, `import_errors`, `order_items`) `cascadeOnDelete()` do pai. Nada de colunas enum nem soft deletes.

### Phase 2.1: Migrations

- [ ] **Task:** Migration adicionando `is_active boolean not null default true` à tabela `users`
  - **Acceptance criteria:**
    - `users.is_active` existe com default `true`; `UserFactory` continua funcionando.
  - **Feature tests:** coberto pelo `SchemaTest` (abaixo).
  - **Traces:** US-1.1, US-1.3, table users

- [ ] **Task:** Migrations das lookup tables `marketplaces`, `order_statuses` (com `generates_revenue`), `reconciliation_statuses`, `import_types`, `import_statuses` (com `is_final`) e `expense_categories`
  - **Acceptance criteria:**
    - Colunas, `unique` em `slug` (e em `name` para `expense_categories`) e defaults exatamente como no DBML.
  - **Feature tests:** coberto pelo `SchemaTest`.
  - **Traces:** tables marketplaces, order_statuses, reconciliation_statuses, import_types, import_statuses, expense_categories

- [ ] **Task:** Migrations de cadastros: `marketplace_accounts`, `products`, `product_costs`, `product_components`, `listings`, `marketplace_fees`
  - **Acceptance criteria:**
    - Uniques: `marketplace_accounts(marketplace_id, store_name)`, `products.sku`, `product_costs(product_id, effective_from)`, `product_components(kit_product_id, component_product_id)`, `listings(marketplace_account_id, listing_code, variation)`, `marketplace_fees(marketplace_account_id, effective_from)`.
    - `listings.variation` é `not null default ''`; índice em `listings.product_id`.
  - **Feature tests:** coberto pelo `SchemaTest`.
  - **Traces:** tables marketplace_accounts, products, product_costs, product_components, listings, marketplace_fees

- [ ] **Task:** Migrations de importação: `imports` e `import_errors` (`row_data jsonb`)
  - **Acceptance criteria:**
    - Colunas e índices `(marketplace_account_id, created_at)` e `import_errors.import_id` como no DBML.
  - **Feature tests:** coberto pelo `SchemaTest`.
  - **Traces:** tables imports, import_errors, US-3.1, US-3.4

- [ ] **Task:** Migrations de vendas: `orders` e `order_items`, incluindo campos da Etapa 2 nulos e índice parcial de itens não vinculados
  - **Acceptance criteria:**
    - `orders` com unique `(marketplace_account_id, order_code)` e índices `(marketplace_account_id, sold_at)` e `sold_at`; `received_net_amount`, `payout_date`, `expected_payout_date`, `reconciliation_status_id` nulos.
    - `order_items.product_id`/`listing_id`/`unit_cost`/`packaging_cost`/`tax_amount`/`contribution_margin` nulos; `external_variation not null default ''`.
    - Índice parcial PostgreSQL `order_items (external_listing_code, external_variation) WHERE product_id IS NULL`.
  - **Feature tests:** coberto pelo `SchemaTest`.
  - **Traces:** tables orders, order_items, US-3.2, US-4.1

- [ ] **Task:** Migrations de precificação: `fixed_expenses` (com `copied_from_id` autorreferente e unique `(competence_month, copied_from_id)`) e `pricing_parameters` (unique `competence_month`)
  - **Acceptance criteria:**
    - Colunas, tipos e defaults como no DBML.
  - **Feature tests:** coberto pelo `SchemaTest`.
  - **Traces:** tables fixed_expenses, pricing_parameters, US-6.1, US-6.2, US-6.3

- [ ] **Task:** Teste de schema cobrindo constraints críticas
  - **Acceptance criteria:**
    - `migrate:fresh` cria todas as tabelas do DBML mais `activity_log`, `roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions`.
  - **Feature tests:** `tests/Feature/Database/SchemaTest.php` → todas as tabelas existem; inserir `orders` duplicado na mesma conta com o mesmo `order_code` falha; mesmo `order_code` em contas diferentes é aceito; `products.sku` duplicado falha; `listings` duplicado (conta+código+variação) falha; excluir um `order` remove seus `order_items`; excluir `marketplace_accounts` com pedidos falha (restrict).
  - **Traces:** database-schema (Notes & Conventions), US-3.2

### Phase 2.2: Seeders

- [ ] **Task:** Seeders idempotentes das lookups com os valores de "Lookup Table Seeds"
  - **Acceptance criteria:**
    - `marketplaces`: mercado_livre, shopee, tiktok_shop. `order_statuses`: pago, enviado, entregue, cancelado (`generates_revenue=false`), devolvido (`generates_revenue=false`). `reconciliation_statuses`: pendente, conciliado, divergente, nao_creditado. `import_types`: pedidos (ativo), repasses (`is_active=false`). `import_statuses`: pendente, processando, concluida (final), concluida_com_erros (final), falhou (final). `expense_categories`: Aluguel, Salários, Pró-labore, Contabilidade, Software/Assinaturas, Outros.
    - Seeders usam `updateOrCreate` por `slug`; rodar duas vezes não duplica.
  - **Feature tests:** `tests/Feature/Database/LookupSeederTest.php` → contagens exatas após rodar 2 vezes; `cancelado` e `devolvido` com `generates_revenue=false`.
  - **Traces:** Lookup Table Seeds; tables marketplaces, order_statuses, reconciliation_statuses, import_types, import_statuses, expense_categories

- [ ] **Task:** Seeder de perfis e permissões (spatie) com a matriz de acesso
  - **Acceptance criteria:**
    - Permissões: `manage-users`, `manage-accounts`, `manage-fees`, `manage-products`, `manage-listings`, `manage-imports`, `link-skus`, `view-orders`, `view-margins`, `view-dashboard`, `view-analytics`, `manage-expenses`, `manage-pricing-parameters`, `use-pricing`.
    - `admin`: todas. `financeiro`: `manage-fees`, `manage-imports`, `link-skus`, `view-orders`, `view-margins`, `view-dashboard`, `view-analytics`, `manage-expenses`, `manage-pricing-parameters`, `use-pricing`. `operacional`: `manage-products`, `manage-listings`, `link-skus`, `view-orders`.
    - Idempotente; cache de permissões resetado ao final.
  - **Feature tests:** `tests/Feature/Database/RolePermissionSeederTest.php` → cada perfil tem exatamente as permissões da matriz; `operacional` não tem `view-margins`; rodar 2 vezes não duplica.
  - **Traces:** US-1.2, tables roles, permissions, role_has_permissions, model_has_roles, model_has_permissions

- [ ] **Task:** Seeder do usuário Admin inicial a partir de `ADMIN_NAME`/`ADMIN_EMAIL`/`ADMIN_PASSWORD` (declarados em `.env.example`, sem valores reais) e `DatabaseSeeder` chamando todos os seeders na ordem
  - **Acceptance criteria:**
    - Sem as variáveis, o seeder pula com aviso (não cria usuário com senha padrão).
    - Usuário criado com `is_active=true` e perfil `admin`; reexecutar não duplica.
  - **Feature tests:** `tests/Feature/Database/AdminUserSeederTest.php` → com env definida cria admin com perfil `admin`; sem env não cria usuário.
  - **Traces:** US-1.1, US-1.3 (sem auto-cadastro), table users

---

## Phase 3: Fundação — Models, relacionamentos e factories

**Goal:** todos os models com relacionamentos completos, casts, auditoria e factories com estados úteis. · **Depends on:** Phase 2 · **Covers:** todas as tabelas do schema

**Padrões:** ver Phase 1. Models via `make:model`; sem `$guarded = []` genérico — usar `$fillable`. Casts: dinheiro `decimal:2`, percentual `decimal:4`, datas `date`, booleanos `boolean`, `row_data` `array`. Nenhum relacionamento fica para phases posteriores.

### Phase 3.1: Models

- [ ] **Task:** Models de lookup `Marketplace`, `OrderStatus`, `ReconciliationStatus`, `ImportType`, `ImportStatus`, `ExpenseCategory` com relacionamentos inversos e helper `::fromSlug(string $slug): static` (com cache em memória)
  - **Acceptance criteria:**
    - `Marketplace hasMany MarketplaceAccount`; `OrderStatus hasMany Order`; `ReconciliationStatus hasMany Order`; `ImportType`/`ImportStatus hasMany Import`; `ExpenseCategory hasMany FixedExpense`.
    - Constantes de slug na classe (ex.: `OrderStatus::CANCELED = 'cancelado'`) para não espalhar strings.
    - `fromSlug` com slug inexistente lança `ModelNotFoundException`.
  - **Feature tests:** `tests/Feature/Models/LookupModelsTest.php` → `fromSlug` retorna o registro semeado; slug inválido lança exceção; relações inversas carregam.
  - **Traces:** tables marketplaces, order_statuses, reconciliation_statuses, import_types, import_statuses, expense_categories

- [ ] **Task:** `User` com `HasRoles`, cast `is_active`, scope `active()`, relação `hasMany Import`, e `LogsActivity` (sem logar `password`/`remember_token`)
  - **Acceptance criteria:**
    - Atualizar nome de um usuário gera um registro em `activity_log`; o campo `password` nunca aparece nas propriedades logadas.
  - **Feature tests:** `tests/Feature/Models/UserModelTest.php` → `assignRole('financeiro')` concede permissões da matriz; alteração gera activity sem senha.
  - **Traces:** US-1.2, US-1.3, tables users, roles, model_has_roles

- [ ] **Task:** Models de cadastro: `MarketplaceAccount` (belongsTo Marketplace; hasMany Listing, MarketplaceFee, Import, Order), `Product` (hasMany ProductCost, Listing, OrderItem; `components()` belongsToMany Product via `product_components` com pivot `quantity`; `kits()` inverso), `ProductCost`, `ProductComponent` (pivot model), `Listing` (belongsTo Product, MarketplaceAccount; hasMany OrderItem), `MarketplaceFee` (belongsTo MarketplaceAccount)
  - **Acceptance criteria:**
    - Scopes `active()` em `MarketplaceAccount` e `Product`.
    - `LogsActivity` em `MarketplaceAccount`, `Product`, `ProductCost`, `ProductComponent`, `Listing`, `MarketplaceFee` (somente campos alterados).
  - **Feature tests:** `tests/Feature/Models/CatalogModelsTest.php` → kit com 2 componentes retorna `components` com `pivot->quantity`; `product->listings`, `account->marketplace`, `listing->product` carregam; alteração de produto gera activity.
  - **Traces:** tables marketplace_accounts, products, product_costs, product_components, listings, marketplace_fees; US-2.1–US-2.5

- [ ] **Task:** Models de importação e vendas: `Import` (belongsTo User, MarketplaceAccount, ImportType, ImportStatus; hasMany ImportError, Order), `ImportError`, `Order` (belongsTo MarketplaceAccount, OrderStatus, ReconciliationStatus nullable, Import; hasMany OrderItem), `OrderItem` (belongsTo Order, Product nullable, Listing nullable)
  - **Acceptance criteria:**
    - `OrderItem` scopes `unlinked()` (`product_id is null`) e `linked()`; `Order` scope `soldBetween($from, $to)` e `generatingRevenue()` (via `order_statuses.generates_revenue`).
    - `Import` helpers `isFinal()` e `markAs(string $statusSlug)`.
  - **Feature tests:** `tests/Feature/Models/SalesModelsTest.php` → `unlinked()` retorna só itens sem produto; `generatingRevenue()` exclui cancelado/devolvido; `import->orders` e `order->items` carregam.
  - **Traces:** tables imports, import_errors, orders, order_items; US-3.1–US-3.4, US-4.1

- [ ] **Task:** Models de precificação: `FixedExpense` (belongsTo ExpenseCategory; `copiedFrom()` belongsTo self; `copies()` hasMany self; scope `forCompetence`), `PricingParameter` (scope/finder `forCompetence(CarbonInterface $month)`), ambos com `LogsActivity`
  - **Acceptance criteria:**
    - `competence_month` sempre normalizado para o 1º dia do mês ao salvar (mutator).
  - **Feature tests:** `tests/Feature/Models/PricingModelsTest.php` → salvar com `2026-11-17` grava `2026-11-01`; `copiedFrom`/`copies` funcionam; `PricingParameter::forCompetence` retorna o registro do mês.
  - **Traces:** tables fixed_expenses, pricing_parameters; US-6.1–US-6.3

### Phase 3.2: Factories

- [ ] **Task:** Factories para todos os models de domínio com estados: `User` (`admin()`, `financeiro()`, `operacional()`, `inactive()`), `Product` (`kit()`, `inactive()`), `Order` (`canceled()`, `returned()`, `forAccount()`), `OrderItem` (`unlinked()`, `forProduct()`), `Import` (`processing()`, `failed()`), `FixedExpense` (`recurring()`), `PricingParameter`, `MarketplaceFee`, `Listing`, `MarketplaceAccount`, `ProductCost`
  - **Acceptance criteria:**
    - Factories usam lookups semeados via `fromSlug` (testes usam `seed` dos lookups em `Pest.php` ou trait).
    - Valores coerentes: `gross_amount = quantity × unit_price`; `expected_net_amount ≤ gross_amount`.
  - **Feature tests:** `tests/Feature/Models/FactoriesTest.php` → cada factory cria um registro válido; estados `kit()`, `canceled()`, `unlinked()` produzem os atributos esperados.
  - **Traces:** AGENTS.md (factories), todas as tabelas de domínio

---

## Phase 4: Fundação — Frontend (layout e componentes compartilhados)

**Goal:** layout autenticado com sidebar por área, layout de visitante e componentes reutilizáveis. · **Depends on:** Phase 1, Phase 3 · **Covers:** Workflow 1 (layout), doc/projeto.md §2.3

**Padrões:** ver Phase 1. Usar skills `livewire-development` e `tailwindcss-development`. Componentes TallStackUI (`x-layout`, `x-side-bar`, `x-table`, `x-modal`, `x-slide`, `x-toast`, `x-dialog`, `x-stats`, `x-date`, `x-select.styled`, `x-upload`).

### Phase 4.1: Layouts

- [ ] **Task:** Layout autenticado `resources/views/components/layouts/app.blade.php` com TallStackUI: sidebar agrupada (Dashboard; Operação: Importações, Pedidos, SKUs não vinculados; Análise: Rentabilidade por SKU, Curva ABC, Matriz, Evolução; Precificação: Despesas fixas, Parâmetros, Simulador, Desvio de margem; Cadastros: Produtos, Anúncios, Contas, Taxas, Usuários) e header com nome do usuário e logout
  - **Acceptance criteria:**
    - Cada item do menu é exibido somente com a permissão correspondente (`@can`); itens de páginas ainda não implementadas não aparecem (rota inexistente → item oculto via `Route::has`).
    - Item ativo destacado; sidebar colapsa em telas < 1024px.
    - Toasts e dialogs do TallStackUI disponíveis em qualquer página (`<x-toast />`, `<x-dialog />`).
  - **Feature tests:** `tests/Feature/Layout/SidebarTest.php` → usuário `operacional` não vê "Despesas fixas" nem "Usuários"; `admin` vê todos os itens com rota registrada.
  - **Design ref:** nenhum — padrão TallStackUI (`doc/projeto.md` §2.3).
  - **Traces:** US-1.2, Workflow 1

- [ ] **Task:** Layout de visitante `components/layouts/guest.blade.php` (card central com nome do app) para a tela de login
  - **Acceptance criteria:**
    - Renderiza sem sidebar; responsivo de 360px a desktop.
  - **Design ref:** nenhum — padrão TallStackUI.
  - **Traces:** US-1.1

### Phase 4.2: Componentes compartilhados

- [ ] **Task:** Componente Blade `<x-page-header title subtitle>` com slot de ações e `<x-empty-state message>` para listas vazias
  - **Acceptance criteria:**
    - Usado por todas as páginas das phases seguintes; estado vazio com ícone e mensagem.
  - **Design ref:** nenhum — padrão TallStackUI.
  - **Traces:** doc/projeto.md §2.3

- [ ] **Task:** Componentes de filtro reutilizáveis: seletor de competência (mês/ano), período (`x-date` range) e seletor de marketplace/conta (`x-select.styled` agrupado por marketplace, somente contas ativas por padrão)
  - **Acceptance criteria:**
    - Usáveis com `wire:model.live` em qualquer componente Livewire; valor padrão = mês corrente.
    - O seletor de conta permite "Todas" e filtro por marketplace inteiro.
  - **Design ref:** nenhum — padrão TallStackUI.
  - **Traces:** US-5.1, US-5.2, US-5.3, US-6.1

- [ ] **Task:** Trait Livewire `WithTableControls` (busca, ordenação e paginação para `x-table`) e trait `InteractsWithToasts` padronizando sucesso/erro
  - **Acceptance criteria:**
    - Ordenação só aceita colunas de uma allowlist declarada no componente (coluna inválida é ignorada).
    - Paginação padrão 15 itens; busca com debounce.
  - **Feature tests:** `tests/Feature/Livewire/TableControlsTest.php` → componente de teste ignora `sortBy` fora da allowlist; busca filtra resultados.
  - **Traces:** doc/projeto.md §2.3 (listagens)

- [ ] **Task:** Estrutura de rotas `routes/web.php`: grupo `auth` + middleware `active` (Phase 5) com rotas nomeadas por área (`dashboard`, `imports.*`, `orders.*`, `unlinked-skus.*`, `profitability.*`, `pricing.*`, `catalog.*`, `users.*`) registradas conforme cada phase implementa; `/` redireciona para a tela inicial do perfil
  - **Acceptance criteria:**
    - Páginas são componentes Livewire de página inteira; rotas usam middleware `can:<permissão>`.
    - Rota `home` antiga (`welcome`) removida.
  - **Feature tests:** `tests/Feature/Routing/HomeRedirectTest.php` → visitante em `/` vai para `login`.
  - **Traces:** US-1.1, US-1.2

---

## Phase 5: Autenticação, perfis e usuários

**Goal:** login via Fortify, bloqueio de inativos, autorização por perfil e gestão de usuários. · **Depends on:** Phase 4 · **Covers:** US-1.1, US-1.2, US-1.3, Workflow 1

**Padrões:** ver Phase 1. Autorização sempre no servidor: middleware `can:` nas rotas e `$this->authorize()`/`Gate` dentro de cada ação Livewire.

### Phase 5.1: Login

- [ ] **Task:** Configurar Fortify somente com login/logout (sem `registration`, sem `resetPasswords`, sem `emailVerification`), view de login TallStackUI em pt_BR e `Fortify::authenticateUsing` rejeitando usuários inativos
  - **Acceptance criteria:**
    - `GET /register` retorna 404.
    - Credenciais inválidas e usuário inativo mostram a mesma mensagem genérica ("Credenciais inválidas.").
    - Rate limiting de login do Fortify ativo (5 tentativas/minuto por e-mail+IP).
  - **Feature tests:** `tests/Feature/Auth/LoginTest.php` → login válido autentica; senha errada não autentica e mostra mensagem genérica; e-mail inexistente mostra a mesma mensagem; usuário `inactive()` não autentica; `/register` 404; 6ª tentativa em 1 min é bloqueada.
  - **Design ref:** nenhum — padrão TallStackUI (layout guest).
  - **Traces:** US-1.1

- [ ] **Task:** Redirecionamento pós-login por perfil (Admin/Financeiro → `dashboard`; Operacional → `orders.index`), logout para `login` e middleware `active` que desloga usuário desativado durante a sessão
  - **Acceptance criteria:**
    - Enquanto `dashboard`/`orders.index` não existirem, o redirect aponta para a rota nomeada (as phases 12/15 criam as páginas).
    - Usuário desativado pelo Admin é deslogado na próxima requisição.
  - **Feature tests:** `tests/Feature/Auth/RedirectTest.php` → financeiro vai para `dashboard`; operacional para `orders.index`; logout redireciona ao login; usuário desativado em sessão é deslogado; rota autenticada sem login redireciona ao login.
  - **Traces:** US-1.1

### Phase 5.2: Autorização

- [ ] **Task:** Registrar middlewares do spatie (`role`, `permission`) e página 403 em pt_BR no layout da aplicação
  - **Acceptance criteria:**
    - Acesso a rota sem permissão retorna 403 com página "Acesso negado" e link para a tela inicial.
  - **Feature tests:** `tests/Feature/Auth/AuthorizationTest.php` → para cada par (perfil, rota protegida existente) da matriz, status 200 ou 403 conforme a permissão (dataset Pest); `operacional` em `users.index` → 403.
  - **Traces:** US-1.2

### Phase 5.3: Usuários

- [ ] **Task:** Tela `Users\Index` (`users.index`, permissão `manage-users`): `x-table` com busca por nome/e-mail, perfil, status, paginação
  - **Acceptance criteria:**
    - Colunas: nome, e-mail, perfil, ativo; badge para inativo.
  - **Design ref:** nenhum — padrão TallStackUI.
  - **Traces:** US-1.3

- [ ] **Task:** Form Object `UserForm` + modal de criação/edição: nome, e-mail único, senha inicial (mín. 8, obrigatória só na criação), perfil obrigatório (um), ativo
  - **Acceptance criteria:**
    - Admin não pode desativar a si mesmo nem trocar o próprio perfil de `admin` (erro de validação).
    - Perfil aplicado com `syncRoles`; alterações registradas no `activity_log`.
    - Toast de sucesso; erros inline.
  - **Feature tests:** `tests/Feature/Users/ManageUsersTest.php` → admin cria usuário com perfil `financeiro`; e-mail duplicado falha; senha < 8 falha; admin tentando se desativar falha; admin tentando remover o próprio perfil admin falha; financeiro chamando a ação Livewire recebe 403; edição gera activity.
  - **Design ref:** nenhum — padrão TallStackUI (`x-modal`).
  - **Traces:** US-1.3, table users

---

## Phase 6: Contas de marketplace e taxas

**Goal:** CRUD de contas (lojas) e de taxas por conta com vigência. · **Depends on:** Phase 5 · **Covers:** US-2.1, US-2.5, Workflow 2

**Padrões:** ver Phase 1. Cadastros com Livewire Form Objects em `x-modal`/`x-slide`, confirmação de exclusão com `x-dialog`, feedback com toast.

### Phase 6.1: Contas

- [ ] **Task:** Tela `Catalog\Accounts\Index` (`catalog.accounts.index`, permissão `manage-accounts`): lista de contas com marketplace, nome da loja, ativo; filtro por marketplace
  - **Acceptance criteria:**
    - Os três marketplaces aparecem como opções fixas (não há CRUD de marketplaces).
  - **Design ref:** nenhum — padrão TallStackUI.
  - **Traces:** US-2.1, tables marketplaces, marketplace_accounts

- [ ] **Task:** `AccountForm` (criar/editar) e exclusão de conta
  - **Acceptance criteria:**
    - Marketplace e nome obrigatórios; nome único por marketplace (mesmo nome em marketplaces diferentes é permitido).
    - Mais de uma conta no mesmo marketplace é permitida.
    - Excluir conta com pedidos, importações, anúncios ou taxas é bloqueado com mensagem "Desative a conta em vez de excluir"; sem vínculos, exclui após `x-dialog`.
  - **Feature tests:** `tests/Feature/Catalog/ManageAccountsTest.php` → cria duas contas Shopee; nome duplicado no mesmo marketplace falha; mesmo nome em outro marketplace passa; exclusão com pedido falha; exclusão sem vínculos passa; financeiro recebe 403.
  - **Design ref:** nenhum — padrão TallStackUI.
  - **Traces:** US-2.1, table marketplace_accounts

### Phase 6.2: Taxas

- [ ] **Task:** Service `App\Services\Pricing\MarketplaceFeeResolver::forAccount(MarketplaceAccount, CarbonInterface $date): ?MarketplaceFee` retornando a taxa de `effective_from` mais recente ≤ data
  - **Acceptance criteria:**
    - Sem taxa vigente retorna `null`.
  - **Feature tests:** `tests/Unit/Services/MarketplaceFeeResolverTest.php` (ou Feature com DB) → com taxas em 01/01 e 01/06, data 15/03 retorna a de 01/01; data 01/06 retorna a de 01/06; data anterior a todas retorna `null`.
  - **Traces:** US-2.5, table marketplace_fees

- [ ] **Task:** Tela `Catalog\Fees\Index` (`catalog.fees.index`, permissão `manage-fees`) + `FeeForm`: por conta, comissão % (0–100, digitada em % e gravada como fração com 4 casas), tarifa fixa, frete médio, vigente desde; lista com histórico e destaque da vigente
  - **Acceptance criteria:**
    - `effective_from` único por conta (erro amigável).
    - Comissão fora de 0–100 é rejeitada; valores monetários ≥ 0.
    - Taxas não são usadas no cálculo de MC (garantido nas Phases 8/15).
  - **Feature tests:** `tests/Feature/Catalog/ManageFeesTest.php` → cria taxa 16% gravando `0.1600`; comissão 120 falha; mesma vigência na mesma conta falha; operacional recebe 403.
  - **Design ref:** nenhum — padrão TallStackUI.
  - **Traces:** US-2.5, table marketplace_fees

---

## Phase 7: Produtos, histórico de custo e kits

**Goal:** CRUD de produtos com histórico de custo, kits e o resolvedor de custo por data. · **Depends on:** Phase 6 · **Covers:** US-2.2, US-2.3, Workflow 2

**Padrões:** ver Phase 1.

### Phase 7.1: Custo

- [ ] **Task:** Service `App\Services\Costs\ProductCostResolver::costAt(Product, CarbonInterface $date): string` — produto simples: `product_costs` com `effective_from` mais recente ≤ data (fallback para `products.replacement_cost` se não houver histórico anterior); kit: Σ (custo do componente na data × quantidade)
  - **Acceptance criteria:**
    - `packagingCost(Product): string` retorna `products.packaging_cost` atual (do kit, para kits).
    - Kit sem componentes lança exceção de domínio.
  - **Feature tests:** `tests/Feature/Services/ProductCostResolverTest.php` → custos 10,00 em 01/01 e 12,00 em 01/06: venda 15/03 → 10,00, 10/06 → 12,00; kit com 2×A(10,00) + 1×B(5,00) → 25,00; kit usa custo dos componentes na data da venda.
  - **Traces:** US-2.2, US-2.3, US-3.3, tables product_costs, product_components

- [ ] **Task:** Service `ProductCostUpdater::update(Product, string $cost, CarbonInterface $effectiveFrom)` que grava nova linha em `product_costs` e sincroniza `products.replacement_cost` quando a vigência é a mais recente
  - **Acceptance criteria:**
    - Mesma data de vigência atualiza a linha existente em vez de duplicar.
    - Nunca altera `order_items` (snapshot).
  - **Feature tests:** `tests/Feature/Services/ProductCostUpdaterTest.php` → novo custo cria histórico e atualiza `replacement_cost`; custo retroativo (vigência antiga) não altera `replacement_cost`; `order_items.unit_cost` existentes permanecem iguais.
  - **Traces:** US-2.2, Key Concept "Snapshot de custo", table product_costs

### Phase 7.2: Telas de produto

- [ ] **Task:** Tela `Catalog\Products\Index` (`catalog.products.index`, permissão `manage-products`): `x-table` com SKU, nome, custo atual (kits: custo calculado), embalagem, kit, ativo; busca por SKU/nome, filtro ativo/inativo, ordenação e paginação
  - **Acceptance criteria:**
    - Lista sem N+1 (kits carregam componentes com eager loading).
  - **Design ref:** nenhum — padrão TallStackUI.
  - **Traces:** US-2.2

- [ ] **Task:** `ProductForm` em `x-slide`: SKU (único), nome, custo de reposição + "vigente desde" (padrão hoje), embalagem, ativo; histórico de custo listado no slide
  - **Acceptance criteria:**
    - Custos ≥ 0 com 2 casas; SKU obrigatório e único.
    - Alterar o custo usa `ProductCostUpdater`.
    - Produto com `order_items` ou `listings` não pode ser excluído (mensagem "Desative o produto"); sem vínculos, exclui após `x-dialog`.
  - **Feature tests:** `tests/Feature/Catalog/ManageProductsTest.php` → cria produto e primeira linha de histórico; SKU duplicado falha; custo negativo falha; alterar custo cria histórico; exclusão com venda falha; financeiro recebe 403.
  - **Design ref:** nenhum — padrão TallStackUI (`x-slide`).
  - **Traces:** US-2.2, tables products, product_costs

- [ ] **Task:** Edição de kit no `ProductForm`: com `is_kit`, seção de componentes (produto + quantidade inteira ≥ 1) e custo do kit calculado ao vivo
  - **Acceptance criteria:**
    - Kit não pode conter a si mesmo nem outro kit; kit sem componentes não salva; componente repetido é rejeitado.
    - Desmarcar `is_kit` remove os componentes após confirmação.
  - **Feature tests:** `tests/Feature/Catalog/ManageKitsTest.php` → salva kit com 2 componentes; kit contendo a si mesmo falha; kit contendo kit falha; quantidade 0 falha; kit sem componentes falha; custo exibido = soma ponderada.
  - **Design ref:** nenhum — padrão TallStackUI.
  - **Traces:** US-2.3, table product_components

---

## Phase 8: Serviços de cálculo da margem de contribuição

**Goal:** serviços puros e testados de rateio, snapshot, imposto e MC usados pela importação e pela vinculação. · **Depends on:** Phase 7 · **Covers:** US-3.3, Workflow 3 (passo 5), Key Concepts MC/Rateio/Snapshot

**Padrões:** ver Phase 1. Nenhum `float`; usar `App\Support\Decimal`. Taxas de marketplace e despesas fixas **não** entram em nenhum cálculo desta phase.

### Phase 8.1: Cálculos

- [ ] **Task:** `App\Services\Profitability\OrderAllocator`: distribui `fees`, `seller_shipping`, `other_discounts` e `return_cost` do pedido entre os itens proporcionalmente a `gross_amount`, com o último item absorvendo a diferença de arredondamento, e calcula `net_amount = gross − allocated_fees − allocated_shipping − allocated_discounts`
  - **Acceptance criteria:**
    - Σ `allocated_*` dos itens = valor do pedido, ao centavo, para qualquer número de itens.
    - Pedido com `gross_amount` total 0 distribui igualmente (sem divisão por zero).
  - **Feature tests:** `tests/Unit/Services/OrderAllocatorTest.php` → pedido de 1 item recebe 100% das tarifas; 3 itens de 33,33/33,33/33,34 com tarifas 10,00 somam exatamente 10,00; gross 0 não lança erro; `net_amount` conforme fórmula.
  - **Traces:** US-3.3, Key Concept "Rateio de tarifas", table order_items

- [ ] **Task:** `App\Services\Profitability\ContributionMarginCalculator::forItem(...)`: `tax = gross × tax_rate`; `MC = net − (unit_cost + packaging_cost) × qty − tax`; pedido cujo status tem `generates_revenue=false`: tax 0 e `MC = −allocated_return_cost`
  - **Acceptance criteria:**
    - Retorna `tax_amount` e `contribution_margin` arredondados em 2 casas.
    - `MC%` (`marginRate`) = MC ÷ gross; com gross 0 retorna `null`.
  - **Feature tests:** `tests/Unit/Services/ContributionMarginCalculatorTest.php` → exemplo: gross 100,00, net 80,00, custo 30,00, embalagem 2,00, qty 1, imposto 6% → tax 6,00 e MC 42,00 e MC% 0,4200; qty 2 multiplica custo; cancelado com return_cost 15,00 → MC −15,00 e tax 0; devolvido idem; gross 0 → MC% null.
  - **Traces:** US-3.3, Key Concept "Margem de contribuição"

- [ ] **Task:** `App\Services\Profitability\OrderItemCostingService::apply(OrderItem)`: para item vinculado, grava snapshot (`unit_cost` via `ProductCostResolver` na `orders.sold_at`, `packaging_cost`), busca `tax_rate` em `pricing_parameters` da competência de `sold_at` e grava `tax_amount`/`contribution_margin`; item não vinculado fica com esses campos `null`
  - **Acceptance criteria:**
    - Snapshot só é gravado se ainda for `null` ou se o item foi recriado na importação (nunca recalculado por mudança posterior de custo).
    - **Regra provisória (Open Question):** sem `pricing_parameters` na competência, `tax_amount` e `contribution_margin` ficam `null` e o item conta como "aguardando parâmetros"; salvar os parâmetros recalcula (Phase 13).
    - `recalculateTaxForCompetence(CarbonInterface $month)` recalcula imposto e MC de todos os itens vinculados da competência sem tocar no snapshot de custo.
  - **Feature tests:** `tests/Feature/Services/OrderItemCostingServiceTest.php` → item vinculado recebe snapshot do custo da data da venda e MC; mudar o custo depois e reaplicar não altera `unit_cost`; item não vinculado permanece `null`; sem parâmetros da competência MC fica `null`; `recalculateTaxForCompetence` atualiza imposto/MC com o novo `tax_rate`; kit usa custo dos componentes.
  - **Traces:** US-3.3, US-6.3, Key Concept "Snapshot de custo", tables order_items, pricing_parameters

- [ ] **Task:** Métrica de agregação ponderada `App\Services\Profitability\WeightedAverages`: `marginPerUnit = Σ MC ÷ Σ qty`; `marginRate = Σ MC ÷ Σ gross` (gross de pedidos sem receita conta 0)
  - **Acceptance criteria:**
    - Nunca média simples de percentuais; Σ 0 retorna `null`.
  - **Feature tests:** `tests/Unit/Services/WeightedAveragesTest.php` → itens (MC 10, qty 1, gross 100) e (MC 90, qty 9, gross 300) → MC/unidade 10,00 e MC% 0,2500 (não 0,1750 da média simples); listas vazias → null.
  - **Traces:** US-5.2, Key Concept "Médias ponderadas"

---

## Phase 9: Pipeline de importação de pedidos (backend)

**Goal:** contrato de parser, DTOs, job em fila idempotente com log de erros, usando um importer de fixture para testes. · **Depends on:** Phase 8 · **Covers:** US-3.1, US-3.2, US-3.3, US-3.4, Workflow 3

**Padrões:** ver Phase 1. Leitura de xlsx sempre em streaming (openspout). Fila `database`; testes usam `Queue::fake()` ou execução síncrona do job.

### Phase 9.1: Contrato e DTOs

- [ ] **Task:** Interface `App\Imports\Contracts\MarketplaceImporter` (`supports(Marketplace): bool`, `validateHeader(array $header): void` lançando `InvalidImportLayoutException`, `parse(string $path): iterable<ParsedRow>`) e DTOs `App\Imports\Data\ImportedOrder` / `ImportedOrderItem` (readonly) com todos os campos de `orders`/`order_items` em formato interno (valores como string decimal, datas `CarbonImmutable`, status como slug)
  - **Acceptance criteria:**
    - `ParsedRow` carrega o número da linha e o DTO **ou** a mensagem de erro, para o job registrar `import_errors` sem abortar.
    - Um pedido de várias linhas (um item por linha) é agrupado pelo parser em um `ImportedOrder` com N itens.
  - **Feature tests:** `tests/Unit/Imports/ImportedOrderTest.php` → DTO rejeita status fora dos slugs de `order_statuses`; total do pedido = soma dos itens.
  - **Traces:** US-3.1, Workflow 3, doc/projeto.md §2.3 (formato interno único)

- [ ] **Task:** `App\Imports\ImporterRegistry` resolvendo o importer pelo marketplace da conta, e `App\Imports\Fixture\FixtureImporter` (ativado só em testes) que lê um xlsx simples de colunas internas, usado pelos testes desta phase; xlsx de exemplo em `tests/fixtures/imports/fixture/`
  - **Acceptance criteria:**
    - Marketplace sem importer registrado gera falha de importação "Importador ainda não disponível para <marketplace>" (Phases 16–18 registram os reais).
  - **Feature tests:** `tests/Feature/Imports/ImporterRegistryTest.php` → registry retorna o FixtureImporter em testes; marketplace sem importer lança exceção tratada.
  - **Traces:** US-3.1, Workflow 3

### Phase 9.2: Processamento

- [ ] **Task:** Service `App\Services\Imports\OrderUpsertService::upsert(MarketplaceAccount, ImportedOrder, Import)`: upsert por `(marketplace_account_id, order_code)`, recria os itens, resolve `listing`/`product` por conta + `listing_code` + `variation`, aplica `OrderAllocator` e `OrderItemCostingService`, grava `import_id` da importação atual — tudo em transação por pedido
  - **Acceptance criteria:**
    - Importar o mesmo conteúdo 2× mantém contagens de pedidos e itens e os totais.
    - Pedido existente com status novo (entregue → devolvido) é atualizado e a MC recalculada.
    - Itens sem anúncio ficam `product_id = null` com `external_listing_code`/`external_sku`/`external_variation` preenchidos.
  - **Feature tests:** `tests/Feature/Imports/OrderUpsertServiceTest.php` → primeira importação cria pedido e itens com MC; segunda idêntica não duplica; mudança para `devolvido` zera receita e MC = −return_cost; item sem anúncio fica não vinculado; mesmo `order_code` em outra conta cria pedido separado; `orders.import_id` aponta para a última importação.
  - **Traces:** US-3.2, US-3.3, tables orders, order_items, listings

- [ ] **Task:** Job `App\Jobs\ProcessOrderImport` (fila database): marca `processando` + `started_at`, valida cabeçalho, itera linhas, grava `import_errors` (linha, mensagem, `row_data`) para linhas inválidas sem abortar, contabiliza `total_rows/ok_rows/error_rows` e finaliza como `concluida`, `concluida_com_erros` ou `falhou` (cabeçalho inválido ou exceção inesperada, com `failure_message`) + `finished_at`
  - **Acceptance criteria:**
    - Cabeçalho inválido: nenhum pedido gravado, status `falhou` com mensagem clara.
    - Exceção inesperada no meio: status `falhou`, mensagem registrada, pedidos já confirmados permanecem (transação por pedido).
    - Job não roda em paralelo para a mesma importação (`ShouldBeUnique` por `import_id`).
  - **Feature tests:** `tests/Feature/Imports/ProcessOrderImportTest.php` → arquivo válido → `concluida` com contagens corretas; 2 linhas inválidas → `concluida_com_erros`, 2 `import_errors` e demais pedidos gravados; cabeçalho errado → `falhou` sem pedidos; exceção simulada → `falhou` com `failure_message`.
  - **Traces:** US-3.1, US-3.4, tables imports, import_errors, import_statuses

- [ ] **Task:** Action `App\Actions\Imports\StartOrderImport` (armazena o upload em `storage/app/private/imports/{id}.xlsx`, cria `imports` com tipo `pedidos`, status `pendente`, usuário e conta, despacha o job) e `ReprocessImport` (reseta contagens, apaga `import_errors` anteriores, status `pendente`, redespacha com o mesmo arquivo)
  - **Acceptance criteria:**
    - Só aceita conta ativa e tipo de importação ativo (`repasses` inativo é rejeitado).
    - Reprocessar uma importação em `processando` é bloqueado.
    - Reprocessar não duplica pedidos (idempotência).
  - **Feature tests:** `tests/Feature/Imports/StartOrderImportTest.php` → cria importação `pendente` e despacha job (`Queue::fake`); conta inativa falha; tipo `repasses` falha; reprocessar limpa erros e redespacha; reprocessar em `processando` falha; reprocessar 2× mantém o número de pedidos.
  - **Traces:** US-3.1, US-3.2, US-3.4, tables imports, import_types

---

## Phase 10: Telas de importação

**Goal:** upload, acompanhamento em tempo real, detalhe com erros e reprocessamento. · **Depends on:** Phase 9 · **Covers:** US-3.1, US-3.4, Workflow 3 (passos 1 e 7)

**Padrões:** ver Phase 1. Upload com `x-upload` + `WithFileUploads`.

### Phase 10.1: Telas

- [ ] **Task:** Tela `Imports\Index` (`imports.index`, permissão `manage-imports`): botão "Nova importação" abrindo modal com conta (somente ativas) e arquivo; lista com conta, arquivo original, usuário, status (badge por cor), linhas total/ok/erro, início/fim; `wire:poll.5s` ativo apenas enquanto houver importação não final
  - **Acceptance criteria:**
    - Arquivo não `.xlsx` (mimes `xlsx`) é rejeitado com mensagem; tamanho máximo 20 MB; conta obrigatória.
    - Após enviar, toast "Importação enfileirada" e a linha aparece como `pendente`.
    - Sem importações em andamento, o poll é desligado.
  - **Feature tests:** `tests/Feature/Imports/ImportsPageTest.php` → financeiro envia xlsx e uma importação é criada; `.csv` é rejeitado; sem conta falha; operacional recebe 403; `poll` presente somente quando há importação `processando`/`pendente`.
  - **Design ref:** nenhum — padrão TallStackUI (`x-upload`, `x-table`).
  - **Traces:** US-3.1

- [ ] **Task:** Tela `Imports\Show` (`imports.show`): resumo da importação, `failure_message` quando houver, lista paginada de `import_errors` (linha, mensagem, dados expandíveis) e botão "Reprocessar" com `x-dialog` de confirmação
  - **Acceptance criteria:**
    - Botão reprocessar desabilitado enquanto `processando`/`pendente`.
    - Erros paginados em 25 por página.
  - **Feature tests:** `tests/Feature/Imports/ImportShowPageTest.php` → mostra os erros da importação; reprocessar chama `ReprocessImport` e limpa erros; reprocessar desabilitado em `processando`.
  - **Design ref:** nenhum — padrão TallStackUI (`x-dialog`).
  - **Traces:** US-3.4

---

## Phase 11: Anúncios e SKUs não vinculados

**Goal:** CRUD de anúncios e tela de vinculação que retroage o vínculo e a MC aos itens pendentes. · **Depends on:** Phase 9 · **Covers:** US-2.4, US-4.1, Workflow 2 (passo 4), Workflow 4

**Padrões:** ver Phase 1.

### Phase 11.1: Vinculação

- [ ] **Task:** Service `App\Services\Catalog\PendingItemLinker::linkListing(Listing): int` — atualiza todos os `order_items` não vinculados de pedidos da mesma conta com `external_listing_code` = `listing_code` e `external_variation` = `variation`, define `product_id`/`listing_id` e aplica `OrderItemCostingService` (snapshot pela data de cada venda); retorna quantos itens foram vinculados
  - **Acceptance criteria:**
    - Itens de outras contas com o mesmo código não são afetados.
    - Executa em transação; idempotente.
  - **Feature tests:** `tests/Feature/Services/PendingItemLinkerTest.php` → 3 itens pendentes do mesmo anúncio ficam vinculados com MC; item de outra conta permanece pendente; variação diferente não vincula; snapshot usa o custo vigente em cada `sold_at`; segunda execução retorna 0.
  - **Traces:** US-4.1, US-2.4, table order_items

- [ ] **Task:** Observer/evento: ao criar ou alterar `listing_code`/`variation` de um `Listing`, chamar `PendingItemLinker::linkListing`
  - **Acceptance criteria:**
    - Criar anúncio pelo CRUD ou pela tela de pendentes vincula itens já importados.
  - **Feature tests:** `tests/Feature/Catalog/ListingObserverTest.php` → criar anúncio vincula itens pendentes correspondentes.
  - **Traces:** US-2.4 (critério "criar anúncio dispara vinculação"), US-4.1

### Phase 11.2: Telas

- [ ] **Task:** Tela `Catalog\Listings\Index` (`catalog.listings.index`, permissão `manage-listings`) + `ListingForm`: produto (busca por SKU/nome), conta, código do anúncio, SKU da plataforma, variação (opcional), preço atual; filtros por conta e produto e busca por código/SKU da plataforma
  - **Acceptance criteria:**
    - Unicidade conta + código + variação com erro amigável; preço atual ≥ 0 opcional.
    - Excluir anúncio com itens vinculados é bloqueado.
  - **Feature tests:** `tests/Feature/Catalog/ManageListingsTest.php` → cria anúncio; duplicado falha; mesmo código com variação diferente passa; exclusão com itens falha; financeiro recebe 403.
  - **Design ref:** nenhum — padrão TallStackUI.
  - **Traces:** US-2.4, table listings

- [ ] **Task:** Tela `UnlinkedSkus\Index` (`unlinked-skus.index`, permissão `link-skus`): itens pendentes agrupados por conta + código do anúncio + SKU da plataforma + variação, com nº de itens e valor bruto pendente; ação "Vincular" (escolher produto existente) e "Criar produto e vincular" (somente com `manage-products`)
  - **Acceptance criteria:**
    - Vincular cria o `listing` e todos os itens do grupo saem da lista com MC calculada; toast com a quantidade vinculada.
    - Usuário sem `manage-products` não vê "Criar produto".
    - Contador de grupos pendentes exibido como badge no item de menu "SKUs não vinculados".
  - **Feature tests:** `tests/Feature/UnlinkedSkus/LinkSkusPageTest.php` → grupo é listado com total correto; vincular a produto existente cria anúncio e zera pendências do grupo; operacional e financeiro podem vincular; financeiro não pode criar produto pela tela; admin cria produto e vincula.
  - **Design ref:** nenhum — padrão TallStackUI.
  - **Traces:** US-4.1, tables listings, order_items

---

## Phase 12: Pedidos

**Goal:** consulta de pedidos com filtros e detalhe, com MC visível apenas a quem pode. · **Depends on:** Phase 11 · **Covers:** US-5.1, Workflow 5 (passo 1)

**Padrões:** ver Phase 1.

### Phase 12.1: Telas

- [ ] **Task:** Tela `Orders\Index` (`orders.index`, permissão `view-orders`): `x-table` com data, conta, código, status, valor bruto, tarifas, frete, valor líquido previsto e — com `view-margins` — MC; filtros marketplace/conta, status, período (`x-date` range) e busca por código; ordenação e paginação
  - **Acceptance criteria:**
    - Somente leitura (sem ações de edição/exclusão).
    - Filtros combináveis; período padrão = mês corrente.
    - Sem N+1 (eager loading de conta, marketplace, status).
  - **Feature tests:** `tests/Feature/Orders/OrdersPageTest.php` → filtro por status retorna só pedidos do status; filtro por período exclui pedidos fora; busca por código encontra o pedido; operacional não vê a coluna MC; financeiro vê.
  - **Design ref:** nenhum — padrão TallStackUI.
  - **Traces:** US-5.1, table orders

- [ ] **Task:** Detalhe do pedido (`x-slide` ou `orders.show`): itens com produto (ou "não vinculado" com link para a tela de pendentes), quantidade, preço, rateios, custo snapshot, imposto e MC (MC/custos ocultos sem `view-margins`)
  - **Acceptance criteria:**
    - Item aguardando parâmetros mostra "MC pendente — cadastre os parâmetros da competência".
  - **Feature tests:** `tests/Feature/Orders/OrderDetailTest.php` → detalhe mostra itens; operacional não recebe valores de custo/MC no HTML.
  - **Design ref:** nenhum — padrão TallStackUI.
  - **Traces:** US-5.1, table order_items

---

## Phase 13: Despesas fixas e parâmetros de precificação

**Goal:** lançamento de despesas, cópia de recorrentes e parâmetros por competência com DF% calculado. · **Depends on:** Phase 8 · **Covers:** US-6.1, US-6.2, US-6.3, Workflow 6

**Padrões:** ver Phase 1.

### Phase 13.1: Serviços

- [ ] **Task:** Service `App\Services\Pricing\RecurringExpenseCopier::copyToNextMonth(CarbonInterface $month): int` — copia despesas `is_recurring` da competência para a seguinte com `copied_from_id`, ignorando as já copiadas
  - **Acceptance criteria:**
    - Executar 2× não duplica (unique `competence_month, copied_from_id`).
    - Despesas não recorrentes não são copiadas.
  - **Feature tests:** `tests/Feature/Services/RecurringExpenseCopierTest.php` → 2 recorrentes + 1 não recorrente → copia 2; segunda execução copia 0; dezembro copia para janeiro do ano seguinte.
  - **Traces:** US-6.2, table fixed_expenses

- [ ] **Task:** Service `App\Services\Pricing\FixedExpenseRateCalculator::calculate(CarbonInterface $month): ?string` — DF% = Σ despesas fixas da competência ÷ média do faturamento bruto (pedidos que geram receita) dos meses anteriores com faturamento, até `config('pricing.fixed_expense_rate_window_months', 6)` meses
  - **Acceptance criteria:**
    - Sem nenhum mês anterior com faturamento retorna `null`.
    - Retorna também a base do cálculo (total de despesas, meses usados, média) para a tela.
    - Pedidos cancelados/devolvidos não entram no faturamento.
  - **Feature tests:** `tests/Feature/Services/FixedExpenseRateCalculatorTest.php` → despesas 10.000 e faturamento 100.000/meses em 3 meses → 0,1000; sem histórico → null; pedidos cancelados ignorados; janela limita a 6 meses.
  - **Traces:** US-6.3, Key Concept "Parâmetros de precificação", tables fixed_expenses, pricing_parameters, orders

- [ ] **Task:** Service `PricingParameterService::save(month, data)`: grava `pricing_parameters` (DF% efetivo = manual se `is_fixed_expense_rate_manual`, senão o calculado; `calculated_fixed_expense_rate` sempre atualizado) e, quando `tax_rate` muda ou a competência é criada, chama `OrderItemCostingService::recalculateTaxForCompetence`
  - **Acceptance criteria:**
    - DF% calculado `null` exige valor manual (erro de validação).
    - Percentuais 0–100 (gravados como fração).
  - **Feature tests:** `tests/Feature/Services/PricingParameterServiceTest.php` → salvar com override usa o manual; sem histórico e sem manual falha; alterar `tax_rate` recalcula imposto e MC dos itens da competência; criar parâmetros preenche MC dos itens "aguardando parâmetros".
  - **Traces:** US-6.3, US-3.3, table pricing_parameters

### Phase 13.2: Telas

- [ ] **Task:** Tela `Pricing\Expenses\Index` (`pricing.expenses.index`, permissão `manage-expenses`): seletor de competência, `x-table` de despesas com total do mês e subtotal por categoria, `ExpenseForm` (categoria, descrição, valor > 0, recorrente) e botão "Copiar recorrentes para o próximo mês" com `x-dialog`
  - **Acceptance criteria:**
    - Valor ≤ 0 rejeitado; categoria obrigatória (`expense_categories` ativas).
    - Toast informa quantas despesas foram copiadas (0 quando já copiadas).
  - **Feature tests:** `tests/Feature/Pricing/ExpensesPageTest.php` → cria despesa e total atualiza; valor 0 falha; copiar recorrentes cria no mês seguinte; operacional recebe 403.
  - **Design ref:** nenhum — padrão TallStackUI.
  - **Traces:** US-6.1, US-6.2, tables fixed_expenses, expense_categories

- [ ] **Task:** Tela `Pricing\Parameters\Index` (`pricing.parameters.index`, permissão `manage-pricing-parameters`): por competência, DF% calculado com a base do cálculo, toggle "definir DF% manualmente", imposto %, outras DV %, margem desejada %; lista das competências cadastradas
  - **Acceptance criteria:**
    - Indicação visual quando o DF% efetivo é manual.
    - Sem histórico, aviso "Sem faturamento anterior — informe o DF% manualmente".
  - **Feature tests:** `tests/Feature/Pricing/ParametersPageTest.php` → salva parâmetros; manual obrigatório sem histórico; operacional recebe 403.
  - **Design ref:** nenhum — padrão TallStackUI.
  - **Traces:** US-6.3, table pricing_parameters

---

## Phase 14: Precificação — simulador e desvio de margem

**Goal:** markup, preço sugerido por conta e desvio de margem dos anúncios. · **Depends on:** Phase 6, Phase 7, Phase 13 · **Covers:** US-7.1, US-7.2, Workflow 7

**Padrões:** ver Phase 1.

### Phase 14.1: Serviços

- [ ] **Task:** `App\Services\Pricing\MarkupCalculator`: `divisor = 1 − (DF% + DV% + ML%)`, `multiplier = 1 ÷ divisor`, `basePrice = cost × multiplier`; divisor ≤ 0 lança `InfeasiblePricingException`
  - **Acceptance criteria:**
    - `DV%` = `tax_rate + other_variable_expense_rate` da competência; `ML%` = `target_margin_rate`.
  - **Feature tests:** `tests/Unit/Services/MarkupCalculatorTest.php` → DF 0,10 + DV 0,15 + ML 0,15 → divisor 0,60, multiplicador 1,6667 e preço-base de custo 30,00 = 50,00; soma ≥ 1 lança exceção.
  - **Traces:** US-7.1, Key Concept "Markup"

- [ ] **Task:** `App\Services\Pricing\SuggestedPriceCalculator::forAccount(cost, packaging, PricingParameter, MarketplaceFee)`: `(cost + packaging + fixed_fee + average_shipping) ÷ (1 − DF% − DV% − commission% − ML%)`; divisor ≤ 0 → resultado "inviável"
  - **Acceptance criteria:**
    - Retorna um value object com `price` ou `infeasible=true`; sem taxa → `missingFee=true`; sem parâmetros → `missingParameters=true`.
  - **Feature tests:** `tests/Unit/Services/SuggestedPriceCalculatorTest.php` → custo 30, embalagem 2, tarifa 6, frete 12, DF 0,10, DV 0,15, comissão 0,16, ML 0,15 → 50 ÷ 0,44 = 113,64; comissão 0,70 → inviável; taxa ausente sinalizada.
  - **Traces:** US-7.1, Key Concept "Preço sugerido por marketplace"

- [ ] **Task:** `App\Services\Pricing\MarginDeviationCalculator::forListing(Listing, competence)`: `realMargin = 1 − (cost ÷ current_price) − DF% − DV% − commission%`, `deviation = realMargin − ML%`, mais o preço sugerido da conta
  - **Acceptance criteria:**
    - Custo = custo vigente do produto (kits via resolver) + embalagem; anúncio sem `current_price`, sem taxa ou sem parâmetros retorna estado de aviso.
  - **Feature tests:** `tests/Unit/Services/MarginDeviationCalculatorTest.php` → preço 100, custo 40, DF 0,10, DV 0,15, comissão 0,16, ML 0,15 → margem real 0,1900 e desvio 0,0400; preço 80 → desvio negativo; sem preço → aviso.
  - **Traces:** US-7.2, Key Concept "Margem real / desvio"

### Phase 14.2: Telas

- [ ] **Task:** Tela `Pricing\Simulator` (`pricing.simulator`, permissão `use-pricing`): escolher produto (custo/embalagem vigentes) ou digitar custo livre; competência (padrão atual); mostra divisor, multiplicador, preço-base e tabela por conta ativa com preço sugerido ou aviso ("combinação inviável", "conta sem taxa cadastrada", "competência sem parâmetros" com link)
  - **Acceptance criteria:**
    - Recalcula ao vivo ao trocar produto/custo/competência.
  - **Feature tests:** `tests/Feature/Pricing/SimulatorPageTest.php` → produto com parâmetros e taxas mostra o preço esperado por conta; conta sem taxa mostra aviso; competência sem parâmetros mostra aviso; operacional recebe 403.
  - **Design ref:** nenhum — padrão TallStackUI.
  - **Traces:** US-7.1

- [ ] **Task:** Tela `Pricing\MarginDeviation` (`pricing.deviation`, permissão `use-pricing`): por anúncio com preço atual — produto, conta, preço atual, preço sugerido, margem real, margem desejada, desvio; desvio negativo em destaque; filtro "somente abaixo da meta", filtro por conta, busca por produto, ordenação por desvio
  - **Acceptance criteria:**
    - Anúncio sem taxa/parâmetros mostra aviso na linha, sem quebrar a lista.
  - **Feature tests:** `tests/Feature/Pricing/MarginDeviationPageTest.php` → filtro "abaixo da meta" retorna só desvios negativos; ordenação por desvio; aviso para conta sem taxa.
  - **Design ref:** nenhum — padrão TallStackUI.
  - **Traces:** US-7.2, table listings

---

## Phase 15: Rentabilidade por SKU e Dashboard

**Goal:** relatório de rentabilidade agregado e o dashboard do mês. · **Depends on:** Phase 12, Phase 14 · **Covers:** US-5.2, US-5.3, Workflow 5

**Padrões:** ver Phase 1. Agregações em SQL (GROUP BY) no service, não em coleções PHP.

### Phase 15.1: Relatório

- [ ] **Task:** Service `App\Services\Profitability\ProfitabilityReport`: por período e conta/marketplace, agrega por SKU (e por SKU × marketplace) unidades, faturamento bruto (só pedidos que geram receita), valor líquido, MC total, MC/unidade e MC% ponderados; totais por conta; total de itens não vinculados e "aguardando parâmetros"
  - **Acceptance criteria:**
    - Usa somente `order_items`/`orders`; taxas e despesas fixas não entram.
    - Itens não vinculados excluídos das linhas de SKU, mas somados no indicador de pendências.
    - Totais de faturamento bruto e valor líquido por conta = soma dos pedidos importados do período.
  - **Feature tests:** `tests/Feature/Services/ProfitabilityReportTest.php` → 2 SKUs em 2 marketplaces agregam corretamente; MC% ponderada; cancelado contribui −return_cost à MC e 0 ao faturamento; não vinculados fora das linhas e contados à parte; totais por conta batem com Σ pedidos; filtro de período respeitado.
  - **Traces:** US-5.2, US-5.3, Workflow 5 (critério de aceite), tables orders, order_items

- [ ] **Task:** Tela `Profitability\BySku` (`profitability.by-sku`, permissão `view-margins`): filtros período e marketplace/conta; tabela por SKU com MC unitária, MC %, MC total, unidades e quebra expansível por marketplace; ordenável; aviso com valor pendente de vinculação (link para SKUs não vinculados)
  - **Acceptance criteria:**
    - Estado vazio quando não há vendas no período.
  - **Feature tests:** `tests/Feature/Profitability/BySkuPageTest.php` → página lista SKUs do período; ordenação por MC total; operacional recebe 403.
  - **Design ref:** nenhum — padrão TallStackUI.
  - **Traces:** US-5.2

### Phase 15.2: Dashboard

- [ ] **Task:** Service `App\Services\Profitability\DashboardMetrics::forMonth(month)`: faturamento bruto, valor líquido, MC total; MC% por marketplace; top 10 SKUs por MC total; 10 piores MC%; nº de produtos com algum anúncio de desvio negativo (via `MarginDeviationCalculator`); nº de grupos de SKUs não vinculados
  - **Acceptance criteria:**
    - Mês sem pedidos retorna zeros e listas vazias, sem exceção.
  - **Feature tests:** `tests/Feature/Services/DashboardMetricsTest.php` → valores do mês corretos; top 10 ordenado por MC total; piores 10 por MC%; contagem abaixo da meta; mês vazio retorna zeros.
  - **Traces:** US-5.3

- [ ] **Task:** Tela `Dashboard` (`dashboard`, permissão `view-dashboard`): seletor de mês; cards `x-stats` (faturamento bruto, valor líquido, MC total); gráfico de MC% por marketplace (componente de gráfico do TallStackUI se existir na versão instalada; senão ApexCharts via Alpine, aprovado na project-description); listas top 10/piores 10; card "SKUs abaixo da margem desejada" com link ao Desvio de margem; card "SKUs não vinculados" com link
  - **Acceptance criteria:**
    - Mês sem vendas mostra R$ 0,00 e estados vazios.
    - Layout responsivo: cards em 1 coluna em telas < 640px.
  - **Feature tests:** `tests/Feature/Dashboard/DashboardPageTest.php` → financeiro vê os cards com valores do mês; mês vazio renderiza sem erro; operacional recebe 403.
  - **Design ref:** nenhum — padrão TallStackUI (`x-stats`).
  - **Traces:** US-5.3

---

## Phase 16: Parser — Mercado Livre

**Goal:** importer real do relatório de vendas do Mercado Livre. · **Depends on:** Phase 9 · **Covers:** US-3.1, US-3.3, Workflow 3 (passo 2)

**Padrões:** ver Phase 1. **Bloqueio:** requer xlsx reais (anonimizados) em `tests/fixtures/imports/mercado_livre/`. Se a pasta não existir ou estiver vazia, **pare e reporte o bloqueio** sem inventar layout.

### Phase 16.1: Importer

- [ ] **Task:** `App\Imports\MercadoLivre\MercadoLivreOrderImporter` implementando `MarketplaceImporter`: mapeamento de colunas do relatório real → `ImportedOrder`/`ImportedOrderItem` (código do pedido, data, status mapeado para slugs de `order_statuses`, valor bruto, tarifas, frete do vendedor, descontos, líquido previsto, custo reverso, código do anúncio, SKU, variação, quantidade, preço unitário), agrupando pedidos com vários itens; registrado no `ImporterRegistry`
  - **Acceptance criteria:**
    - Validação de cabeçalho com a lista de colunas obrigatórias; layout diferente → `falhou` com as colunas faltantes na mensagem.
    - Status desconhecido vira erro de linha (não aborta).
    - Formatos brasileiros (`1.234,56`, `dd/mm/aaaa`) convertidos corretamente.
    - Documento de mapeamento de colunas como PHPDoc na classe.
  - **Feature tests:** `tests/Feature/Imports/MercadoLivreImporterTest.php` → fixture real importa N pedidos e os totais de bruto/líquido batem com os totais da planilha; pedido com 2 itens vira 1 pedido; cabeçalho alterado falha; status desconhecido gera `import_errors`.
  - **Traces:** US-3.1, US-3.3, table marketplaces (mercado_livre)

---

## Phase 17: Parser — Shopee

**Goal:** importer real do relatório de pedidos da Shopee. · **Depends on:** Phase 9 · **Covers:** US-3.1, US-3.3, Workflow 3 (passo 2)

**Padrões:** ver Phase 1. **Bloqueio:** requer xlsx reais em `tests/fixtures/imports/shopee/`; sem eles, pare e reporte.

### Phase 17.1: Importer

- [ ] **Task:** `App\Imports\Shopee\ShopeeOrderImporter` implementando `MarketplaceImporter` com o mesmo contrato e critérios da Phase 16 (mapeamento documentado, cabeçalho validado, status mapeado, formatos pt_BR, agrupamento de itens); registrado no `ImporterRegistry`
  - **Acceptance criteria:**
    - Mesmos critérios da Phase 16 aplicados ao layout da Shopee.
  - **Feature tests:** `tests/Feature/Imports/ShopeeImporterTest.php` → fixture real com totais batendo; agrupamento de itens; cabeçalho inválido falha; status desconhecido vira erro de linha.
  - **Traces:** US-3.1, US-3.3, table marketplaces (shopee)

---

## Phase 18: Parser — TikTok Shop

**Goal:** importer real do relatório de pedidos do TikTok Shop. · **Depends on:** Phase 9 · **Covers:** US-3.1, US-3.3, Workflow 3 (passo 2)

**Padrões:** ver Phase 1. **Bloqueio:** requer xlsx reais em `tests/fixtures/imports/tiktok_shop/`; sem eles, pare e reporte.

### Phase 18.1: Importer

- [ ] **Task:** `App\Imports\TikTokShop\TikTokShopOrderImporter` implementando `MarketplaceImporter` com o mesmo contrato e critérios da Phase 16; registrado no `ImporterRegistry`
  - **Acceptance criteria:**
    - Mesmos critérios da Phase 16 aplicados ao layout do TikTok Shop.
  - **Feature tests:** `tests/Feature/Imports/TikTokShopImporterTest.php` → fixture real com totais batendo; agrupamento de itens; cabeçalho inválido falha; status desconhecido vira erro de linha.
  - **Traces:** US-3.1, US-3.3, table marketplaces (tiktok_shop)

---

## Phase 19: Aceite do MVP (corte do primeiro release)

**Goal:** provar os critérios de "pronto" da Etapa 1 de ponta a ponta e deixar o código limpo. · **Depends on:** Phases 1–18 · **Covers:** Workflow 5 e 7 (critérios de aceite), todas as histórias High

**Padrões:** ver Phase 1.

### Phase 19.1: Aceite

- [ ] **Task:** Teste de ponta a ponta "mês da cliente": cria contas das três plataformas, produtos, anúncios, taxas, despesas e parâmetros; importa as fixtures reais das Phases 16–18 pelo job; vincula pendências; verifica relatório, dashboard, simulador e desvio
  - **Acceptance criteria:**
    - Totais de faturamento bruto e valor líquido por conta no `ProfitabilityReport` = totais das planilhas.
    - Todo item vinculado tem MC; nenhum item vinculado sem snapshot de custo.
    - Simulador retorna preço sugerido para cada produto em cada conta; desvio identifica os anúncios abaixo da meta.
  - **Feature tests:** `tests/Feature/Acceptance/Etapa1AcceptanceTest.php` → asserts acima.
  - **Traces:** US-3.1, US-3.2, US-3.3, US-4.1, US-5.2, US-5.3, US-7.1, US-7.2, Workflow 5, Workflow 7

- [ ] **Task:** Qualidade final: Larastan (`./vendor/bin/sail bin phpstan analyse`) sem erros no nível configurado em `phpstan.neon`, Pint limpo, suíte completa verde, `npm run build` sem erros
  - **Acceptance criteria:**
    - Todos os comandos acima terminam com código 0.
    - Nenhum `float` em services de cálculo (`grep -rn "(float)" app/Services` vazio).
  - **Feature tests:** suíte completa (`./vendor/bin/sail test --compact`).
  - **Traces:** Tech Stack (Pint, Larastan, Pest)

- [ ] **Task:** Atualizar o status no apêndice de `.spec/init/user-stories.md` para `Done` nas histórias concluídas
  - **Acceptance criteria:**
    - Todas as histórias High marcadas `Done`; Medium entregues também marcadas.
  - **Traces:** US-1.1, US-1.2, US-1.3, US-2.1, US-2.2, US-2.3, US-2.4, US-2.5, US-3.1, US-3.2, US-3.3, US-3.4, US-4.1, US-5.1, US-5.2, US-5.3, US-6.1, US-6.2, US-6.3, US-7.1, US-7.2

---

## Phase 20: Análise avançada — Curva ABC, matriz e evolução

**Goal:** as três análises Medium sobre o `ProfitabilityReport`. · **Depends on:** Phase 15 · **Covers:** US-5.4, US-5.5, US-5.6, Workflow 5 (passos 3–5)

**Padrões:** ver Phase 1. Gráficos com o mesmo componente escolhido na Phase 15.

### Phase 20.1: Serviços

- [ ] **Task:** `App\Services\Profitability\AbcCurve::classify(period, scope)`: ordena SKUs por MC total desc., calcula % do total e % acumulado; A até 80%, B até 95%, C o restante; MC total negativa sempre C e sinalizada
  - **Acceptance criteria:**
    - Faixas em `config('profitability.abc', ['a' => 0.80, 'b' => 0.95])`.
    - Classificação por MC total, nunca por faturamento.
  - **Feature tests:** `tests/Unit/Services/AbcCurveTest.php` → SKUs com MC 800/150/50 → A/B/C; SKU com maior faturamento mas MC menor não fica A; MC negativa → C com flag.
  - **Traces:** US-5.4, Key Concept "Curva ABC"

- [ ] **Task:** `App\Services\Profitability\VolumeMarginMatrix::build(period, scope)`: eixos unidades × MC% ponderada; corte de volume = mediana de unidades; corte de margem = `target_margin_rate` da competência final do período (**provisório — Open Question**); quadrantes proteger / revisar preço / investir / avaliar
  - **Acceptance criteria:**
    - Retorna os cortes usados para exibição; sem parâmetros usa a mediana de MC% e sinaliza.
  - **Feature tests:** `tests/Unit/Services/VolumeMarginMatrixTest.php` → 4 SKUs caem um em cada quadrante; SKU exatamente no corte vai para o quadrante "alto"; sem parâmetros usa mediana.
  - **Traces:** US-5.5, Key Concept "Matriz volume × margem"

- [ ] **Task:** `App\Services\Profitability\MarginEvolution::forProduct(Product, months = 12)`: MC% ponderada por mês, por marketplace e consolidada, mais a margem desejada de cada competência; meses sem venda = `null`
  - **Acceptance criteria:**
    - Nunca preenche mês sem venda com 0.
  - **Feature tests:** `tests/Feature/Services/MarginEvolutionTest.php` → 12 pontos; mês sem venda é null; série por marketplace separada; margem desejada por competência.
  - **Traces:** US-5.6

### Phase 20.2: Telas

- [ ] **Task:** Tela `Profitability\AbcCurve` (`profitability.abc`, permissão `view-analytics`): filtros período/marketplace; tabela com classe, MC total, % e % acumulado; MC negativa destacada; resumo de quantos SKUs em A/B/C
  - **Acceptance criteria:**
    - Estado vazio sem vendas; operacional recebe 403.
  - **Feature tests:** `tests/Feature/Profitability/AbcCurvePageTest.php` → página mostra classes esperadas; operacional 403.
  - **Design ref:** nenhum — padrão TallStackUI.
  - **Traces:** US-5.4

- [ ] **Task:** Tela `Profitability\Matrix` (`profitability.matrix`, permissão `view-analytics`): gráfico de dispersão volume × MC% com linhas de corte visíveis e lista de SKUs por quadrante abaixo
  - **Acceptance criteria:**
    - Linhas de corte rotuladas com o valor usado; responsivo.
  - **Feature tests:** `tests/Feature/Profitability/MatrixPageTest.php` → lista por quadrante renderiza; operacional 403.
  - **Design ref:** nenhum — padrão TallStackUI.
  - **Traces:** US-5.5

- [ ] **Task:** Tela `Profitability\Evolution` (`profitability.evolution`, permissão `view-analytics`): seletor de SKU; gráfico de linha com MC% mensal (até 12 meses), uma série por marketplace + consolidada, linha de referência da margem desejada, lacunas em meses sem venda
  - **Acceptance criteria:**
    - Lacunas visíveis (não zero); sem SKU selecionado mostra estado vazio.
  - **Feature tests:** `tests/Feature/Profitability/EvolutionPageTest.php` → página renderiza série do SKU; operacional 403.
  - **Design ref:** nenhum — padrão TallStackUI.
  - **Traces:** US-5.6

---

## Open Questions

- **Layouts reais dos xlsx** (ML, Shopee, TikTok Shop): bloqueiam as Phases 16–18. Coloque arquivos reais anonimizados em `tests/fixtures/imports/<marketplace>/` antes de rodar essas phases; o `ralph` deve parar nelas até lá.
- **Competência sem parâmetros na importação** (Phase 8): regra provisória = MC `null` até os parâmetros existirem, recalculada ao salvá-los. Confirmar com a cliente.
- **Janela do DF%** (Phase 13): padrão provisório até 6 meses anteriores com faturamento (`config('pricing.fixed_expense_rate_window_months')`). Confirmar 3 ou 6.
- **Cortes da matriz** (Phase 20): provisório mediana de unidades × margem desejada. Confirmar.
- **Categorias de despesa** reais (seed da Phase 2) e **regime tributário/alíquota** (valor do imposto %).
- **Carga inicial de produtos** por planilha não está no escopo; se necessária, vira nova phase.
- **Design**: não há `.spec/init/design/`; telas seguem o padrão TallStackUI. Se a pasta for criada, re-rodar `init:project-phases` para apontar os Design refs.

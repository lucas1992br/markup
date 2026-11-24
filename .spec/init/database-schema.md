# Markup App — Database Schema

<!-- inputs: project-description.md@sha256:6b614a78fd53 user-stories.md@sha256:8b0de7f83bf1 -->

## Overview

O modelo gira em torno de **orders** (pedidos importados) e **order_items**, cada pedido pertencente a uma **marketplace_account** (loja) de um **marketplace**. Itens apontam para um **product** interno via **listings** (anúncios); enquanto o vínculo não existe, o item guarda os identificadores externos da plataforma e fica "não vinculado". Cada item carrega o **snapshot** de custo, embalagem e imposto e a **margem de contribuição** calculada. **imports** e **import_errors** registram cada upload de xlsx. A precificação usa **fixed_expenses**, **pricing_parameters** (por competência) e **marketplace_fees** (por conta, com vigência). Produtos têm histórico de custo (**product_costs**) e composição de kits (**product_components**).

Convenções: **Laravel 13 / Eloquent** sobre **PostgreSQL 18** — tabelas no plural em inglês snake_case, `id bigint` autoincremento, FKs `<singular>_id`, `created_at`/`updated_at` em todas as tabelas de domínio. **Todo campo categórico é uma lookup table** com FK (sem colunas enum/string-enum). **Sem soft deletes**: registros com histórico são desativados via `is_active`. Valores monetários em `decimal(14,2)`; percentuais em `decimal(7,4)` (0.1500 = 15%). Competências mensais são `date` com o primeiro dia do mês.

## Schema (DBML)

```dbml
// ---------- Lookup tables ----------

Table marketplaces {
  id bigint [pk, increment]
  name varchar [not null]
  slug varchar [unique, not null]
  is_active boolean [not null, default: true]
  created_at timestamp
  updated_at timestamp
}

Table order_statuses {
  id bigint [pk, increment]
  name varchar [not null]
  slug varchar [unique, not null]
  generates_revenue boolean [not null, default: true, note: 'false para cancelado/devolvido: receita 0, MC = -return_cost']
  created_at timestamp
  updated_at timestamp
}

Table reconciliation_statuses {
  id bigint [pk, increment]
  name varchar [not null]
  slug varchar [unique, not null]
  created_at timestamp
  updated_at timestamp
}

Table import_types {
  id bigint [pk, increment]
  name varchar [not null]
  slug varchar [unique, not null]
  is_active boolean [not null, default: true]
  created_at timestamp
  updated_at timestamp
}

Table import_statuses {
  id bigint [pk, increment]
  name varchar [not null]
  slug varchar [unique, not null]
  is_final boolean [not null, default: false]
  created_at timestamp
  updated_at timestamp
}

Table expense_categories {
  id bigint [pk, increment]
  name varchar [unique, not null]
  slug varchar [unique, not null]
  is_active boolean [not null, default: true]
  created_at timestamp
  updated_at timestamp
}

// ---------- Auth & access (users = Laravel default + is_active; roles/permissions = spatie/laravel-permission) ----------

Table users {
  id bigint [pk, increment]
  name varchar [not null]
  email varchar [unique, not null]
  email_verified_at timestamp [null]
  password varchar [not null]
  is_active boolean [not null, default: true]
  remember_token varchar [null]
  created_at timestamp
  updated_at timestamp
}

Table roles {
  id bigint [pk, increment]
  name varchar [not null, note: 'admin, financeiro, operacional']
  guard_name varchar [not null]
  created_at timestamp
  updated_at timestamp

  indexes {
    (name, guard_name) [unique]
  }
}

Table permissions {
  id bigint [pk, increment]
  name varchar [not null]
  guard_name varchar [not null]
  created_at timestamp
  updated_at timestamp

  indexes {
    (name, guard_name) [unique]
  }
}

Table model_has_roles {
  role_id bigint [ref: > roles.id, not null]
  model_type varchar [not null]
  model_id bigint [not null, note: 'users.id (polimórfico do spatie)']

  indexes {
    (role_id, model_id, model_type) [pk]
  }
}

Table model_has_permissions {
  permission_id bigint [ref: > permissions.id, not null]
  model_type varchar [not null]
  model_id bigint [not null]

  indexes {
    (permission_id, model_id, model_type) [pk]
  }
}

Table role_has_permissions {
  permission_id bigint [ref: > permissions.id, not null]
  role_id bigint [ref: > roles.id, not null]

  indexes {
    (permission_id, role_id) [pk]
  }
}

// ---------- Master data ----------

Table marketplace_accounts {
  id bigint [pk, increment]
  marketplace_id bigint [ref: > marketplaces.id, not null]
  store_name varchar [not null]
  is_active boolean [not null, default: true]
  created_at timestamp
  updated_at timestamp

  indexes {
    (marketplace_id, store_name) [unique]
  }
}

Table products {
  id bigint [pk, increment]
  sku varchar [unique, not null]
  name varchar [not null]
  replacement_cost decimal(14,2) [not null, default: 0, note: 'custo vigente atual; espelha o último product_costs']
  packaging_cost decimal(14,2) [not null, default: 0]
  is_kit boolean [not null, default: false]
  is_active boolean [not null, default: true]
  created_at timestamp
  updated_at timestamp
}

Table product_costs {
  id bigint [pk, increment]
  product_id bigint [ref: > products.id, not null]
  cost decimal(14,2) [not null]
  effective_from date [not null]
  created_at timestamp
  updated_at timestamp

  indexes {
    (product_id, effective_from) [unique]
  }
}

Table product_components {
  id bigint [pk, increment]
  kit_product_id bigint [ref: > products.id, not null]
  component_product_id bigint [ref: > products.id, not null]
  quantity integer [not null, note: '>= 1']
  created_at timestamp
  updated_at timestamp

  indexes {
    (kit_product_id, component_product_id) [unique]
  }
}

Table listings {
  id bigint [pk, increment]
  product_id bigint [ref: > products.id, not null]
  marketplace_account_id bigint [ref: > marketplace_accounts.id, not null]
  listing_code varchar [not null, note: 'código do anúncio na plataforma']
  marketplace_sku varchar [null]
  variation varchar [not null, default: '', note: 'vazio quando não há variação (permite unique)']
  current_price decimal(14,2) [null]
  created_at timestamp
  updated_at timestamp

  indexes {
    (marketplace_account_id, listing_code, variation) [unique]
    product_id
  }
}

Table marketplace_fees {
  id bigint [pk, increment]
  marketplace_account_id bigint [ref: > marketplace_accounts.id, not null]
  commission_rate decimal(7,4) [not null]
  fixed_fee decimal(14,2) [not null, default: 0]
  average_shipping decimal(14,2) [not null, default: 0]
  effective_from date [not null]
  created_at timestamp
  updated_at timestamp

  indexes {
    (marketplace_account_id, effective_from) [unique]
  }
}

// ---------- Import ----------

Table imports {
  id bigint [pk, increment]
  user_id bigint [ref: > users.id, not null]
  marketplace_account_id bigint [ref: > marketplace_accounts.id, not null]
  import_type_id bigint [ref: > import_types.id, not null]
  import_status_id bigint [ref: > import_statuses.id, not null]
  file_path varchar [not null]
  original_filename varchar [not null]
  total_rows integer [not null, default: 0]
  ok_rows integer [not null, default: 0]
  error_rows integer [not null, default: 0]
  failure_message text [null]
  started_at timestamp [null]
  finished_at timestamp [null]
  created_at timestamp
  updated_at timestamp

  indexes {
    (marketplace_account_id, created_at)
  }
}

Table import_errors {
  id bigint [pk, increment]
  import_id bigint [ref: > imports.id, not null]
  row_number integer [not null]
  message text [not null]
  row_data jsonb [null]
  created_at timestamp
  updated_at timestamp

  indexes {
    import_id
  }
}

// ---------- Sales ----------

Table orders {
  id bigint [pk, increment]
  marketplace_account_id bigint [ref: > marketplace_accounts.id, not null]
  order_code varchar [not null]
  sold_at date [not null]
  order_status_id bigint [ref: > order_statuses.id, not null]
  gross_amount decimal(14,2) [not null]
  fees decimal(14,2) [not null, default: 0, note: 'comissão + tarifa fixa']
  seller_shipping decimal(14,2) [not null, default: 0]
  other_discounts decimal(14,2) [not null, default: 0]
  expected_net_amount decimal(14,2) [not null]
  return_cost decimal(14,2) [not null, default: 0]
  received_net_amount decimal(14,2) [null, note: 'Etapa 2']
  expected_payout_date date [null]
  payout_date date [null, note: 'Etapa 2']
  reconciliation_status_id bigint [ref: > reconciliation_statuses.id, null, note: 'Etapa 2']
  import_id bigint [ref: > imports.id, not null, note: 'última importação que gravou/atualizou']
  created_at timestamp
  updated_at timestamp

  indexes {
    (marketplace_account_id, order_code) [unique]
    (marketplace_account_id, sold_at)
    sold_at
  }
}

Table order_items {
  id bigint [pk, increment]
  order_id bigint [ref: > orders.id, not null]
  product_id bigint [ref: > products.id, null, note: 'null = SKU não vinculado']
  listing_id bigint [ref: > listings.id, null]
  external_listing_code varchar [not null]
  external_sku varchar [null]
  external_variation varchar [not null, default: '']
  quantity integer [not null]
  unit_price decimal(14,2) [not null]
  gross_amount decimal(14,2) [not null]
  allocated_fees decimal(14,2) [not null, default: 0]
  allocated_shipping decimal(14,2) [not null, default: 0]
  allocated_discounts decimal(14,2) [not null, default: 0]
  net_amount decimal(14,2) [not null]
  allocated_return_cost decimal(14,2) [not null, default: 0]
  unit_cost decimal(14,2) [null, note: 'snapshot na data da venda']
  packaging_cost decimal(14,2) [null, note: 'snapshot']
  tax_amount decimal(14,2) [null]
  contribution_margin decimal(14,2) [null, note: 'null enquanto não vinculado']
  created_at timestamp
  updated_at timestamp

  indexes {
    order_id
    product_id
    (external_listing_code, external_variation)
  }
}

// ---------- Pricing ----------

Table fixed_expenses {
  id bigint [pk, increment]
  competence_month date [not null, note: 'primeiro dia do mês']
  expense_category_id bigint [ref: > expense_categories.id, not null]
  description varchar [not null]
  amount decimal(14,2) [not null]
  is_recurring boolean [not null, default: false]
  copied_from_id bigint [ref: > fixed_expenses.id, null, note: 'origem da cópia de recorrentes (US-6.2)']
  created_at timestamp
  updated_at timestamp

  indexes {
    competence_month
    (competence_month, copied_from_id) [unique]
  }
}

Table pricing_parameters {
  id bigint [pk, increment]
  competence_month date [unique, not null]
  fixed_expense_rate decimal(7,4) [not null, note: 'DF% efetivo (calculado ou manual)']
  calculated_fixed_expense_rate decimal(7,4) [null, note: 'null sem histórico de faturamento']
  is_fixed_expense_rate_manual boolean [not null, default: false]
  tax_rate decimal(7,4) [not null]
  other_variable_expense_rate decimal(7,4) [not null, default: 0]
  target_margin_rate decimal(7,4) [not null]
  created_at timestamp
  updated_at timestamp
}
```

## Relationships

- Um **marketplace** tem muitas **marketplace_accounts**.
- Uma **marketplace_account** tem muitos **listings**, **marketplace_fees**, **imports** e **orders**.
- Um **product** tem muitos **product_costs** (histórico), muitos **listings** e muitos **order_items**.
- **products** se relacionam consigo mesmos via **product_components** (kit → componentes, com quantidade).
- Um **listing** pertence a um **product** e a uma **marketplace_account**; tem muitos **order_items**.
- Um **order** pertence a uma **marketplace_account**, a um **order_status**, a um **reconciliation_status** (opcional, Etapa 2) e à **import** que o gravou por último; tem muitos **order_items**.
- Um **order_item** pertence a um **order** e, quando vinculado, a um **product** e a um **listing**.
- Uma **import** pertence a um **user**, a uma **marketplace_account**, a um **import_type** e a um **import_status**; tem muitos **import_errors**.
- Uma **fixed_expense** pertence a uma **expense_category** e opcionalmente à **fixed_expense** de onde foi copiada.
- **users** e **roles** são muitos-para-muitos via **model_has_roles** (spatie); **roles** e **permissions** via **role_has_permissions**.

## Lookup Table Seeds

- **marketplaces:** Mercado Livre (`mercado_livre`), Shopee (`shopee`), TikTok Shop (`tiktok_shop`).
- **order_statuses:** Pago (`pago`), Enviado (`enviado`), Entregue (`entregue`), Cancelado (`cancelado`, generates_revenue = false), Devolvido (`devolvido`, generates_revenue = false).
- **reconciliation_statuses:** Pendente (`pendente`), Conciliado (`conciliado`), Divergente (`divergente`), Não creditado (`nao_creditado`) — seeded agora, usados na Etapa 2.
- **import_types:** Pedidos (`pedidos`); Repasses (`repasses`, is_active = false até a Etapa 2).
- **import_statuses:** Pendente (`pendente`), Processando (`processando`), Concluída (`concluida`, final), Concluída com erros (`concluida_com_erros`, final), Falhou (`falhou`, final).
- **expense_categories:** valores iniciais a definir com a cliente (ver Open Questions); sugestão: Aluguel, Salários, Pró-labore, Contabilidade, Software/Assinaturas, Outros.
- **roles:** `admin`, `financeiro`, `operacional` (com permissões por área conforme US-1.2).

## Notes & Conventions

- **Sem soft deletes.** `marketplace_accounts`, `products` e `users` usam `is_active`; exclusão física só quando não há pedidos/importações/vendas ligados (US-2.1, US-2.2). FKs de domínio com `restrict` on delete; `import_errors`, `product_costs`, `product_components` e `order_items` com `cascade` do pai.
- **Snapshot (US-3.3):** `order_items.unit_cost` e `packaging_cost` são copiados na importação/vinculação a partir de `product_costs` (vigente ≤ `orders.sold_at`) ou, para kits, da soma dos componentes; nunca recalculados quando o custo muda.
- **`products.replacement_cost`** é denormalizado do último `product_costs` para listagens e simulador; o service de custo mantém os dois em sincronia.
- **Idempotência (US-3.2):** unique `(marketplace_account_id, order_code)` em `orders`; os itens de um pedido são recriados no upsert.
- **Rateio:** `allocated_fees`, `allocated_shipping`, `allocated_discounts` e `allocated_return_cost` são as partes do pedido proporcionais a `gross_amount` do item; o último item absorve a diferença de arredondamento, de modo que Σ itens = valor do pedido. `net_amount = gross_amount − allocated_fees − allocated_shipping − allocated_discounts`.
- **SKU não vinculado (US-4.1):** `order_items.product_id IS NULL`; agrupamento por conta (via order) + `external_listing_code` + `external_variation`. Índice parcial recomendado: `order_items (external_listing_code, external_variation) WHERE product_id IS NULL`.
- **Imposto por competência:** `order_items.tax_amount = gross_amount × pricing_parameters.tax_rate` da competência de `sold_at`; alterar `tax_rate` recalcula imposto e MC daquela competência (US-6.3).
- **Arquivos:** `imports.file_path` guarda o caminho do xlsx no disco local (necessário para reprocessar, US-3.4).
- **Pacotes:** tabelas `roles`, `permissions`, `model_has_*`, `role_has_permissions` vêm da migration do `spatie/laravel-permission`; `activity_log` vem do `spatie/laravel-activitylog` (sem tela na v1) e não está no DBML. `sessions`, `cache`, `jobs`, `failed_jobs`, `password_reset_tokens` são as tabelas padrão do Laravel (já existentes).
- **Fora da Etapa 1:** `payouts` e `order_payout` (Etapa 2) e tabelas financeiras (Etapa 3) não estão no schema; os campos de repasse em `orders` ficam `null`.
- **Não persistidos (calculados em runtime):** markup (divisor/multiplicador/preço-base), preço sugerido, margem real/desvio, médias ponderadas, Curva ABC e quadrantes da matriz — derivados de `order_items`, `pricing_parameters` e `marketplace_fees` nos services.
- **Formatos numéricos** e o perfil de usuários são convenções globais, não tabelas próprias (perfis → `roles`).

## Open Questions

- Categorias de despesa fixa reais da cliente (seed de `expense_categories`).
- `orders.sold_at` como `date` basta, ou os relatórios trazem hora que importa para algo?
- Índice parcial e tipo exato de chave externa dependem do layout real dos xlsx (o `external_listing_code` pode não existir em todas as plataformas).

# Markup App — Project Description

## Overview

O **Markup App** é um sistema de gestão financeira **single-tenant** para uma lojista que vende na **Mercado Livre**, **Shopee** e **TikTok Shop**. Hoje ela conhece o faturamento total, mas **não sabe a rentabilidade real de cada produto em cada plataforma** nem que preço deveria praticar para cobrir as despesas e atingir a margem desejada.

O loop central é: **importar os relatórios xlsx de pedidos** de cada conta de marketplace → o sistema vincula cada item a um produto interno (SKU), grava o **custo como snapshot** e calcula a **margem de contribuição (MC)** por item, SKU e marketplace a partir do **valor líquido do relatório** → a cliente analisa rentabilidade (Curva ABC, matriz volume × margem, evolução) e, com as **despesas fixas do mês** cadastradas, obtém o **preço sugerido por markup** em cada marketplace e vê quais produtos estão abaixo da margem desejada.

O **MVP desta spec é a Etapa 1 — Lucro por produto e precificação**. Ficam **fora** desta spec: Etapa 2 (conciliação pedidos × repasses, tabelas `repasses`/`pedido_repasse`), Etapa 3 (lucro líquido, ponto de equilíbrio, DRE, contas a pagar), integração via API com os marketplaces, emissão de nota fiscal, controle de estoque, Ads e elasticidade de preço. Os campos de repasse/conciliação existem em `pedidos` desde a Etapa 1, mas ficam vazios.

A fonte de origem é `doc/projeto.md` (design v0.1); este documento recorta dele o escopo da Etapa 1 e registra as decisões de stack.

### Key Concepts

- **Marketplace:** plataforma de venda; fixo em três: `mercado_livre`, `shopee`, `tiktok_shop`.
- **Conta de marketplace:** uma loja da cliente numa plataforma; pode haver mais de uma loja por plataforma. Toda importação, pedido, anúncio e taxa pertence a uma conta.
- **Produto (SKU interno):** item com `sku` único, `custo_reposicao`, `custo_embalagem`, `is_kit`, `ativo`. Custo tem histórico (`produto_custos`, com `vigente_desde`).
- **Kit:** produto composto por outros produtos; custo do kit = Σ (custo do componente × quantidade).
- **Anúncio:** vínculo entre o produto interno e o código/SKU/variação usado pela plataforma numa conta. Necessário porque o SKU do relatório nem sempre bate com o SKU interno.
- **SKU não vinculado:** item importado cujo anúncio ainda não tem produto interno; fica pendente até ser vinculado, e só então entra no cálculo de MC.
- **Pedido:** venda de uma conta, chave única **conta + `codigo_pedido`**. Status: pago, enviado, entregue, cancelado, devolvido. Guarda valor bruto, tarifas, frete do vendedor, outros descontos, valor líquido previsto e custo reverso.
- **Item do pedido:** linha do pedido com quantidade, preço, rateio de tarifas, valor líquido, **snapshot** de custo unitário e embalagem, imposto e MC.
- **Snapshot de custo:** o custo vigente na data da venda é copiado para o item; alterar o custo depois não muda o histórico.
- **Importação:** upload de xlsx de **pedidos** por conta, processado em fila; registra totais (linhas total/ok/erro) e um log de erros por linha. É **idempotente**: reimportar o mesmo arquivo não duplica pedidos.
- **Margem de contribuição (MC):** `MC = valor_liquido − (custo_unitario + custo_embalagem) × qtd − imposto`; `MC% = MC ÷ valor_bruto`. Imposto (Simples) incide sobre o **valor bruto**. Pedido cancelado/devolvido: receita 0, `MC = −custo_reverso`. Na Etapa 1 usa o **valor líquido previsto** do relatório. **Não usa despesas fixas.**
- **Rateio de tarifas:** `rateio_item = tarifas_pedido × (valor_bruto_item ÷ valor_bruto_pedido)`.
- **Médias ponderadas:** `MC média/unidade = Σ MC ÷ Σ qtd`; `MC% média = Σ MC ÷ Σ valor_bruto`. Nunca média simples.
- **Despesa fixa:** lançamento mensal (competência, categoria, descrição, valor, `recorrente`). Recorrentes podem ser copiadas para o mês seguinte com um clique. **Não são rateadas por SKU.**
- **Parâmetros de precificação (por competência):** `DF%`, `imposto%`, `outras DV%`, `margem desejada% (ML%)`. `DF% = despesas fixas do mês ÷ média do faturamento bruto dos últimos 3 a 6 meses`, com ajuste manual permitido (ex.: sem histórico suficiente).
- **Taxas do marketplace:** comissão %, tarifa fixa e frete médio por conta, com `vigente_desde`. Usadas **apenas para simular preço**, nunca para a rentabilidade real.
- **Markup:** `divisor = 1 − (DF% + DV% + ML%)`; `multiplicador = 1 ÷ divisor`; `preço-base = custo × multiplicador`.
- **Preço sugerido por marketplace:** `(custo + embalagem + tarifa_fixa + frete) ÷ (1 − DF% − DV% − comissão% − ML%)`. Se o divisor for **≤ 0**, a combinação é inviável e o sistema bloqueia.
- **Margem real / desvio:** `margem real = 1 − (custo ÷ preço) − DF% − DV% − comissão%`; `desvio = margem real − ML%`.
- **Curva ABC:** classificação dos SKUs por **MC total** (não por faturamento).
- **Matriz volume × margem:** quadrantes proteger / revisar preço / investir / avaliar.
- **Perfis:** Admin (tudo), Financeiro (importações, despesas, parâmetros, relatórios), Operacional (produtos, anúncios, consulta de pedidos).
- **Formatos numéricos:** valores monetários `numeric(14,2)`; percentuais `numeric(7,4)` (0,1500 = 15%).

## Tech Stack

| Layer | Technology | Evidence |
|---|---|---|
| Linguagem | PHP 8.5 (Sail runtime 8.5; `composer.json` exige `^8.3`) | OBSERVED |
| Backend | Laravel 13.44.0 | OBSERVED |
| Frontend reativo | Livewire 4.4.10 + Blaze 1.0.21 + Alpine.js (embutido no Livewire) | OBSERVED |
| CSS | Tailwind CSS 4.3.5 via `@tailwindcss/vite` | OBSERVED |
| Build | Vite+ (`vite-plus` 1.4.0) + `laravel-vite-plugin` 3.2.1 | OBSERVED |
| Componentes de UI | TallStackUI 4 — **instalado neste app** (não recriar pelo starter kit) | INFERRED (decisão; ainda não instalado) |
| Autenticação | Laravel Fortify | INFERRED (decisão; ainda não instalado) |
| Permissões | `spatie/laravel-permission` (perfis Admin/Financeiro/Operacional) | INFERRED (decisão; ainda não instalado) |
| Auditoria | `spatie/laravel-activitylog` | INFERRED (decisão; ainda não instalado) |
| Banco de dados | PostgreSQL 18 (serviço `pgsql` no Sail); `.env.example` ainda aponta `sqlite` | OBSERVED (compose) / ajuste pendente no `.env.example` |
| Filas | Laravel Queue, driver **database** (sem Redis) | OBSERVED (`QUEUE_CONNECTION=database`) |
| Importação xlsx | `openspout/openspout` (leitura em streaming dentro de jobs) | INFERRED (decisão; ainda não instalado) |
| Gráficos | Componente de gráfico do TallStackUI (ApexCharts via Alpine se necessário) | INFERRED |
| Testes | Pest 5.3.7 + `pest-plugin-laravel` | OBSERVED |
| Qualidade | Pint 1.32.3, Larastan 3.15.0 | OBSERVED |
| Ambiente dev | Laravel Sail 1.71 (Docker Compose: `laravel.test` + `pgsql`) | OBSERVED |
| Tooling IA | Laravel Boost 2.10.4 (MCP) | OBSERVED |
| Hospedagem | — | UNKNOWN |

Princípios de arquitetura: cálculos em `app/Services` (Rentabilidade, Precificacao), nunca no componente Livewire; um parser por marketplace em `app/Imports/<Marketplace>` implementando `MarketplaceImporter` e convertendo para um DTO interno único; páginas como componentes Livewire de página inteira; cadastros com Livewire Form Objects em `x-modal`/`x-slide`; listagens com `x-table`; personalização visual centralizada no TallStackUI.

## Core Workflows

### 1. Base da aplicação, autenticação e perfis

1. Instalar TallStackUI 4, Fortify, `spatie/laravel-permission` e `spatie/laravel-activitylog` no app existente; configurar PostgreSQL e locale pt_BR.
2. Layout TallStackUI com sidebar (menu por área: Dashboard, Operação, Análise, Precificação, Cadastros) e header.
3. Login via Fortify; não há auto-cadastro — usuários são criados pelo Admin.
4. Perfis Admin / Financeiro / Operacional controlam acesso a rotas e menus; acesso negado retorna 403 e o item some do menu.
5. Admin gerencia usuários e seus perfis.

### 2. Cadastros mestres

1. **Marketplaces:** seed fixo dos três (`mercado_livre`, `shopee`, `tiktok_shop`).
2. **Contas de marketplace:** CRUD (marketplace, nome da loja, ativo).
3. **Produtos:** CRUD com `sku` único, custos de reposição e embalagem, `is_kit`, ativo. Alterar o custo grava nova linha em `produto_custos` com `vigente_desde`; kits listam componentes e quantidades, e o custo do kit é derivado dos componentes.
4. **Anúncios:** CRUD do vínculo produto ↔ conta (`codigo_anuncio`, `sku_marketplace`, `variacao`, `preco_atual`).
5. **Taxas do marketplace:** por conta, com vigência (comissão %, tarifa fixa, frete médio).
6. Exclusões pedem confirmação (`x-dialog`); feedback por toast; alterações auditadas via activitylog.

### 3. Importação de pedidos (xlsx)

1. Usuário (Admin/Financeiro) escolhe a conta, envia o xlsx de pedidos (`x-upload`); é criada uma `importacao` com status `pendente` e o processamento vai para a fila.
2. O job seleciona o parser do marketplace da conta, lê o arquivo em streaming (openspout) e converte cada pedido para o DTO interno.
3. Para cada pedido: upsert por **conta + `codigo_pedido`** (idempotente); itens são recriados/atualizados.
4. Cada item é resolvido para um produto via `anuncios` (código/SKU/variação da plataforma). Sem vínculo → item fica como **SKU não vinculado** (sem MC).
5. Para itens vinculados: snapshot do custo vigente na `data_venda` e da embalagem; rateio de tarifas (proporcional ao valor bruto); imposto sobre o valor bruto; cálculo de MC.
6. Linhas inválidas geram `importacao_erros` (linha, mensagem, dados jsonb) sem abortar o arquivo; ao fim, a importação registra `linhas_total/ok/erro`, `finalizado_em` e status final.
7. A tela de Importações mostra o progresso via `wire:poll` e o log de erros; reprocessar uma importação pede confirmação.

### 4. Vinculação de SKUs não vinculados

1. Tela lista itens importados sem produto, agrupados por conta + código/SKU/variação da plataforma.
2. Usuário vincula a um produto existente (ou cria o produto) → cria o `anuncio`.
3. Todos os itens pendentes daquele anúncio passam a ter `produto_id`, recebem snapshot do custo da data da venda e têm a MC calculada.

### 5. Pedidos e análise de rentabilidade

1. **Pedidos:** lista com filtros por marketplace/conta, status e período (`x-date` range); detalhe com itens e MC.
2. **Rentabilidade por SKU:** MC unitária, MC %, MC total e unidades por SKU e por marketplace, sempre com médias ponderadas.
3. **Curva ABC** por MC total.
4. **Matriz volume × margem** com os quadrantes proteger / revisar preço / investir / avaliar.
5. **Evolução de margem:** MC % mensal por SKU.
6. **Dashboard:** faturamento bruto, valor líquido e MC total do mês (`x-stats`); MC % por marketplace (gráfico); top 10 SKUs por MC total e 10 piores margens; quantos SKUs estão abaixo da margem desejada.
7. Critério de aceite: com os relatórios do mês importados, os totais de faturamento/valor líquido por conta batem com os do relatório da plataforma.

### 6. Despesas fixas e parâmetros de precificação

1. **Despesas fixas:** lançamento por competência (mês) e categoria; ação "copiar recorrentes para o mês seguinte".
2. **Parâmetros** por competência: `DF%` calculado = despesas fixas do mês ÷ média do faturamento bruto dos últimos 3 a 6 meses (dos pedidos importados), com possibilidade de override manual; `imposto%`, `outras DV%` e `margem desejada%` digitados.
3. O imposto % da competência é o usado no cálculo de MC dos itens daquele mês.

### 7. Simulador de preço e desvio de margem

1. **Simulador:** dado um produto (ou custo livre), mostra multiplicador de markup, preço-base e **preço sugerido em cada conta**, usando os parâmetros da competência e as taxas vigentes da conta.
2. Se o divisor for ≤ 0, mostra "combinação inviável" e não calcula preço.
3. **Desvio de margem:** para cada anúncio, compara `preco_atual` × preço sugerido e margem real × margem desejada; destaca anúncios abaixo da meta.
4. Critério de aceite: com as despesas do mês cadastradas, a cliente vê o preço sugerido de cada produto em cada marketplace e quais estão abaixo da margem desejada.

## Open Questions

- **Layout real dos xlsx de pedidos** de Mercado Livre, Shopee e TikTok Shop (colunas, abas, formato de datas/valores) — bloqueia os parsers do workflow 3; até lá, os parsers ficam atrás da interface `MarketplaceImporter` com fixtures de exemplo.
- **Regime tributário e alíquota efetiva** (Simples?) — confirmar com o contador; afeta `imposto%`.
- Quantas lojas a cliente tem em cada marketplace.
- A cliente vende **kits e/ou variações** (cor/tamanho)? O modelo suporta ambos, mas a prioridade depende disso.
- Existe planilha de custos de produtos para carga inicial? (Importação de produtos não está no escopo — confirmar se é necessária.)
- Janela do DF%: 3 ou 6 meses (ou configurável)?
- Hospedagem de produção (VPS própria ou da cliente).

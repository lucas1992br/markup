# Sistema de Gestão Financeira para Marketplaces

> Documento de início do projeto — design do sistema (v0.1)
> Stack: TALL (Tailwind CSS, Alpine.js, Laravel, Livewire) + TallStackUI + PostgreSQL

---

## 1. Visão geral

### 1.1 Problema
A cliente vende na **Mercado Livre**, **Shopee** e **TikTok Shop**. Ela tem o faturamento e a receita total, mas **não consegue controlar os valores dos pedidos que não foram creditados**. Também não sabe **qual a rentabilidade real de cada produto** em cada plataforma.

### 1.2 Objetivos (na ordem de entrega)
O projeto será entregue em **três etapas**, cada uma utilizável sozinha:

1. **Etapa 1 — Lucro por produto e precificação:** calcular a margem de contribuição (MC) por pedido, por SKU e por marketplace a partir dos relatórios de vendas, e formar o preço pelo markup com base nas despesas cadastradas.
2. **Etapa 2 — Conciliação:** comparar o valor previsto de cada pedido com o valor efetivamente repassado pela plataforma e apontar o que não foi creditado.
3. **Etapa 3 — Financeiro:** lucro líquido do mês, ponto de equilíbrio e gestão financeira (contas a pagar e fluxo de caixa, a definir).

### 1.3 Fora do escopo (v1)
- Integração via API com os marketplaces (fase futura; na v1 os dados entram por **importação de xlsx**)
- Emissão de nota fiscal
- Controle de estoque completo (apenas custo do produto)

---

## 2. Arquitetura

| Camada | Tecnologia |
|---|---|
| Backend | Laravel 13 |
| Frontend | **TALL Stack**: Livewire 4 + Alpine.js + Tailwind CSS 4 |
| Componentes de UI | **TallStackUI 4** (exige Livewire 4) |
| Autenticação | Laravel Fortify (via starter kit do TallStackUI) |
| Banco de dados | PostgreSQL |
| Filas | Laravel Queue (database ou Redis) para as importações |
| Importação xlsx | `openspout/openspout` ou `maatwebsite/excel` |
| Permissões | `spatie/laravel-permission` |
| Auditoria | `spatie/laravel-activitylog` |
| Gráficos | Componente de gráfico do TallStackUI (ou ApexCharts via Alpine, se precisar de mais recursos) |
| Testes | Pest |

### 2.1 Princípios
- **Single-tenant** (uma cliente). Os nomes das tabelas não impedem que o sistema vire multi-tenant no futuro.
- **Valores monetários** em `numeric(14,2)`; **percentuais** em `numeric(7,4)` (ex.: 0,1500 = 15%).
- **Snapshot do custo:** o custo do produto é copiado para o item do pedido no momento da venda. O histórico não muda se o custo for alterado depois.
- **Importação idempotente:** importar o mesmo arquivo duas vezes não pode duplicar pedidos. A chave única é conta do marketplace + código do pedido.
- **Cálculos em services** (`app/Services`), nunca dentro dos componentes Livewire. O componente só chama o service e exibe o resultado.

### 2.2 Estrutura de pastas sugerida
```
app/
├── Enums/                 # StatusPedido, StatusConciliacao, TipoImportacao...
├── Imports/
│   ├── MercadoLivre/      # Parser do relatório do ML
│   ├── Shopee/
│   └── TikTokShop/
├── Services/
│   ├── Conciliacao/       # ConciliacaoService
│   ├── Rentabilidade/     # MargemContribuicaoService, RateioTarifasService
│   └── Precificacao/      # MarkupService, PrecoSugeridoService
├── Models/
└── Livewire/
    ├── Dashboard/         # Cards (x-stats) e gráficos
    ├── Produtos/          # Index, Form (CRUD)
    ├── Anuncios/
    ├── Importacoes/
    ├── Pedidos/
    ├── Rentabilidade/     # PorSku, CurvaAbc, Matriz, Evolucao
    ├── Precificacao/      # [E1] Despesas, Parametros, Simulador, DesvioMargem
    ├── Conciliacao/       # [E2]
    └── Financeiro/        # [E3]

app/Livewire/Forms/        # Livewire Form Objects (validação dos cadastros)

resources/views/
├── components/layouts/    # Layout com x-layout, sidebar e header do TallStackUI
└── livewire/              # Views dos componentes
```

### 2.3 Padrões de frontend
- **Ponto de partida:** starter kit oficial do TallStackUI (Laravel 13 + Livewire 4 + TallStackUI 4 + Tailwind 4).
- **Layout:** componente de layout do TallStackUI, com sidebar (menu por etapa) e header.
- **Listagens:** `x-table` do TallStackUI com paginação, ordenação e busca feitas no componente Livewire.
- **Cadastros:** formulário em `x-modal` ou `x-slide` usando Livewire Form Objects; feedback com `x-toast` / `$this->toast()`.
- **Confirmações:** `x-dialog` antes de excluir ou reprocessar uma importação.
- **Upload de xlsx:** `x-upload` + `WithFileUploads`; o processamento vai para a fila e a tela atualiza o progresso com `wire:poll`.
- **Indicadores:** `x-stats` para os cards do dashboard (faturamento, MC, MC %).
- **Filtros de período:** `x-date` (range) e `x-select.styled` para marketplace/conta.
- **Personalização visual:** cores e estilos centralizados pela personalização de componentes do TallStackUI, nunca sobrescritos tela a tela.
- **Rotas:** componentes Livewire de página inteira (`Route::get('/produtos', Produtos\Index::class)`).

Cada marketplace tem seu próprio parser. Todos implementam a mesma interface (`MarketplaceImporter`) e convertem o xlsx para um **formato interno único** (DTO), para o resto do sistema não precisar saber de onde o dado veio.

---

## 3. Modelo de dados

### 3.1 Diagrama

```mermaid
erDiagram
    marketplaces ||--o{ contas_marketplace : possui
    contas_marketplace ||--o{ pedidos : recebe
    contas_marketplace ||--o{ repasses : recebe
    contas_marketplace ||--o{ taxas_marketplace : define
    contas_marketplace ||--o{ anuncios : publica
    produtos ||--o{ anuncios : anunciado_em
    produtos ||--o{ produto_custos : historico
    produtos ||--o{ produto_componentes : kit
    pedidos ||--o{ pedido_itens : contem
    produtos ||--o{ pedido_itens : vendido_em
    pedidos }o--o{ repasses : conciliado_por
    importacoes ||--o{ importacao_erros : gera
    importacoes ||--o{ pedidos : origina
```

### 3.2 Tabelas

#### Cadastros
**marketplaces**: `id`, `nome`, `slug` (mercado_livre, shopee, tiktok_shop)

**contas_marketplace**: `id`, `marketplace_id`, `nome_loja`, `ativo`
> A cliente pode ter mais de uma loja na mesma plataforma.

**produtos**: `id`, `sku` (único), `nome`, `custo_reposicao`, `custo_embalagem`, `is_kit`, `ativo`

**produto_custos** (histórico): `id`, `produto_id`, `custo`, `vigente_desde`

**produto_componentes** (kits): `id`, `kit_id`, `componente_id`, `quantidade`
> Custo do kit = soma dos custos dos componentes × quantidade.

**anuncios** (vínculo SKU interno ↔ anúncio): `id`, `produto_id`, `conta_marketplace_id`, `codigo_anuncio`, `sku_marketplace`, `variacao`, `preco_atual`
> Necessário porque o SKU ou o código no relatório da plataforma nem sempre bate com o SKU interno.

#### Vendas
**pedidos**
| Campo | Descrição |
|---|---|
| `conta_marketplace_id` | |
| `codigo_pedido` | único por conta |
| `data_venda` | |
| `status` | pago, enviado, entregue, cancelado, devolvido |
| `valor_bruto` | total pago pelo comprador pelos itens |
| `tarifas` | comissão + tarifa fixa |
| `frete_vendedor` | frete cobrado do vendedor |
| `outros_descontos` | cupons subsidiados, ajustes |
| `valor_liquido_previsto` | o que a plataforma informa que vai repassar |
| `valor_liquido_recebido` | o que realmente foi creditado |
| `data_previsao_repasse` | |
| `data_repasse` | |
| `custo_reverso` | frete/tarifa de devolução |
| `status_conciliacao` | pendente, conciliado, divergente, nao_creditado |
| `importacao_id` | origem do registro |

**pedido_itens**
| Campo | Descrição |
|---|---|
| `pedido_id`, `produto_id`, `anuncio_id` | |
| `quantidade`, `preco_unitario`, `valor_bruto` | |
| `rateio_tarifas` | parte das tarifas do pedido (proporcional ao valor do item) |
| `valor_liquido` | valor_bruto − rateio de tarifas/frete/descontos |
| `custo_unitario` | **snapshot** do custo na data da venda |
| `custo_embalagem` | snapshot |
| `imposto` | sobre o valor bruto |
| `margem_contribuicao` | calculada |

**repasses**: `id`, `conta_marketplace_id`, `data`, `valor`, `referencia`, `importacao_id`

**pedido_repasse** (pivot): `pedido_id`, `repasse_id`, `valor`

#### Financeiro e precificação
**despesas_fixas** [E1]: `id`, `competencia` (mês), `categoria`, `descricao`, `valor`, `recorrente` (bool)
> Despesas marcadas como recorrentes podem ser copiadas para o mês seguinte com um clique.

**parametros_precificacao** [E1]: `id`, `competencia`, `df_pct`, `imposto_pct`, `outras_dv_pct`, `margem_desejada_pct`
> O DF% é calculado como despesas fixas do mês ÷ média do faturamento bruto dos últimos 3 a 6 meses (o faturamento vem dos pedidos importados). Pode ser ajustado manualmente, por exemplo enquanto ainda não há histórico suficiente.

**taxas_marketplace** [E1]: `id`, `conta_marketplace_id`, `comissao_pct`, `tarifa_fixa`, `frete_medio`, `vigente_desde`
> Usada **apenas para simular o preço sugerido**. A rentabilidade real usa o valor líquido do relatório.

#### Importação
**importacoes**: `id`, `user_id`, `conta_marketplace_id`, `tipo` (pedidos, repasses), `arquivo`, `status`, `linhas_total`, `linhas_ok`, `linhas_erro`, `iniciado_em`, `finalizado_em`

**importacao_erros**: `id`, `importacao_id`, `linha`, `mensagem`, `dados` (jsonb)

---

## 4. Regras de negócio e cálculos

### 4.1 Rateio das tarifas do pedido entre os itens
```
rateio_item = tarifas_pedido × (valor_bruto_item ÷ valor_bruto_pedido)
```

### 4.2 Margem de contribuição (por item)
```
MC   = valor_liquido − (custo_unitario + custo_embalagem) × qtd − imposto
MC % = MC ÷ valor_bruto
```
- O imposto (Simples) incide sobre o **valor bruto**.
- Pedido cancelado ou devolvido: receita = 0; MC = −custo_reverso.

### 4.3 Médias (sempre ponderadas)
```
MC média por unidade = Σ MC ÷ Σ quantidade
MC % média           = Σ MC ÷ Σ valor_bruto
```

### 4.4 Visão da empresa
```
Lucro líquido do mês = Σ MC do mês − despesas fixas do mês
Ponto de equilíbrio  = despesas fixas ÷ MC % média
```
> As despesas fixas **não são rateadas por SKU**. Os itens são avaliados pela contribuição.

### 4.5 Markup
```
Markup divisor       = 1 − (DF% + DV% + ML%)
Markup multiplicador = 1 ÷ markup divisor
Preço-base           = custo × multiplicador
```

### 4.6 Preço sugerido por marketplace
```
Preço = (custo + embalagem + tarifa_fixa + frete) ÷ (1 − DF% − DV% − comissão% − ML%)
```
> Validação: se o divisor for ≤ 0, a combinação de parâmetros é inviável e o sistema bloqueia.

### 4.7 Margem real de um preço já praticado
```
Margem real = 1 − (custo ÷ preço) − DF% − DV% − comissão%
Desvio      = margem real − ML% planejada
```

### 4.8 Conciliação
| Situação | Status |
|---|---|
| Recebido = previsto (tolerância de R$ 0,05) | conciliado |
| Recebido ≠ previsto | divergente |
| Data de previsão vencida e nada recebido | nao_creditado |
| Ainda dentro do prazo | pendente |

### 4.9 Elasticidade (fase futura)
```
ε = (% variação da quantidade) ÷ (% variação do preço)
Preço ótimo = custo × |ε| ÷ (|ε| − 1)
```

---

## 5. Telas

> A etapa de cada tela está indicada entre colchetes: [E1], [E2] ou [E3].

### Dashboard
- [E1] Faturamento bruto, valor líquido e MC total do mês
- [E1] MC % por marketplace (gráfico)
- [E1] Top 10 SKUs por MC total e os 10 SKUs com pior margem
- [E1] Margem real × planejada (quantos SKUs estão abaixo da margem desejada)
- [E2] **Valor não creditado** (destaque)
- [E3] Lucro líquido do mês e ponto de equilíbrio

### Operação
| Tela | Função |
|---|---|
| [E1] Importações | Upload de xlsx por conta/tipo, status, log de erros |
| [E1] Pedidos | Lista com filtros (marketplace, status, período) |
| [E1] SKUs não vinculados | Itens importados cujo anúncio ainda não tem produto interno |
| [E2] Conciliação | Pedidos divergentes e não creditados, com a diferença em R$ |
| [E2] Repasses | Créditos recebidos e pedidos vinculados |

### Análise
| Tela | Função |
|---|---|
| [E1] Rentabilidade por SKU | MC unitária, MC %, MC total, unidades — por marketplace |
| [E1] Curva ABC | Classificação por **MC total** (não por faturamento) |
| [E1] Matriz volume × margem | Quadrantes: proteger / revisar preço / investir / avaliar |
| [E1] Evolução de margem | MC % mensal por SKU (mostra quando a margem começa a cair) |

### Precificação
| Tela | Função |
|---|---|
| [E1] Despesas fixas | Lançamento mensal por categoria, cópia das recorrentes para o mês seguinte |
| [E1] Parâmetros | DF% (calculado), imposto %, outras DV %, margem desejada % por competência |
| [E1] Simulador | Custo → preço-base → preço sugerido por marketplace |
| [E1] Desvio de margem | Preço atual × preço sugerido, margem real × planejada |

### Cadastros
- [E1] Produtos (com kits e histórico de custo) · Anúncios (vínculo SKU) · Contas de marketplace · Taxas dos marketplaces · Despesas fixas · Usuários e permissões

---

## 6. Perfis de acesso

| Perfil | Acesso |
|---|---|
| Admin | Tudo |
| Financeiro | Importações, conciliação, despesas, relatórios |
| Operacional | Cadastro de produtos e anúncios, consulta de pedidos |

---

## 7. Etapas de desenvolvimento

### Etapa 0 — Design
- Validar este documento com a cliente
- Analisar os xlsx reais de **pedidos** das três plataformas e mapear as colunas
- Wireframes das telas da Etapa 1

### Etapa 1 — Lucro por produto e precificação
**Objetivo:** a cliente saber quanto cada produto realmente dá de lucro em cada marketplace e qual preço deveria praticar para cobrir as despesas e atingir a margem desejada.

| Item | Detalhe |
|---|---|
| Base | Projeto a partir do starter kit do TallStackUI, layout com sidebar, autenticação, perfis |
| Cadastros | Marketplaces, contas, produtos (com kits e histórico de custo), anúncios (vínculo SKU), taxas dos marketplaces, despesas fixas |
| Parâmetros | DF% (calculado a partir das despesas e do faturamento), imposto %, outras DV %, margem desejada % |
| Importação | xlsx de **pedidos** das três plataformas, fila, log de erros, tela de SKUs não vinculados |
| Cálculos | Rateio das tarifas (4.1), MC por item (4.2), médias ponderadas (4.3), markup (4.5), preço sugerido (4.6), margem real × planejada (4.7) |
| Telas | Dashboard de MC, Pedidos, Rentabilidade por SKU, Curva ABC, Matriz volume × margem, Evolução de margem, Despesas fixas, Parâmetros, Simulador de preço, Desvio de margem |

**Tabelas:** `marketplaces`, `contas_marketplace`, `produtos`, `produto_custos`, `produto_componentes`, `anuncios`, `pedidos`, `pedido_itens`, `importacoes`, `importacao_erros`, `despesas_fixas`, `parametros_precificacao`, `taxas_marketplace`

> **Importante:** a MC por produto (4.2) **não usa** as despesas fixas — só custo, embalagem, imposto e o valor líquido do relatório. As despesas fixas entram apenas no **markup** (4.5 a 4.7), para formar o preço. Elas não são rateadas entre os produtos.

> Nesta etapa a MC usa o **valor líquido previsto** que vem no relatório de pedidos. Os campos de repasse e conciliação já existem na tabela `pedidos`, mas ficam vazios até a Etapa 2.

**Pronto quando:** a cliente importa os relatórios do mês e vê a MC de cada SKU por marketplace, com os mesmos totais dos relatórios das plataformas; e, com as despesas do mês cadastradas, vê o preço sugerido de cada produto em cada marketplace e quais produtos estão abaixo da margem desejada.

### Etapa 2 — Conciliação de pedidos e repasses
**Objetivo:** saber o que foi vendido e ainda não caiu na conta.

| Item | Detalhe |
|---|---|
| Importação | xlsx de **repasses/extrato** das três plataformas |
| Cálculos | Vínculo pedido ↔ repasse, status de conciliação (4.8) |
| Telas | Repasses, Conciliação (divergentes e não creditados), card **Valor não creditado** no dashboard |
| Ajuste na Etapa 1 | A MC passa a usar o **valor recebido** quando o pedido estiver conciliado |

**Tabelas:** `repasses`, `pedido_repasse`

**Pronto quando:** cada pedido tem status de conciliação e a cliente vê, em R$, o total não creditado por marketplace.

### Etapa 3 — Financeiro
**Objetivo:** visão do resultado da empresa.

| Item | Detalhe |
|---|---|
| Cálculos | Lucro líquido do mês e ponto de equilíbrio (4.4), usando as despesas já cadastradas na Etapa 1 |
| Telas | Cards de lucro líquido e ponto de equilíbrio no dashboard, DRE simplificada por mês |
| A definir com a cliente | Contas a pagar, fluxo de caixa, conciliação bancária |

**Tabelas:** a definir conforme o escopo do financeiro

### Futuro
Elasticidade e preço ótimo (4.9), alertas de queda de margem, gastos com Ads, integração por API.

---

## 8. Pendências para levantar com a cliente

- [ ] **[E1] Modelos reais dos xlsx de pedidos** de cada plataforma, com alguns meses de dados
- [ ] [E1] Lista das despesas fixas mensais (com valores dos últimos meses)
- [ ] [E1] Margem de lucro desejada
- [ ] [E2] Modelos dos xlsx de repasses/extrato
- [ ] Quantas lojas ela tem em cada marketplace
- [ ] Regime tributário e alíquota efetiva (confirmar com o contador)
- [ ] Ela tem planilha de custo dos produtos? Custo de reposição atualizado?
- [ ] Vende kits ou produtos com variação (cor/tamanho)?
- [ ] Gasto com anúncios (Ads) de cada plataforma — como registrar
- [ ] Quem vai usar o sistema e com quais permissões
- [ ] Hospedagem (VPS própria ou da cliente)

---

## 9. Decisões registradas

| Data | Decisão |
|---|---|
| — | Rentabilidade calculada a partir do **valor líquido do relatório**, não de taxas estimadas |
| — | Custo gravado como **snapshot** no item do pedido |
| — | Despesas fixas **não rateadas** por SKU; avaliação por margem de contribuição |
| — | Entrada de dados na v1 por **importação de xlsx**; API em fase futura |
| 24/11/2026 | Cadastro de despesas fixas, parâmetros e markup **antecipados para a Etapa 1**; a Etapa 3 fica com lucro líquido, ponto de equilíbrio e gestão financeira |

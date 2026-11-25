# Markup App — User Stories

<!-- inputs: project-description.md@sha256:6b614a78fd53 -->

## Overview

O **Markup App** é um sistema single-tenant de gestão financeira para uma lojista que vende na Mercado Livre, Shopee e TikTok Shop. Nesta versão (**Etapa 1**) ele importa os relatórios xlsx de pedidos, calcula a **margem de contribuição (MC)** por item, SKU e marketplace a partir do valor líquido do relatório, e forma o **preço sugerido por markup** com base nas despesas fixas e nos parâmetros de cada mês. Conciliação de repasses (Etapa 2) e financeiro (Etapa 3) estão fora deste backlog.

**User Types:**
- **Admin** - acesso total: usuários e perfis, todos os cadastros, importações, precificação e relatórios.
- **Financeiro** - importações, vinculação de SKUs, despesas fixas, parâmetros de precificação, simulador e todos os relatórios/dashboard.
- **Operacional** - cadastro de produtos e anúncios, vinculação de SKUs e consulta de pedidos.

---

## 1. Acesso e Usuários

### US-1.1: Entrar no sistema
**As a** usuário cadastrado (Admin, Financeiro ou Operacional)
**I want to** fazer login com e-mail e senha
**So that** eu acesse as funções do meu perfil

**Acceptance Criteria:**
- [ ] Login via Fortify com e-mail + senha; credenciais inválidas mostram erro genérico sem revelar se o e-mail existe.
- [ ] Não existe tela de auto-cadastro; a rota de registro não está disponível.
- [ ] Usuário inativo não consegue entrar.
- [ ] Após login, o usuário é levado ao Dashboard (Admin/Financeiro) ou à lista de Pedidos (Operacional).
- [ ] Logout encerra a sessão e volta para a tela de login.
- [ ] Todas as telas da aplicação exigem autenticação; acesso anônimo redireciona para o login.

**Expected Result:** Somente usuários criados pelo Admin conseguem entrar, e cada um cai na tela inicial do seu perfil.

---

### US-1.2: Acesso restrito por perfil
**As a** Admin
**I want to** que cada perfil veja e acesse apenas suas áreas
**So that** dados financeiros e cadastros fiquem protegidos

**Acceptance Criteria:**
- [ ] Perfis `admin`, `financeiro` e `operacional` existem via `spatie/laravel-permission` (seed).
- [ ] Admin: tudo. Financeiro: Dashboard, Importações, SKUs não vinculados, Pedidos, Análise, Precificação (despesas, parâmetros, simulador, desvio), Taxas. Operacional: Produtos, Anúncios, SKUs não vinculados, Pedidos (somente leitura).
- [ ] Itens de menu sem permissão não aparecem na sidebar.
- [ ] Acesso direto por URL a uma tela sem permissão retorna 403.
- [ ] Ações Livewire (salvar/excluir) também verificam permissão no servidor, não só a tela.

**Expected Result:** Cada perfil enxerga e executa somente o que a tabela de perfis permite, inclusive quando tenta pela URL.

---

### US-1.3: Gerenciar usuários
**As a** Admin
**I want to** criar, editar, desativar usuários e definir o perfil de cada um
**So that** a equipe da cliente tenha acesso controlado

**Acceptance Criteria:**
- [ ] Listagem com busca por nome/e-mail e paginação.
- [ ] Criação com nome, e-mail (único), senha inicial e um perfil obrigatório.
- [ ] Edição permite trocar nome, e-mail, perfil e ativo/inativo.
- [ ] O Admin não pode desativar a si mesmo nem remover o próprio perfil Admin.
- [ ] Alterações em usuários ficam registradas no activitylog.

**Expected Result:** O Admin administra todos os acessos sem precisar de acesso ao banco.

---

## 2. Cadastros

### US-2.1: Cadastrar contas de marketplace
**As a** Admin
**I want to** cadastrar as lojas que a cliente tem em cada marketplace
**So that** importações, anúncios e taxas fiquem associados à loja certa

**Acceptance Criteria:**
- [ ] Os três marketplaces (`mercado_livre`, `shopee`, `tiktok_shop`) existem por seed e não são editáveis.
- [ ] CRUD de conta: marketplace (obrigatório), nome da loja (obrigatório, único por marketplace), ativo.
- [ ] É possível ter mais de uma conta no mesmo marketplace.
- [ ] Conta com pedidos ou importações não pode ser excluída, apenas desativada.
- [ ] Contas inativas não aparecem como opção no upload de importação.

**Expected Result:** Todas as lojas da cliente estão cadastradas e selecionáveis nas demais telas.

---

### US-2.2: Cadastrar produtos com histórico de custo
**As a** Operacional
**I want to** cadastrar produtos com SKU, custo de reposição e custo de embalagem
**So that** o sistema saiba o custo de cada item vendido

**Acceptance Criteria:**
- [ ] CRUD com `sku` (obrigatório, único), nome, custo de reposição (≥ 0, 2 casas), custo de embalagem (≥ 0, 2 casas), ativo.
- [ ] Listagem com busca por SKU/nome, filtro ativo/inativo, ordenação e paginação.
- [ ] Ao alterar o custo de reposição, uma nova linha em `produto_custos` é gravada com `vigente_desde` (data informada, padrão hoje); o histórico é exibido no produto.
- [ ] O custo usado para uma venda é o de `vigente_desde` mais recente ≤ data da venda.
- [ ] Alterar o custo **não** altera itens de pedidos já importados (snapshot).
- [ ] Produto com vendas não pode ser excluído, apenas desativado.

**Expected Result:** Cada produto tem custo atual e histórico, e o histórico de vendas permanece inalterado quando o custo muda.

---

### US-2.3: Cadastrar kits
**As a** Operacional
**I want to** marcar um produto como kit e informar seus componentes e quantidades
**So that** o custo do kit seja calculado a partir dos produtos que o compõem

**Acceptance Criteria:**
- [ ] Produto com `is_kit` permite adicionar componentes (produto + quantidade inteira ≥ 1).
- [ ] Um kit não pode conter a si mesmo nem outro kit.
- [ ] Custo do kit = Σ (custo vigente do componente × quantidade); exibido no cadastro e usado no snapshot da venda.
- [ ] Kit sem componentes não pode ser salvo como kit.

**Expected Result:** Kits vendidos têm custo correto, derivado dos componentes vigentes na data da venda.

---

### US-2.4: Cadastrar anúncios (vínculo SKU)
**As a** Operacional
**I want to** vincular cada anúncio da plataforma a um produto interno
**So that** os itens importados sejam reconhecidos mesmo quando o SKU da plataforma é diferente

**Acceptance Criteria:**
- [ ] CRUD com produto, conta de marketplace, `codigo_anuncio`, `sku_marketplace`, `variacao` (opcional) e `preco_atual`.
- [ ] A combinação conta + código do anúncio + variação é única.
- [ ] Filtros por conta, produto e busca por código/SKU da plataforma.
- [ ] Criar um anúncio que corresponde a itens pendentes dispara a vinculação descrita em US-4.1.

**Expected Result:** Cada anúncio de cada loja aponta para um produto interno.

---

### US-2.5: Cadastrar taxas dos marketplaces
**As a** Financeiro
**I want to** registrar comissão %, tarifa fixa e frete médio por conta, com data de vigência
**So that** o simulador calcule o preço sugerido de cada loja

**Acceptance Criteria:**
- [ ] Cadastro por conta com comissão % (0–100, 4 casas no armazenamento), tarifa fixa (R$), frete médio (R$) e `vigente_desde`.
- [ ] A taxa usada é a de `vigente_desde` mais recente ≤ data de referência; registros antigos ficam como histórico.
- [ ] Taxas **não** são usadas no cálculo de MC real (só no simulador e no desvio de margem).

**Expected Result:** Cada conta tem taxas vigentes disponíveis para a simulação de preço.

---

## 3. Importação de Pedidos

### US-3.1: Enviar xlsx de pedidos
**As a** Financeiro
**I want to** enviar o relatório xlsx de pedidos de uma conta
**So that** as vendas entrem no sistema sem digitação

**Acceptance Criteria:**
- [ ] Upload (`x-upload`) aceita apenas `.xlsx`; outro formato é rejeitado com mensagem.
- [ ] Conta de marketplace é obrigatória; o parser usado é o do marketplace da conta.
- [ ] Ao enviar, é criada uma `importacao` com status `pendente` e o processamento vai para a fila (driver database); a tela não fica bloqueada.
- [ ] A lista de importações mostra conta, arquivo, usuário, status (`pendente`, `processando`, `concluida`, `concluida_com_erros`, `falhou`), linhas total/ok/erro e datas, e se atualiza via `wire:poll` enquanto houver importação em andamento.
- [ ] Arquivo com cabeçalho que não corresponde ao layout esperado do marketplace marca a importação como `falhou` com mensagem clara, sem gravar pedidos.

**Expected Result:** A cliente envia o relatório e acompanha o processamento até a conclusão.

---

### US-3.2: Importação idempotente
**As a** Financeiro
**I want to** reimportar um arquivo sem duplicar pedidos
**So that** eu possa reenviar relatórios atualizados com segurança

**Acceptance Criteria:**
- [ ] Pedido é identificado por conta + `codigo_pedido`; se já existir, é atualizado (status, valores, datas) em vez de duplicado.
- [ ] Importar o mesmo arquivo duas vezes resulta no mesmo número de pedidos e itens e nos mesmos totais.
- [ ] Um pedido que mudou de status (ex.: entregue → devolvido) em um relatório mais novo tem status e MC recalculados.
- [ ] O pedido guarda a `importacao_id` da última importação que o atualizou.

**Expected Result:** Reimportações mantêm a base consistente, sem pedidos repetidos.

---

### US-3.3: Calcular MC dos itens na importação
**As a** Financeiro
**I want to** que cada item importado tenha rateio de tarifas, custo e MC calculados
**So that** eu veja a rentabilidade real sem planilhas

**Acceptance Criteria:**
- [ ] Rateio: `rateio_item = tarifas_pedido × (valor_bruto_item ÷ valor_bruto_pedido)`; a soma dos rateios é igual às tarifas do pedido (diferença de arredondamento ajustada no último item).
- [ ] Custo unitário e embalagem são gravados como snapshot do custo vigente na `data_venda` (kits conforme US-2.3).
- [ ] Imposto = valor bruto do item × imposto% da competência da venda.
- [ ] `MC = valor_liquido − (custo_unitario + custo_embalagem) × qtd − imposto`; `MC% = MC ÷ valor_bruto`.
- [ ] Pedido cancelado ou devolvido: receita 0 e `MC = −custo_reverso`.
- [ ] Na Etapa 1 a MC usa o **valor líquido previsto** do relatório; despesas fixas e taxas cadastradas não entram no cálculo.
- [ ] Item sem produto vinculado fica sem MC até ser vinculado (US-4.1).
- [ ] Os cálculos ficam em services e são cobertos por testes unitários com valores conhecidos.

**Expected Result:** Todo item vinculado tem MC calculada e auditável a partir dos valores do relatório.

---

### US-3.4: Ver erros e reprocessar importação
**As a** Financeiro
**I want to** ver as linhas com erro de uma importação e reprocessá-la
**So that** eu corrija problemas sem perder o restante do arquivo

**Acceptance Criteria:**
- [ ] Linhas inválidas geram `importacao_erros` (nº da linha, mensagem, dados da linha) e não interrompem o processamento das demais.
- [ ] Detalhe da importação lista os erros com paginação.
- [ ] "Reprocessar" exige confirmação (`x-dialog`) e reaproveita o arquivo armazenado; por ser idempotente, não duplica pedidos.
- [ ] Falha inesperada do job marca a importação como `falhou` e registra a mensagem.

**Expected Result:** A cliente sabe exatamente o que não entrou e pode reprocessar com segurança.

---

## 4. SKUs Não Vinculados

### US-4.1: Vincular itens importados a produtos
**As a** Operacional ou Financeiro
**I want to** ver os itens importados sem produto e vinculá-los a um produto interno
**So that** todas as vendas entrem no cálculo de rentabilidade

**Acceptance Criteria:**
- [ ] Tela lista itens pendentes agrupados por conta + código do anúncio/SKU da plataforma + variação, com quantidade de itens e valor bruto total pendente.
- [ ] Usuário escolhe um produto existente (busca por SKU/nome) ou cria um novo produto a partir da tela.
- [ ] Vincular cria o `anuncio` e atualiza **todos** os itens pendentes daquele grupo com `produto_id`, snapshot de custo da data de cada venda e MC.
- [ ] Importações futuras com o mesmo anúncio já chegam vinculadas.
- [ ] O dashboard/menu mostra a contagem de grupos pendentes.
- [ ] Disponível para Admin, Operacional e Financeiro.

**Expected Result:** Não sobra venda fora da análise por falta de vínculo de SKU.

---

## 5. Pedidos e Análise de Rentabilidade

### US-5.1: Consultar pedidos
**As a** Operacional
**I want to** listar e filtrar os pedidos importados e ver seus itens
**So that** eu tire dúvidas sobre vendas específicas

**Acceptance Criteria:**
- [ ] Lista com filtros por marketplace/conta, status e período (`x-date` range), busca por código do pedido, ordenação e paginação.
- [ ] Colunas: data, conta, código, status, valor bruto, tarifas, frete, valor líquido previsto; Financeiro/Admin veem também a MC.
- [ ] Detalhe mostra os itens com produto, quantidade, preço, rateio, custo snapshot, imposto e MC (MC oculta para Operacional).
- [ ] Somente leitura: pedidos não são editáveis manualmente.

**Expected Result:** Qualquer pedido importado é encontrado e conferido em poucos cliques.

---

### US-5.2: Rentabilidade por SKU
**As a** Financeiro
**I want to** ver MC unitária, MC %, MC total e unidades por SKU e por marketplace
**So that** eu saiba quanto cada produto realmente dá de lucro em cada plataforma

**Acceptance Criteria:**
- [ ] Filtros por período e marketplace/conta.
- [ ] Médias sempre ponderadas: `MC média/unidade = Σ MC ÷ Σ qtd`; `MC% = Σ MC ÷ Σ valor_bruto`.
- [ ] Visão por SKU com quebra por marketplace; ordenável por qualquer coluna.
- [ ] Itens não vinculados ficam fora e o total pendente é indicado na tela.
- [ ] Os totais de faturamento bruto e valor líquido por conta no período batem com a soma dos pedidos importados.

**Expected Result:** A cliente vê a MC real de cada SKU em cada marketplace.

---

### US-5.3: Dashboard de MC
**As a** Financeiro
**I want to** um painel com os indicadores do mês
**So that** eu tenha a visão geral da rentabilidade de relance

**Acceptance Criteria:**
- [ ] Cards (`x-stats`): faturamento bruto, valor líquido e MC total do mês selecionado (padrão: mês corrente).
- [ ] Gráfico de MC % por marketplace.
- [ ] Top 10 SKUs por MC total e os 10 SKUs com pior MC %.
- [ ] Quantidade de SKUs com margem real abaixo da margem desejada da competência.
- [ ] Contagem de SKUs não vinculados com link para a tela de vinculação.
- [ ] Sem pedidos no mês, os cards mostram R$ 0,00 e as listas um estado vazio, sem erro.

**Expected Result:** Ao abrir o sistema, a cliente vê como está a margem do mês.

---

### US-5.4: Curva ABC por MC
**As a** Financeiro
**I want to** classificar os SKUs em A, B e C pela MC total
**So that** eu foque nos produtos que mais geram contribuição

**Acceptance Criteria:**
- [ ] Classificação por **MC total** acumulada (não por faturamento), filtrável por período e marketplace.
- [ ] Faixas padrão: A até 80% da MC acumulada, B até 95%, C o restante.
- [ ] Mostra MC total, % do total e % acumulado por SKU.
- [ ] SKUs com MC total negativa aparecem em C, destacados.

**Expected Result:** A cliente sabe quais SKUs sustentam a contribuição da empresa.

---

### US-5.5: Matriz volume × margem
**As a** Financeiro
**I want to** ver os SKUs em quadrantes de volume × margem
**So that** eu decida onde proteger, revisar preço, investir ou avaliar

**Acceptance Criteria:**
- [ ] Eixos: unidades vendidas × MC % (ponderada) no período/marketplace filtrado.
- [ ] Quadrantes: alto volume + alta margem = proteger; alto volume + baixa margem = revisar preço; baixo volume + alta margem = investir; baixo volume + baixa margem = avaliar.
- [ ] Linhas de corte exibidas na tela (ver Open Questions sobre o critério).
- [ ] Lista de SKUs por quadrante abaixo do gráfico.

**Expected Result:** Cada SKU tem uma recomendação de ação baseada em volume e margem.

---

### US-5.6: Evolução de margem
**As a** Financeiro
**I want to** ver a MC % mensal de um SKU ao longo do tempo
**So that** eu perceba quando a margem começa a cair

**Acceptance Criteria:**
- [ ] Gráfico de linha com MC % por mês (até 12 meses) para o SKU selecionado, com uma série por marketplace e uma consolidada.
- [ ] Linha de referência com a margem desejada de cada competência.
- [ ] Meses sem venda aparecem como lacuna, não como zero.

**Expected Result:** A cliente identifica a tendência de margem de cada produto.

---

## 6. Despesas Fixas e Parâmetros

### US-6.1: Lançar despesas fixas do mês
**As a** Financeiro
**I want to** lançar as despesas fixas por competência e categoria
**So that** o DF% do markup reflita os custos reais da empresa

**Acceptance Criteria:**
- [ ] CRUD com competência (mês/ano), categoria, descrição, valor (> 0) e `recorrente`.
- [ ] Lista por competência com total do mês e subtotal por categoria.
- [ ] Despesas fixas **não** são rateadas por SKU e não entram na MC.

**Expected Result:** As despesas fixas de cada mês estão registradas e totalizadas.

---

### US-6.2: Copiar despesas recorrentes
**As a** Financeiro
**I want to** copiar as despesas recorrentes para o mês seguinte com um clique
**So that** eu não precise redigitar custos que se repetem

**Acceptance Criteria:**
- [ ] Ação "copiar recorrentes para o próximo mês" copia todas as despesas `recorrente` da competência atual para a seguinte, com os mesmos valores.
- [ ] Exige confirmação; se a competência destino já tiver despesas copiadas da mesma origem, não duplica.
- [ ] Os valores copiados podem ser editados depois.

**Expected Result:** O mês seguinte já começa com as despesas recorrentes lançadas.

---

### US-6.3: Definir parâmetros de precificação
**As a** Financeiro
**I want to** definir DF%, imposto%, outras DV% e margem desejada% por competência
**So that** o markup e a MC usem os parâmetros corretos de cada mês

**Acceptance Criteria:**
- [ ] DF% calculado = despesas fixas do mês ÷ média do faturamento bruto dos pedidos importados nos meses anteriores (janela: ver Open Questions); a tela mostra a base do cálculo.
- [ ] DF% pode ser sobrescrito manualmente (ex.: sem histórico suficiente); a tela indica quando o valor é manual.
- [ ] Sem nenhum faturamento no histórico, o DF% calculado fica indisponível e o valor manual é obrigatório.
- [ ] Imposto%, outras DV% e margem desejada% são obrigatórios (0–100).
- [ ] O imposto% da competência é usado no cálculo de MC (US-3.3); alterá-lo recalcula o imposto e a MC dos itens daquela competência.

**Expected Result:** Cada mês tem um conjunto completo de parâmetros para precificação e MC.

---

## 7. Precificação

### US-7.1: Simular preço sugerido
**As a** Financeiro
**I want to** ver o preço-base e o preço sugerido de um produto em cada conta
**So that** eu saiba que preço praticar para cobrir despesas e atingir a margem desejada

**Acceptance Criteria:**
- [ ] Entrada: produto (usa custo e embalagem vigentes) ou custo livre, e a competência (padrão: atual).
- [ ] Mostra markup divisor `1 − (DF% + DV% + ML%)`, multiplicador `1 ÷ divisor` e preço-base `custo × multiplicador`.
- [ ] Para cada conta ativa: `preço = (custo + embalagem + tarifa_fixa + frete) ÷ (1 − DF% − DV% − comissão% − ML%)`, usando as taxas vigentes da conta.
- [ ] Se o divisor for ≤ 0, a conta mostra "combinação inviável" e nenhum preço é calculado.
- [ ] Conta sem taxa cadastrada mostra aviso em vez de preço.
- [ ] Competência sem parâmetros mostra aviso com link para a tela de parâmetros.

**Expected Result:** A cliente obtém o preço sugerido de qualquer produto em cada loja.

---

### US-7.2: Ver desvio de margem
**As a** Financeiro
**I want to** comparar o preço atual de cada anúncio com o preço sugerido e a margem real com a desejada
**So that** eu saiba quais produtos estão abaixo da margem desejada

**Acceptance Criteria:**
- [ ] Para cada anúncio com `preco_atual`: preço sugerido, `margem real = 1 − (custo ÷ preço) − DF% − DV% − comissão%` e `desvio = margem real − ML%`.
- [ ] Anúncios com desvio negativo ficam destacados; filtro "somente abaixo da meta".
- [ ] Filtros por conta e busca por produto; ordenável por desvio.
- [ ] Anúncio sem taxa ou sem parâmetros da competência mostra aviso em vez de valores.

**Expected Result:** A cliente vê a lista de produtos que precisam de reajuste de preço.

---

## Open Questions

- **Layout dos xlsx** de pedidos de cada marketplace: bloqueia os parsers de US-3.1/US-3.3; até lá, usar fixtures de exemplo.
- **Janela do DF%** (US-6.3): 3 ou 6 meses, ou configurável?
- **Competência sem parâmetros** na importação (US-3.3): imposto = 0 com alerta, ou bloquear o cálculo de MC até os parâmetros existirem?
- **Linhas de corte da matriz** (US-5.5): mediana de unidades e margem desejada%, ou valores configuráveis?
- **Carga inicial de produtos**: existe planilha de custos? Importação de produtos não está no escopo.
- **Variações e kits**: confirmar se a cliente vende ambos (afeta prioridade de US-2.3).

## Appendix: User Story Status

| ID | Story | Priority | Status |
|----|-------|----------|--------|
| US-1.1 | Entrar no sistema | High | Done |
| US-1.2 | Acesso restrito por perfil | High | Done |
| US-2.1 | Cadastrar contas de marketplace | High | Done |
| US-2.2 | Cadastrar produtos com histórico de custo | High | Done |
| US-2.4 | Cadastrar anúncios (vínculo SKU) | High | Done |
| US-3.1 | Enviar xlsx de pedidos | High | Done (Mercado Livre, Shopee) — TikTok Shop pendente: Phase 18 bloqueada sem xlsx real |
| US-3.2 | Importação idempotente | High | Done |
| US-3.3 | Calcular MC dos itens na importação | High | Done |
| US-4.1 | Vincular itens importados a produtos | High | Done |
| US-5.2 | Rentabilidade por SKU | High | Done |
| US-5.3 | Dashboard de MC | High | Done |
| US-6.1 | Lançar despesas fixas do mês | High | Done |
| US-6.3 | Definir parâmetros de precificação | High | Done |
| US-7.1 | Simular preço sugerido | High | Done |
| US-7.2 | Ver desvio de margem | High | Done |
| US-2.5 | Cadastrar taxas dos marketplaces | High | Done |
| US-1.3 | Gerenciar usuários | Medium | Done |
| US-2.3 | Cadastrar kits | Medium | Done |
| US-3.4 | Ver erros e reprocessar importação | Medium | Done |
| US-5.1 | Consultar pedidos | Medium | Done |
| US-5.4 | Curva ABC por MC | Medium | Pending |
| US-5.5 | Matriz volume × margem | Medium | Pending |
| US-5.6 | Evolução de margem | Medium | Pending |
| US-6.2 | Copiar despesas recorrentes | Medium | Done |

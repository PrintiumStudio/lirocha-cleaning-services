# Li Rocha Premium SaaS

DOCUMENTO MESTRE DE EXECUÇÃO  •  V1.0  •  30 NOV 2026

Direção de produto, Design System, orçamento interativo 3D e plataforma administrativa. Referência para implementação isolada e homologação por etapas.

### Mandato de produto

Transformar a presença digital da Li Rocha em um case de excelência, preservando a essência, a marca e a operação existente. O orçamento 3D é o diferencial de conversão; a plataforma administrativa deve evoluir para uma solução empresarial integrada. Excelência é uma meta, não uma alegação de liderança de mercado ou prêmio.

### Estado e autorização

Etapa 1: homologação condicional autorizada pelo proprietário; pendências permanecem abertas. Etapa 2: início do Design System em ambiente isolado autorizado. Este documento não autoriza merge, deployment, instalação na VPS, alteração de permissões, banco de dados ou implementação antecipada das demais etapas.

### Fontes e precedência

| Fonte | Uso |
| --- | --- |
| TXT — Novo(a) Documento de Texto(1).txt | Contrato normativo de regras, textos, catálogo, preços e comportamento do estimator. |
| Imagem de referência enviada | Direção visual obrigatória do estimator; valores ilustrativos divergentes não prevalecem sobre a fórmula. |
| HTML — li-rocha-3d-estimate(1).html | Protótipo funcional de referência; não é implementação WebGL final. |
| AGENTS.md / PROJECT_MEMORY.md / Stage 01 Baseline | Governança, arquitetura existente, fases e evidências anteriores. |

Decisões não especificadas são propostas a validar. Não modificar silenciosamente requisitos conflitantes.


---

## 01 / Referência visual obrigatória

Imagem enviada pelo proprietário — referência do estimator, não captura de implementação publicada. A marca de casinha deve respeitar o ativo autêntico aprovado; o exemplo não autoriza rebranding.

Imagem: referência visual anexada pelo proprietário (image(20261130-141004).png).

### Fidelidade e divergências

Desktop: catálogo, maquete e configuração de cômodos na coluna principal; serviço/localização e preço na coluna lateral. Mobile: fluxo na ordem do TXT, sem cortar o conteúdo. A imagem apresenta $256 e 3h 15m; a fórmula canônica, para os oito cômodos e opções mostrados, produz $194 e 4h 02m (242 minutos, $193,60 antes de arredondar). Residential e One-time têm multiplicador 1,0: ajustes são zero, não +$12 e −$16. Priorizar TXT para cálculos; não ajustar preços para imitar o mockup.

O título “Build your home, see your exact price” permanece conforme o TXT, acompanhado do aviso explícito de que o valor final depende de vistoria. Caso o proprietário prefira remover a promessa de exatidão, a alteração de copy exige aprovação.


---

## 02 / Design System premium

Etapa 2: estabelecer fundamentos e componentes reutilizáveis; não remodelar páginas inteiras nesta etapa. Frontend React, TypeScript, Tailwind CSS, Styled Components e Vite, preservando stack existente.

| Token | Valor / uso |
| --- | --- |
| Brand navy | #081D70 — marca, títulos e superfícies de contraste |
| Brand green | #087C13 — ações principais e destaques |
| White / ink | #FFFFFF / #24324B — superfícies e texto |
| Border | #CDD5E5 — bordas decorativas; controles exigem contraste próprio |
| Estimator gradient | #081D70 → #1A3BBF — obrigatório nos cards especificados |
| Estimator typography | system-ui; cantos 14–16 px; sombras suaves |
| Superfície de apoio | #F4F7F5 existente; uso proposto para seções |
| Espaçamento proposto | 4, 8, 12, 16, 24, 32, 48, 64 px; fluido em telas pequenas |

### Biblioteca de componentes

Tokens semânticos para cor, tipografia, espaçamento, borda, elevação, motion, estados e foco. Primitivas: Button, Link, Card, Input, Select, Toggle, Badge, SegmentedControl, Dialog e Status. Estados: default, hover, focus-visible, pressed, disabled, busy, erro e sucesso. Sem trocar labels do estimator.

### Critérios de aceite da Etapa 2

Paleta original preservada; contraste validado; componentes documentados em catálogo isolado; teclado e foco; alvos internos de 44 px; reduced motion; tipografia fluida; zoom e reflow; testes de tokens e estados; build, typecheck e Quality Gate. Nenhuma regressão às funções atuais. Demonstração em ambiente local e aprovação do proprietário antes da Etapa 3.

### Escopo técnico proposto

Arquivos a revisar em staging: frontend-v3/src/theme.ts, styles.css, components/ui.tsx e styled.d.ts. Novos tokens, catálogo isolado e testes devem ser definidos com lista exata de arquivos antes de cada alteração. Nenhuma dependência nova sem revisão e aprovação. Rollback por revert revisado; produção permanece intacta.


---

## 03 / Estimator — contrato de interface

Interface do cliente em inglês, sem adição ou remoção de campos. Ordem semântica e móvel exatamente como o TXT. Layout desktop conforme a referência visual.

| Bloco | Texto / comportamento obrigatório |
| --- | --- |
| Cabeçalho | LI ROCHA CLEANING SERVICES<br>Build your home, see your exact price<br>Tap your rooms — they snap into an open 3D house you can spin. The price updates live. |
| 1. Catálogo | Step 1 — Tap to add your rooms<br>Ícone SVG stroke, label e badge de contagem por tipo. |
| Visualização | Your home in 3D<br>Open-top 3D · no roof<br>drag to spin<br>Tap a room above to start building |
| 2. Configuração | Step 2 — Size & condition of each room<br>Ícone, nome, S \| M \| L, Heavy e × por cômodo. |
| 3. Serviço | Step 3 — Service & location<br>Cleaning type · Frequency · City |
| Preço | Your estimate<br>Residential · One-time · Manchester (dinâmico)<br>Service adjustment (…) +$X<br>Frequency discount (…) −$X<br>Estimated time on site: Xh Ym<br>Estimated price: $NNN<br>Request this quote → |

### Cidades

Manchester, Bedford, Goffstown, Hooksett, Auburn, Derry, Nashua, Salem, Other. “Other” é opção do seletor, não promessa de cobertura de novas cidades.

### Aviso obrigatório, literal

Instant estimate from the rooms you choose. Final price confirmed after a quick walkthrough. A $120 minimum applies. Serving Manchester, Bedford, Goffstown, Hooksett, Auburn, Derry, Nashua & Salem, NH.

A estimativa deve ser claramente diferenciada do preço final aprovado após vistoria. O botão direciona ao formulário Request Free Quote existente, não a um novo funil.


---

## 04 / Catálogo e motor de preços

| Type / label | Ícone | Piso | Min. M |
| --- | --- | --- | --- |
| bedroom / Bedroom | Cama | #8FB7F0 | 25 |
| bath / Bathroom | Gota/chuveiro | #7FD7C4 | 40 |
| kitchen / Kitchen | Panela | #F3C969 | 45 |
| living / Living | Sofá | #A6D97A | 30 |
| dining / Dining | Talheres | #C9A6E8 | 20 |
| office / Office | Laptop | #9AA7B8 | 20 |
| laundry / Laundry | Máquina de lavar | #7FC0E8 | 15 |
| hall / Hall | Porta | #D7B89A | 10 |

| Parâmetro CONFIG | Valor fixado |
| --- | --- |
| RATE_PER_MIN / MIN_PRICE | 0.80 USD/min ($48/h) / $120 |
| SIZE_MULT | S = 0.75 \| M = 1.0 \| L = 1.4 |
| HEAVY_MULT | 1.5 |
| SERVICE_MULT | Residential 1.0 \| Deep 1.5 \| Move in/out 1.8 \| Commercial 1.2 |
| FREQ_MULT | One-time 1.0 \| Monthly 0.95 \| Every 2 weeks 0.90 \| Weekly 0.85 |

minutos_cômodo = minM × mult_tamanho × (heavy ? 1.5 : 1)
baseMin = soma dos minutos_cômodo
laborMin = baseMin × mult_serviço
price = max(MIN_PRICE, laborMin × RATE_PER_MIN × mult_frequência)

Arredondar preço final ao dólar inteiro. Tempo = laborMin formatado em horas/minutos, normalizando eventual 60m. Subtotal por cômodo = minutos × taxa; agrupar tipo, tamanho e Heavy idênticos. Ajuste de serviço e desconto de frequência decorrem da mesma fórmula; mínimo prevalece. Não inventar taxas por cidade.

### Vetores de teste

| Cenário | Resultado esperado |
| --- | --- |
| 1 Bedroom M, Residential, One-time | 25 min / $120 (mínimo) |
| 2 Bathroom M, Deep, Weekly | 120 min / $120 (mínimo; bruto $81,60) |
| 8 cômodos do mockup, opções ilustradas | 242 min / $194 |
| Todos os 8 cômodos M, normal, Deep, Weekly | 307,5 min / $209 (tempo arredondado 5h 8m) |

Proposta técnica: cálculo determinístico com precisão decimal e versão das regras no servidor; UI calcula ao vivo, servidor recalcula antes de aceitar orçamento. Mudança de CONFIG somente com autorização e trilha de auditoria.


---

## 05 / Maquete procedural 3D

Fonte única: modelo de dados de cômodos (id, tipo, tamanho, heavy, posição). A cada mudança, o gerador refaz layout, geometria e mobiliário a partir do mesmo modelo utilizado no preço. A maquete é simulação, não planta técnica do imóvel.

Three.js/WebGL real, runtime r187 já presente no ambiente; verificar versão e compatibilidade na implementação. Grade de 4 colunas, contorno externo conectado, paredes bege baixas e janelas, sem telhado nem paredes internas altas. Porta de madeira e dois vasos na entrada. Câmera aérea isométrica (~45° yaw, ~55–60° inclinação), materiais foscos, luz ambiente e direcional, sombras suaves. Peças modulares; primitivas leves ou GLB de licença livre verificada.

| Cômodo | Receita de móveis obrigatória |
| --- | --- |
| Living | Sofá, TV oposta, mesa de centro, tapete, quadro e planta. |
| Kitchen | Geladeira, fogão/coifa, bancada em L com pia, armários superiores. |
| Bedroom | Cama, 2 criados com abajures, tapete, quadro e planta. |
| Bathroom | Box/banheira, vaso sanitário, pia e espelho. |
| Dining | Mesa redonda, 4 cadeiras, planta e quadro. |
| Office | Escrivaninha/monitor, cadeira, estante e planta. |
| Laundry | Lavadora e secadora, cesto e prateleira. |
| Hall | Aparador, cabideiro e tapete corredor. |

Mouse e toque giram a casa; giro lento ocioso, pausa ao interagir e retorno após cerca de 3,5 s. Adição anima a subida de paredes/móveis; S/M/L altera área/altura. Estado vazio tracejado; fallback 2D isométrico mantém todos os dados e preços. Proposta de acessibilidade: giro também operável por teclado, pausa e reduced motion, resumo textual equivalente; preservar labels visíveis exigidos.

### Aceite visual e técnico

Comparação lado a lado com mockup em desktop, tablet e mobile; planta conectada sem sobreposição; mobiliário completo, cores corretas, controles touch e teclado, WebGL real e fallback forçado; nenhuma divergência entre maquete e cálculo. Medir FPS e memória em aparelhos reais; sem prometer desempenho antes dos testes.


---

## 06 / Plataforma e integração

### Website público — etapas 3 a 5

Navbar sticky com glass iOS-inspired, blur e fallback sólido; menu mobile, foco visível e CTA claro. Integrar marca autêntica sem distorção ou JPG visualmente colado. Hero e carousel editorial/cinematográfico com imagens aprovadas, transição, toque, pausa e reduced motion. Footer institucional completo com navegação, oito áreas confirmadas, contatos verificados e links legais aprovados. Responsividade, conteúdo US English, sem claims de seguro/licença não verificados.

### Li Rocha Core — etapa 6 (proposta)

Núcleo privado na VPS com API validada, autenticação e autorização por função, persistência versionada, backup e auditoria. Entidades propostas: clientes, leads, estimates, estimate_rooms, pricing_versions, jobs, schedules, users, roles, audit_events. Não há banco dedicado Li Rocha confirmado; inventariar, escolher tecnologia, dimensionar e aprovar arquitetura antes de instalar/migrar. Não tocar Fernando ou serviços compartilhados.

### Integração do estimator — etapa 7

Cliente mantém modelo de cômodos; gerador e cálculo instantâneo derivam dele. Request this quote → reaproveita Request Free Quote, com nome, telefone, e-mail e service, frequency, city, rooms, estimated_price; resumo inclui tempo. Servidor valida tipo/tamanho/estado, recalcula preço a partir da CONFIG versionada e não confia no total do browser. Preservar contrato atual /send-quote.php e mapeamento details → message; extensão mínima e compatível exige escopo próprio. Não criar novo formulário nem enviar e-mail real nos testes.

### Admin SaaS — etapa 8 (módulos propostos)

| Área | Capacidade proposta |
| --- | --- |
| Gestão comercial | Dashboard, leads, CRM, estimativas, catálogo, regras de preço, cidades. |
| Operações | Agenda, jobs, ordens de trabalho, equipe e acompanhamento. |
| Financeiro | Orçamentos, faturamento e relatórios; integrações só após definição. |
| Governança | RBAC, logs, configurações, CMS, automações e notificações consentidas. |

Aprovar fluxos e papéis antes de implementar. Nada de acesso público a admin, dados de clientes ou credenciais. Recursos existentes não são presumidos como já implementados.


---

## 07 / Roadmap e critérios de entrega

| Etapa | Entregável / gate |
| --- | --- |
| 1 Auditoria | Homologação condicional; pendências explícitas. |
| 2 Design System | Tokens, primitivas, catálogo, testes e aprovação. |
| 3 Navbar / marca | Glass, mobile, integração da marca; revisão PR #11. |
| 4 Hero / carousel | Arte editorial, interação, imagens, pausa e teclado. |
| 5 Páginas / footer | Layout completo, conteúdo e responsividade. |
| 6 Core / dados | Arquitetura aprovada, API, banco privado, segurança e backup. |
| 7 Estimator 3D | Fidelidade visual, contrato de preço, WebGL, fallback e formulário. |
| 8 Admin SaaS | Módulos aprovados, papéis, fluxos e auditoria. |
| 9 Homologação | Testes integrais, segurança, acessibilidade, dispositivos e recuperação. |
| 10 Release | Aprovação explícita, backup, deploy controlado, verificação e rollback. |

### Quality Gate e aceite

Testes unitários, typecheck, build, navegador Chromium/Firefox/WebKit, regressões PHP, segurança e dependências. Metas internas Lighthouse: performance ≥95, acessibilidade ≥98, boas práticas ≥95, SEO 100; LCP ≤2,5 s, CLS ≤0,1 e INP ≤200 ms quando houver medição válida. WCAG 2.2 AA por testes automáticos e manuais; pontuação Lighthouse não certifica conformidade. 320 CSS px, zoom 200%, reflow, contraste, foco, teclado, leitor de tela e toque. Evidências por etapa, revisão do proprietário.

### Pendências bloqueantes antes de release

Corrigir CR/LF do PHP em produção (candidato Git existe, não publicado); avaliar cabeçalhos HTTP; comprovar acessibilidade e corrigir overflow anterior; revisar evidência documental dos testes de recuperação e réplica independente; definir recuperação de segredos fora do laboratório, retenção e RPO/RTO; sitemap/robots e SEO. Não afirmar recuperação integral da VPS. Homologação condicional não é autorização de publicação.


---

## 08 / Governança operacional

Repositório privado: PrintiumStudio/lirocha-cleaning-services. Base staging conhecida e95f5c9e3c988c85f2f3b53a34f5d93a3c354428; main conhecido 35369b67eaf99c49b69876c00d9e3089b23041f5. Revalidar antes de iniciar. PR #8 e #11 permanecem preservados; promoção de logo em etapa própria. Frontend v3 publicado anteriormente; não confundir Git main com estado de produção.

### Fluxo obrigatório

1. Ler AGENTS.md e PROJECT_MEMORY.md; verificar staging e produção em leitura.
2. Propor escopo exato, arquivos, dependências, riscos, testes e rollback.
3. Obter autorização específica; desenvolver em branch isolada a partir de staging.
4. Executar testes; abrir draft PR para staging conforme autorização.
5. Aprovação do proprietário e Quality Gate; promoção staging → main por PR separado.
6. Deployment somente com aprovação específica, backup e rollback testados.

### Prompt operacional — primeira tarefa

“Iniciar exclusivamente a Etapa 2 — Design System premium da Li Rocha em ambiente isolado, com base no staging revalidado. Preservar a paleta, a marca e os contratos existentes. Apresentar inventário dos arquivos e alterações propostos, tokens e primitivas, catálogo de componentes, testes e critérios de aceite. Manter o estimator conforme TXT canônico e referência visual, sem implementá-lo nesta etapa. Não alterar o backend, a VPS, permissões ou produção, não fundir PRs e não publicar. Registrar evidências e pendências e aguardar aprovação para avançar.”

### Controle de versão e documentos

Este documento consolida as instruções do proprietário e explicita propostas de engenharia. Os textos, valores e receitas obrigatórios são originários do TXT anexado; o HTML é referência e apresenta lacunas (Canvas 2D, resumo modal sem integração efetiva e giro que não retoma após interação). A imagem contém valores ilustrativos divergentes. Preservar os três anexos originais no dossiê do projeto. Alterações de regra comercial ou identidade exigem aprovação expressa.

Status: documento preparado para revisão. Nenhuma alteração executada no GitHub, SentinelX, VPS, código-fonte ou produção como parte desta entrega.


## Adendo — Etapa 9C Smart Logistics (autorização isolada)
Área alvo definida pelo proprietário: MA e NH, até 60 minutos de carro a partir de 20 Country Club Dr, Manchester, NH 03102. A primeira entrega é somente o planejador privado de uma equipe, com tempos e distâncias fornecidos pelo operador e testes sintéticos. Recomenda até três dias/horários, preservando visitas fixas, almoço, deslocamento e buffers; utiliza duração e preço persistidos da estimativa aceita. Não agenda, não muda preços, não persiste endereços e não consulta trânsito/mapas externos. A ampliação do catálogo público, verificação real de endereços, recorrência automática, várias equipes e integração de rotas reais requerem autorização específica. Ver docs/admin/STAGE-09C-SMART-LOGISTICS.md. Homologação pendente; sem merge/deployment.


## Stage 09D — isolated live tracking foundation
Owner authorized isolated development only. Scope, consent, privacy, status, pending UI/Android/map work, and requested Stage09E configurable service areas: docs/admin/STAGE-09D-LIVE-TRACKING.md. No production changes, merge or deployment; all release blockers retained.

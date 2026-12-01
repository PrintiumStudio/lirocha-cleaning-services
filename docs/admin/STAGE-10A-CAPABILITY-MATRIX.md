# Etapa 10A — Auditoria funcional e matriz de capacidades
Data 2026-12-01. Baseline 0f6085b856b3ac21d094b6574bc465e25bb9fd5e (feature/saas-09h-smart-eta). [CI 46583121489](https://github.com/PrintiumStudio/lirocha-cleaning-services/actions/runs/46583121489) SUCCESS, 7/7 jobs. Escopo: inventário de código, contratos, schema e testes públicos/privados de laboratório; não é pentest exaustivo, revisão linha-a-linha de todo o repositório, auditoria de dados de produção ou certificação comercial. Android e release Home excluídos. Legenda **V** = recurso delimitado implementado e evidenciado na CI do baseline; **P** = parcialmente implementado (subconjunto V); **N** = não localizado no inventário do escopo, proposta; **B** = bloqueado para produção/integração. Nenhum V significa produção.
## 1. Evidência exata
Árvore fb375655b96fa4729a33d8591d1437709d98a5be, inventário recursivo não truncado. Core PHP 8.5/PDO/PostgreSQL 18 isolados, cinco migrations; gateway lab fail-closed CORE_LAB=1, allowlist explícita, papéis owner/staff/viewer. Repositório fonte, não banco real. Core README histórico não descreve todas as extensões posteriores; schema/código e CI prevalecem para a branch auditada. Evidências:
- Core job [142422358039](https://github.com/PrintiumStudio/lirocha-cleaning-services/actions/runs/46583121489/job/142422358039): 918 checks/assertions base das suítes 06–09E (não 918 testes independentes), quatro cenários pricing integrity, backup/restore sintético, 51 estados/DC e 67.513 localidades Census, TIGER 24 condados e 13.822 tiles; seis fixtures downloader, PBF NH 72.945.571 bytes e MA 312.311.538 bytes verificados, OSRM regional, 16 checks routing, 19 checks ETA e falha real do motor sem fallback fictício; 9/9 browser privado.
- Frontend [142422358526](https://github.com/PrintiumStudio/lirocha-cleaning-services/actions/runs/46583121489/job/142422358526): 5 + 75 testes unitários, 84 + 19 testes browser, npm audit zero detectado na execução; Lighthouse medianas 98/99/96/100, LCP 2139,9475 ms, CLS 0,042556. Não mede INP de campo.
- Backend142422358438, infrastructure142422358309, secrets142422358269, three-runtime142422358445 e quality-gate142429400127 todos success. Não confundir integração do site anterior com Home v4.0 independente.
## 2. Inventário auditado
| Arquivo/área | Capacidade observada |
|---|---|
| core/src/Auth.php; core/src/Api.php; 001_initial.sql | autenticação opaca hash, sessão, revogação, throttling de conta, owner/staff/viewer, lead, cliente, versões de preço, estimate/job/schedule/audit |
| core/src/Estimate.php; frontend-v3/src/estimator/config.json, model.ts, quote.ts, Estimator.tsx | estimativa por ambiente, tipo, tamanho, heavy, frequência/cidade, versão v1 e recálculo servidor; 3D opcional/fallback visual existente |
| core/src/AdminOperations.php; 002_admin_operations.sql | lead→client, orçamento estados, job após aceite e vínculo, agenda, no-overlap de única equipe e audit |
| core/src/AdminGovernance.php; 003_admin_governance.sql | USD billing draft/recorded/void, equipe mínima/atribuição, CMS draft, consentimento, notification drafts |
| core/src/AdminLogistics.php; RoutePlanner.php | contexto snapshot read-only, recomendações, janelas/pausas e métricas direcionais |
| core/src/LiveTracking.php; 004_tracking.sql | capability tokens distintos por job, atribuição, consentimento, fix/chegada/revogação, status |
| core/src/ServiceAreas.php; 005_service_areas.sql | catálogo estados/localidades, política singleton owner e limites de equipe; assess não autoriza booking |
| core/src/RoadRouting.php; SmartETA.php; admin-lab/bin/build-routing.sh; build-road-tiles.py | grafo OSRM local NH/MA, TIGER tiles, estimativa sem trânsito ao vivo, fail-closed |
| admin-lab/public/router.php; app.js; tracking.*; service-areas.* | gateway privado, UI laboratório de operações e mapas/tracking/cobertura |
| core/bin/migrate.php; backup.php; core/tests/*; docs/admin/STAGE-08*/09* | migração checksum/lock, backup/restore sintético e suítes regressivas |
Regras a congelar: versão de preço v1, RATE_PER_MIN=.8, MIN_PRICE=120, máximo 40 rooms, size S/.75 M/1 L/1.4, heavy 1.5, serviços 1/1.5/1.8/1.2, recorrência apenas multiplicadores 1/.95/.9/.85; 8 cidades + Other conforme config. Valores são configuração candidata e não tabela comercial aprovada. Não substituir pela fórmula de exemplo do PDF. Validar persistência canonical e rejeitar preço fornecido divergente. Original 09H utiliza PHP stdlib e componentes já versionados; não introduzir novos vendors por padrão.
## 3. Matriz funcional
| ID | Domínio / recurso | Estado | Evidência e limite | Evolução |
|---|---|---|---|---|
| A01 | Core / auth / audit | V/B | Auth, Api, migrations001–005; papéis internos apenas, sessão 1h, sem isolamento tenant | ADR 10B, 10E/F/O |
| A02 | CRM, lead e conversão | V/B | AdminOperations transições, atomicidade, cliente read-only; sem marketing real | 10E/K |
| A03 | Estimador visual por cômodos e preço | V/B | Estimate/config/vetores/pricing integrity; versão v1, sem margem total | 10C, preservar visual |
| A04 | Estimativa e aceite administrativo | V/B | estados draft/requested/accepted/declined/expired; sem assinatura cliente | 10C/E |
| A05 | Job e calendário interno | V/P/B | job aceito, agenda sem overlap single-crew; não capacidade multi-equipe | 10D |
| A06 | Equipes e atribuição | P/B | AdminGovernance equipe mínima, job assignment único; sem disponibilidade/RH completa | 10D/F/J |
| A07 | Logística e agrupamento | V/B | AdminLogistics/RoutePlanner sugestões, sem alterar agenda | 10D |
| A08 | Catálogo e área de serviço | V/B | ServiceAreas, 51 estados/DC, 67.513 entradas; singleton, equipe restringe, evaluate verified=false booking_authorized=false | 10D/O |
| A09 | Mapas locais | V/B | TIGER NH/MA, 13.822 tiles, disabled default; sem cobertura mundial/labels completas | 10D, licença/attribution |
| A10 | Roteamento direcional | V/B | OSRM NH/MA, 16 checks, limites/snap/fail-closed; sem geocoder real/trânsito | 10D |
| A11 | Tracking web | V/P/B | tokens de capacidade 256bit hash, owner/client/cleaner, consent e lifecycle, não conta de usuário; GPS real de aparelho não homologado | 10E/F, retenção |
| A12 | Smart ETA | V/B | SmartETA en_route, fix ≤60s, acc≤100m, TTL ≤10s, sem trânsito, retorna null se indisponível | 10D/F |
| A13 | Billing e sumário USD | P/B | billing_drafts, draft/recorded/void; nenhum dinheiro/contabilidade oficial | 10H |
| A14 | CMS e comunicação | P/B | content drafts, consent events email/sms, notification drafts canceláveis; sem publicação/envio | 10K |
| A15 | Imóveis permanentes, cômodos versionados | N | estimate_rooms só vinculados a estimativa, sem propriedade/ACL própria | 10B |
| A16 | Preferências, acesso/chaves, histórico imóvel | N | sem cofre de acesso e histórico por propriedade | 10B/E/F |
| A17 | Job costing, margem mínima e real vs estimado | N | billing cents não representam custos nem margem | 10C/H |
| A18 | Adicionais e preço regional/custo versionado | P | serviço/frequência/cidade/room v1; sem extras/custo real | 10C |
| A19 | Booking cliente, capacidade e pagamento | N | sugestões jamais autorizam reserva, nenhum checkout | 10D/E/H |
| A20 | Recorrência e exceções | P | multiplicador frequência v1 não cria série, calendário básico | 10D |
| A21 | Portal cliente, imóveis/serviços/documentos | P | tracking por token; nenhum portal autenticado completo | 10E |
| A22 | Portal profissional web e offline | P | tracking web por token/atribuição; sem jornada, fila offline, identidade de trabalhador | 10F |
| A23 | Check-in/out e timesheet/pausas | P | estado arrived/in_progress/completed e GPS não é folha de ponto | 10F |
| A24 | Checklist, inspeção e relatório | N | nenhum template/versionado/task/evidence workflow encontrado | 10G |
| A25 | Reclamação, retrabalho e SLA | N | não localizado fluxo dedicado | 10G/M |
| A26 | Fotos e incidentes | N | sem media vault/consent/retention | 10G |
| A27 | Faturas, recibos, estorno e ledger | P | billing draft não invoice/receivable/payment | 10H |
| A28 | Pagamento cartão/ACH e conciliação | N | sem PSP/webhook/ledger | 10H, aprovação provedor |
| A29 | Estoque/consumo/compras | N | sem tabelas/APIs inventory/procurement | 10I |
| A30 | Recrutamento, Academy, certs, documentação | P | cadastro equipe básico não RH, treinamento ou payroll | 10J |
| A31 | Notificação, chat e automação | P | consent/drafts sem entrega, fila ou chat | 10K |
| A32 | Fidelidade, gift/referral/reviews | N | não localizado; sem cobrança/marketing automáticos | 10E/K/H |
| A33 | Airbnb calendários/turnover | N | não localizado | 10L |
| A34 | Enterprise multi-site/contratos/SLA | N | commercial label não representa contrato ou multi-site | 10M |
| A35 | IA e analytics avançado | P | determinístico Estimate/RoutePlanner/ETA; não LLM, predição ML ou agentes | 10N |
| A36 | SaaS multiempresa/licenciamento | N | service_area singleton e auth sem tenant_id; não isolamento multiempresa | ADR 10B, 10O |
| A37 | Segurança, recovery e release | V/P/B | synthetic restore, least privilege, checks; offsite, real RPO/RTO, TLS/prod e capacity pendentes | transversal |
| A38 | Site público/SEO | fora de escopo | Home v4.0 release independente; não promover dist integrado | processo Home separado |
| A39 | Idiomas acessibilidade e physical devices | P/B | lab browser/automated Lighthouse; falta homologação EN/PT/ES, física e WCAG manual | 10E/F/G |
A01–A39 cobrem áreas das pp.3–20 do projeto original; a classificação é granular, não pontuação de mercado. N significa não localizado nas fontes/contratos auditados, não prova ausência em sistemas externos. Mocks não são evidência de implementação.
## 4. Riscos e decisões bloqueantes
R1 conflito v1 / fórmula PDF: manter contratos e arredondamento atual, v2 versionado; vetores backward-compatibility.
R2 single-crew e singleton: ADR de identidade/tenant e capacidade antes de D; não retirar proteção de overlap até novo invariável demonstrado. 
R3 GPS/dados pessoais: consentimento explícito, janela e revogação existentes; avaliar retenção/purge, posição stale, offline/device, rastreamento mínimo, ACL por objeto. Não confundir transporte real com tráfego ao vivo.
R4 informações de acesso, fotos, documentos RH, saúde: cofre segregado e política de retenção/consentimento antes de armazenamento.
R5 financeiro: revisão de regras reais, classificação worker e obrigações NH/MA, taxa/reembolso e idempotência; sem pagamento ou folha automáticos.
R6 datasets: pin digest/licença, atribuição, import offline, atualização auditável, erros não viram estimativas, catálogo nacional não roteamento nacional.
R7 produção: nenhuma conexão/alteração; capacidade, segurança, backup real e restore, manual/device, política de privacidade, aprovação, no deployment. 
R8 competição: fontes públicas e condições variam; não afirmar mercado mundial sem comparação operacional.
## 5. Aceite da 10A
Verificar documentação de baseline e fontes, matriz de todos os domínios, preservação de preços/contratos, roteiro e dependências, riscos e limites; árvore de código idêntica exceto três documentos; main/staging, Home e 09H intocados; sincronizar SentinelX com SHA e CI. Nenhum teste novo de runtime necessário para uma etapa somente documentação, mas Quality Gate já configurado pode rodar e deve ser verificado no SHA exato antes de afirmar resultado novo. Pontuação técnica da baseline não é pontuação de CI da documentação. Não disparar/cancelar workflows Android. 

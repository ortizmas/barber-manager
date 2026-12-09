# IMPLEMENTATION PLAN — Barber Manager

## 1. Princípios

- **Monólito modular multi-tenant**, isolamento por `tenant_id`, administração Master + painel por empresa.
- Simplicidade sustentável: evitar complexidade e abstrações sem benefício concreto.
- Segurança e integridade de dados como prioridade.
- Compatibilidade com a produção definida no ADR-006 (VPS com Coolify e Docker) e com as restrições de infraestrutura do AGENTS.md.
- Trabalho **incremental**: não iniciar módulos antes de suas fundações.

## 2. Ordem de dependências (resumo)

```
Fundação (FASE 01)
   └─ Multi-tenancy + Autenticação (FASE 02)   ← bloqueia tudo que é por-empresa
        └─ Painéis (FASE 03)
             └─ Cadastros operacionais (FASE 04)
                  └─ Agenda (FASE 05)
                       └─ Financeiro (FASE 06) · Estoque/Fidelização (FASE 07)
                            └─ Comercialização SaaS (FASE 08)
                                 └─ Integrações/Indicadores (FASE 09)
                                      └─ Produção (FASE 10)
```

Não iniciar Agenda, Cadastros operacionais ou Financeiro antes de concluir **autenticação, banco,
multi-tenancy e segurança** (FASE 02).

## 3. Workflow por tarefa (modo solo)

1. Analisar contexto existente (`git status`, estrutura, docs).
2. Consultar `docs/PROJECT_STATUS.md` e a documentação do módulo.
3. Identificar dependências.
4. Definir objetivo e critérios de aceitação.
5. Planejar a implementação.
6. Implementar.
7. Criar/atualizar testes.
8. Executar validações.
9. Revisar segurança e performance.
10. Revisar o código alterado.
11. Atualizar documentação e `PROJECT_STATUS.md`.
12. Prosseguir para a próxima tarefa desbloqueada.

## 4. Validação obrigatória

```bash
git status --short
git diff --check
php artisan test
```

Com alteração de assets: `npm run build`. Padronização: `vendor/bin/pint`.

Testes críticos de banco/concorrência devem rodar em **PostgreSQL** (não apenas SQLite).

## 5. Ambiente de desenvolvimento (atual)

- PHP 8.5 (Herd), Composer 2, Node 22 (`.nvmrc`), PostgreSQL 17 local.
- Banco de desenvolvimento: PostgreSQL 17 em `127.0.0.1:5432` (ver `docs/INFRASTRUCTURE.md`).

## 6. Autorizações necessárias

Ver `AGENTS.md` §9. Operações destrutivas, alterações em produção, dependências pagas, credenciais
reais, envios/cobranças reais e `git push` exigem autorização explícita.

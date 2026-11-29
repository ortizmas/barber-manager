# TASK-048 — Comissões

## Status

COMPLETED

## Objetivo

Configurar o percentual de comissão de cada profissional e registrar comissões sobre atendimentos recebidos.

## Dependências

Profissionais, Agenda, pagamentos de atendimentos, PostgreSQL e permissões de comissão.

## Escopo

Configuração por profissional, geração automática junto com a receita recebida e consulta das comissões geradas.

## Fora do escopo

Pagamento de comissões, regras por serviço, reprocessamento de recebimentos anteriores e extrato individual de profissionais.

## Regras de negócio

- O percentual inicial é zero e pode variar de 0 a 100 com duas casas decimais.
- A comissão usa o valor bruto recebido e o percentual vigente na gravação do pagamento. O valor é arredondado para centavos, com meio centavo para cima.
- Percentual zero e valor arredondado para zero não geram comissão.
- A comissão é única por receita, e sua gravação faz parte da mesma transação do pagamento.
- Alterações de percentual são auditadas e afetam recebimentos posteriores.

## Segurança e autorização

A configuração exige `commissions.manage`. O extrato da empresa exige `commissions.view` junto com `commissions.manage` ou `financial.view`. Como o cadastro atual não vincula profissionais aos usuários do painel, a permissão de leitura isolada não dá acesso a valores de outros profissionais. O banco protege vínculos entre empresas.

## Arquivos relevantes

- `app/Actions/Commissions/`
- `app/Models/Commission.php` e `app/Policies/CommissionPolicy.php`
- `app/Actions/FinancialEntries/RecordFinancialEntry.php`
- `app/Filament/Company/Resources/Commissions/`
- `database/migrations/2026_11_29_200024_create_commissions_table.php`
- `tests/Feature/Filament/CommissionPanelTest.php`

## Critérios de aceitação

- Gestores configuram percentuais e consultam comissões geradas na própria empresa.
- Pagamentos geram valores corretos e históricos, sem duplicar ou alterar comissões antigas.
- A falha na gravação da comissão desfaz o recebimento correspondente.

## Testes obrigatórios

Validar configuração, arredondamento, persistência histórica, atomicidade, permissões e isolamento no PostgreSQL.

## Decisões técnicas

O percentual fica no cadastro do profissional. A comissão referencia a receita e mantém percentual, base, valor e moeda originais.

## Uso

Abra **Financeiro → Comissões** e selecione **Configurar percentual**. Salve a taxa para cada profissional. Comissões são geradas a partir dos próximos recebimentos e permanecem disponíveis na listagem histórica.

## Resultado

- Testes focados de comissões, pagamentos e concorrência passaram com 15 testes e 82 asserções no PostgreSQL.
- Laravel Pint e `git diff --check` passaram.
- `npm run build` passou com Node ARM64 e aviso sobre o pacote opcional `fontaine`.
- A migration foi aplicada ao PostgreSQL local de desenvolvimento.
- `php artisan test` passou com 245 testes e 1398 asserções no PostgreSQL.

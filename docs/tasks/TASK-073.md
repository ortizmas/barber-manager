# TASK-073 — Exportações

## Status

COMPLETED

## Objetivo

Baixar os relatórios gerenciais e financeiros como CSV com os mesmos filtros usados na consulta.

## Dependências

TASK-050 (relatórios financeiros) e TASK-072 (relatórios gerenciais).

## Escopo

Botão **Exportar CSV** em ambas as páginas, download de todas as linhas filtradas e registro da solicitação.

## Fora do escopo

Exportações de cadastro, PDF, XLSX, envio de arquivos e relatórios agendados.

## Regras de negócio

- O download usa o período, a unidade e, no relatório gerencial, o agrupamento aplicados.
- O CSV gerencial contém o total e o detalhamento por profissional ou serviço.
- O CSV financeiro contém o realizado, contas em aberto e valores por categoria com a moeda de cada linha.
- Os arquivos usam UTF-8 com BOM, ponto e vírgula e vírgula decimal para valores monetários.

## Segurança e autorização

O endpoint POST exige CSRF e verifica a autorização do relatório e a permissão `reports.export`, com as restrições do plano quando aplicáveis. A unidade é revalidada no tenant e a resposta desabilita cache. Nomes que começam com caracteres interpretáveis como fórmula recebem um marcador de texto. [Referência da OWASP sobre fórmulas em CSV](https://community.owasp.org/attacks/CSV_Injection). A auditoria registra o solicitante, a empresa, os filtros, o tipo e o horário da solicitação. Ela não representa confirmação de que o navegador recebeu o arquivo.

## Arquivos relevantes

- `app/Http/Controllers/ReportExportController.php`
- `app/Services/Reports/ExportReportCsv.php`
- `app/Services/Reports/AppointmentReport.php`
- `app/Services/Reports/FinancialReport.php`
- `database/migrations/2026_12_01_200046_create_report_exports_table.php`

## Critérios de aceitação

Os dois downloads refletem os filtros e incluem linhas além da página visível. O servidor recusa acessos sem permissão ou à unidade de outra empresa. Valores financeiros preservam a precisão, e rótulos não são interpretados como fórmula.

## Testes obrigatórios

Validar download, encoding, precisão monetária, tratamento de rótulos, filtros adulterados, permissão, restrições do plano, múltiplas páginas e auditoria no PostgreSQL.

## Decisões técnicas

Os relatórios reutilizam as consultas da interface, com leitura em lotes e resposta transmitida ao navegador. O servidor não persiste os arquivos exportados.

## Resultado

Migration de auditoria aplicada no PostgreSQL local. Os testes focados passaram com 13 testes e 144 asserções. Pint, build e `git diff --check` passaram. A suíte completa passou com 339 testes e 2403 asserções no PostgreSQL.

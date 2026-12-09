# TASK-104 — Fixar a versão do Node

## Status

PENDING

## Objetivo

Evitar build quebrado por Node antigo no desenvolvimento, no CI e no deploy.

## Dependências

Nenhuma.

## Escopo

- Criar `.nvmrc` com Node 22.
- Adicionar `engines` ao `package.json`.

## Fora do escopo

Atualizar dependências do front.

## Regras de negócio

Não alterar versões de pacotes.

## Segurança e autorização

Sem impacto.

## Arquivos relevantes

- `.nvmrc`
- `package.json`

## Critérios de aceitação

- `npm run build` passa com Node 22, e o npm avisa em versão incompatível.

## Testes obrigatórios

`npm run build`.

## Origem

Revisão de escopo de 2026-12-08.

# CLAUDE.md

## Fluxo de trabalho

Todo o desenvolvimento acontece na branch `develop`. Antes de qualquer alteração, troque para `develop` e rode `git pull origin develop`. Depois de cada alteração pronta, NÃO envie sozinho: pergunte à pessoa se pode enviar a alteração (ela não vai lembrar de pedir, então a pergunta é obrigatória ao final de cada mudança). Com o OK, faça commit e `git push origin develop` na hora. Nunca faça push direto na `main` (ela é o que está em produção); a `main` só recebe mudanças por pull request da `develop`, quando o André pedir para levar tudo para produção.

## Testes de regressão (sistema em produção)

Antes de entregar qualquer alteração ou PR, e antes de perguntar se pode enviar, rode `npm run test:regressao` e liste na entrega o que foi conferido e o resultado. Todo erro corrigido ganha um teste novo em `tests/Regressao/ErrosCorrigidosTest.php` (ou um arquivo novo em `tests/Regressao/`).

- O pacote roda `tests/Unit`, `tests/Feature` e `tests/Regressao` (suíte `Regressao` do `phpunit.xml`).
- Banco simulado: um banco local chamado `testing`, apagado e recriado a cada teste. `tests/CreatesApplication.php` recusa qualquer banco que não seja local e com "test" no nome, para nunca tocar em produção.
- Use MySQL 8, igual à produção. No MariaDB (o do PC do André, porta 3307) os relatórios agrupados por mês falham por causa do ONLY_FULL_GROUP_BY, o que não acontece no ar.
- Precisa das chaves do Passport (`php artisan passport:keys`) e de um `.env` com `DB_HOST` local.

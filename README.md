# Controle de Absenteísmo

Aplicação Laravel e MySQL para a chamada por equipe e turno. A liderança ou o responsável vinculado registra ocorrências, a presença é automática e RH e gestão acompanham os fechamentos, indicadores e relatórios.

## Instalação e operação

Use PHP 8.2 ou superior, Composer, MySQL e as extensões exigidas pelo `composer.lock`. Crie banco e usuário do ambiente, configure um host HTTPS com raiz em `public/` e prepare o `.env` conforme `.env.example`.

```bash
composer install --no-interaction
php artisan key:generate
php artisan migrate --force
php artisan attendance:admin SEU_CRACHA 'Seu nome'
php artisan optimize
```

Gere a chave apenas na instalação nova. Para ativar o primeiro Master, use `php artisan attendance:master SEU_CRACHA`. Em alterações de schema, rode `php artisan attendance:migrate-clients` para as bases dos demais clientes. Na HostGator, use o PHP CLI configurado para a versão da aplicação.

Baixe os modelos em **Configuração → Headcount / Terceiros**. Valide a lista de próprios antes de importar a base completa e use dados fictícios na homologação. A configuração SMTP pode ser testada em **Configuração → Notificações**.

## Validação

```bash
APP_ENV=testing php tests/validate.php
```

O comando requer PDO SQLite e usa uma base em memória. Para MySQL, consulte o [roteiro de QA](docs/validacao.md). Para implantação, consulte o [runbook](docs/operacao.md).

## Documentação Systex

Consulte o [índice de engenharia](docs/README.md) para regras, arquitetura, segurança, validação e operação. A branch `homolog/systex` concentra esta preparação. A aprovação dessa versão exige evidência de homologação.
